<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Flow\VisitStatus;
use App\Enums\Permission;
use App\Filament\Resources\ClinicTasks\ClinicTaskResource;
use App\Http\Controllers\Controller;
use App\Models\ClinicTask;
use App\Models\Room;
use App\Models\StaffAlert;
use App\Models\StaffDevice;
use App\Models\User;
use App\Models\Visit;
use App\Services\Flow\Alerts\AlertEngine;
use App\Services\Flow\FlowException;
use App\Services\Flow\StaffAccess;
use App\Services\Flow\StaffAppState;
use App\Services\Flow\TaskAccess;
use App\Services\Flow\TaskBoard;
use App\Services\Flow\VisitFlow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;

/**
 * Aplicatia echipei (/flux), pentru telefoanele si tabletele clinicii. In etapa 2, aplicatia Android o deschide in
 * mod kiosk si trimite tokenul telefonului in antetul X-Staff-Device; in browser, tokenul sta intr-un cookie.
 */
class StaffAppController extends Controller
{
    public function __construct(private readonly StaffAccess $access, private readonly StaffAppState $state) {}

    public function index(Request $request)
    {
        $device = $this->access->device($request);
        // Aplicatia Android deschide pagina cu tokenul in antet; de aici inainte merge cu cookie-ul, ca in browser.
        // Si cand cookie-ul ramas e de la o activare mai veche, altfel cererile paginii ar merge cu tokenul vechi.
        if ($device && $request->header(StaffAccess::HEADER) && $request->cookie(StaffAccess::COOKIE) !== $request->header(StaffAccess::HEADER)) {
            Cookie::queue(Cookie::make(StaffAccess::COOKIE, (string) $request->header(StaffAccess::HEADER), 60 * 24 * 365 * 5, '/', null, $request->isSecure(), true, false, 'lax'));
        }

        return response()->view($device ? 'staff.app' : 'staff.pair', ['device' => $device, 'native' => str_contains((string) $request->userAgent(), 'HiKeVetFlux/')])->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function pair(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12'], 'name' => ['nullable', 'string', 'max:60']],
            ['code.required' => 'Scrieți codul de 6 cifre din panoul de control.']);
        $token = $this->access->pair($data['code'], (string) ($data['name'] ?? ''), $request);
        if (! $token) {
            return back()->withErrors(['code' => 'Codul nu este corect sau a expirat. Generați unul nou din Flux clinic → Telefoane echipă.']);
        }
        Cookie::queue(Cookie::make(StaffAccess::COOKIE, $token, 60 * 24 * 365 * 5, '/', null, $request->isSecure(), true, false, 'lax'));

        return redirect(url('/flux'));
    }

    public function state(Request $request): JsonResponse
    {
        if (! $device = $this->access->device($request)) {
            return response()->json(['paired' => false], 401);
        }
        app(AlertEngine::class)->maybeTick();
        $this->access->seen($device, $request);
        $user = $this->access->currentUser($device);

        return response()->json($user ? $this->state->unlocked($device, $user) : $this->state->locked($device));
    }

    public function pin(Request $request): JsonResponse
    {
        $device = $this->deviceOrFail($request);
        $data = $request->validate(['user_id' => ['required', 'integer'], 'pin' => ['required', 'string', 'max:12']]);
        $user = User::find($data['user_id']);
        if (! $user) {
            return response()->json(['message' => 'Persoana nu a fost găsită.'], 422);
        }

        return $this->attempt(function () use ($device, $user, $data, $request) {
            $this->access->login($device, $user, $data['pin'], $request);

            return $this->state->unlocked($device->refresh(), $user);
        });
    }

    public function lock(Request $request): JsonResponse
    {
        $device = $this->deviceOrFail($request);
        $this->access->lock($device);

        return response()->json($this->state->locked($device->refresh()));
    }

    public function activity(Request $request): JsonResponse
    {
        [$device] = $this->session($request);
        $this->access->touch($device, $request);

        return response()->json(['ok' => true]);
    }

    /**
     * Pagina nu a pornit pe telefon (de obicei browser intern prea vechi): se scrie in jurnal, ca sa apara la
     * Sistem → Erori. Doar versiunea browserului si mesajul tehnic, fara date despre angajati sau pacienti.
     */
    public function clientError(Request $request): JsonResponse
    {
        if ($device = $this->access->device($request)) {
            $ua = (string) $request->userAgent();
            $chrome = preg_match('/Chrome\/(\d+)/', $ua, $m) ? $m[1] : '?';
            $android = preg_match('/Android ([\d.]+)/', $ua, $a) ? $a[1] : '?';
            $errors = collect((array) $request->input('errors', []))->map(fn ($e) => mb_substr((string) $e, 0, 200))->take(5)->implode(' | ');
            Log::error('Flux: pagina nu a pornit pe telefonul „'.mb_substr($device->name, 0, 60).'” (Android '.$android.', browser intern Chrome '.$chrome.'): '
                .($errors !== '' ? $errors : 'scriptul paginii nu a rulat'));
        }

        return response()->json(['ok' => true]);
    }

    public function seen(Request $request): JsonResponse
    {
        [, $user] = $this->session($request);
        $ids = array_filter(array_map('intval', (array) $request->input('ids', [])));
        StaffAlert::query()->where('user_id', $user->id)->whereIn('id', $ids)->whereNull('seen_at')->update(['seen_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function action(Request $request, ClinicTask $task, string $action): JsonResponse
    {
        [$device, $user] = $this->session($request);
        $board = app(TaskBoard::class);
        $note = (string) $request->input('note', '');

        return $this->attempt(function () use ($board, $task, $action, $user, $note, $request, $device) {
            match ($action) {
                'preia' => $board->claim($task, $user),
                'incepe' => $board->start($task, $user),
                'executa' => $board->complete($task, $user, (array) $request->input('results', []), $request->input('notes')),
                'blocheaza' => $board->block($task, $user, $note),
                'deblocheaza' => $board->unblock($task, $user),
                'transfera' => $board->transfer($task, $user, $request->filled('to') ? User::findOrFail((int) $request->input('to')) : null, $note),
                'anuleaza' => $user->can(Permission::TASKS_MANAGE) ? $board->cancel($task, $user, $note) : throw new FlowException('Anularea o face cine coordonează sarcinile.'),
                'valideaza' => $board->validate($task, $user, $note ?: null),
                'retrimite' => $board->returnForCorrection($task, $user, $note),
                // Doar pe sarcinile pe care angajatul le poate vedea (rol, atribuire, participare).
                'ajutor' => app(TaskAccess::class)->canSee($user, $task) ? $board->requestHelp($task, $user, $note ?: null) : throw new FlowException('Sarcina nu este vizibilă pentru dumneavoastră.'),
                'participa' => app(TaskAccess::class)->canSee($user, $task) ? $board->addParticipant($task, $user) : throw new FlowException('Sarcina nu este vizibilă pentru dumneavoastră.'),
                default => throw new FlowException('Acțiune necunoscută.'),
            };

            return $this->state->unlocked($device, $user);
        });
    }

    public function create(Request $request): JsonResponse
    {
        [$device, $user] = $this->session($request);
        if (! $user->can(Permission::TASKS_MANAGE)) {
            return response()->json(['message' => 'Nu puteți crea sarcini.'], 403);
        }
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:155'], 'template_id' => ['nullable', 'integer', 'exists:task_templates,id'],
            'visit_id' => ['nullable', 'integer', 'exists:visits,id'], 'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'priority' => ['nullable', 'in:urgenta,prioritara,normala,programata'], 'eligible_role' => ['nullable', 'in:'.implode(',', array_keys(TaskAccess::groups()))],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'], 'scheduled_at' => ['nullable', 'date'], 'instructions' => ['nullable', 'string', 'max:2000'],
            'kind' => ['nullable', 'in:medical,administrativ'], 'requires_validation' => ['nullable', 'boolean'],
        ]);
        if (empty($data['kind'])) {
            $data['kind'] = ! empty($data['visit_id']) ? 'medical' : 'administrativ';
        }

        return $this->attempt(function () use ($data, $user, $device, $request) {
            app(TaskBoard::class)->create(ClinicTaskResource::normalize($data + ['eligible_role' => $request->input('eligible_role', '')]), $user);

            return $this->state->unlocked($device, $user);
        });
    }

    /** Pasi pe vizita din telefon: chemare in cabinet, investigatii, incheiere medicala. */
    public function visit(Request $request, Visit $visit, string $action): JsonResponse
    {
        [$device, $user] = $this->session($request);
        $flow = app(VisitFlow::class);

        return $this->attempt(function () use ($flow, $visit, $action, $user, $request, $device) {
            $room = $request->filled('room_id') ? Room::findOrFail((int) $request->input('room_id')) : null;
            match ($action) {
                'cheama' => $user->can(Permission::VISITS_MANAGE) ? $flow->call($visit, $room, null, $user) : throw new FlowException('Nu aveți acces la vizite.'),
                'muta' => $user->can(Permission::VISITS_MANAGE) ? $flow->moveTo($visit, $room, $user) : throw new FlowException('Nu aveți acces la vizite.'),
                'investigatii' => $user->can(Permission::VISITS_MANAGE) ? $flow->setStatus($visit, VisitStatus::Investigations, $user) : throw new FlowException('Nu aveți acces la vizite.'),
                'consultatie' => $user->can(Permission::VISITS_MANAGE) ? $flow->setStatus($visit, VisitStatus::Consultation, $user) : throw new FlowException('Nu aveți acces la vizite.'),
                'incheie' => $user->can(Permission::VISITS_CLINICAL) ? $flow->closeClinical($visit, $user, $request->input('note')) : throw new FlowException('Încheierea medicală o face medicul.'),
                default => throw new FlowException('Acțiune necunoscută.'),
            };

            return $this->state->unlocked($device, $user);
        });
    }

    public function manifest()
    {
        return response()->json([
            'name' => 'HiKeVet Echipa', 'short_name' => 'HiKeVet', 'start_url' => url('/flux'), 'scope' => url('/flux'), 'display' => 'standalone',
            'orientation' => 'portrait', 'background_color' => '#1f1638', 'theme_color' => '#1f1638',
            'icons' => [['src' => asset('favicon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml']],
        ])->header('Content-Type', 'application/manifest+json');
    }

    private function attempt(callable $fn): JsonResponse
    {
        try {
            return response()->json($fn());
        } catch (FlowException $e) {
            return response()->json(['message' => $e->getMessage(), 'details' => $e->details], 422);
        }
    }

    private function deviceOrFail(Request $request): StaffDevice
    {
        $device = $this->access->device($request);
        abort_unless($device, 401, 'Telefonul nu este activat.');

        return $device;
    }

    /** @return array{0: StaffDevice, 1: User} */
    private function session(Request $request): array
    {
        $device = $this->deviceOrFail($request);
        $user = $this->access->currentUser($device);
        abort_unless($user, 423, 'Telefonul este blocat. Introduceți PIN-ul.');
        $this->access->touch($device, $request);

        return [$device, $user];
    }
}
