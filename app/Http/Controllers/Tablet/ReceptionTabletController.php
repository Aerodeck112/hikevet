<?php

namespace App\Http\Controllers\Tablet;

use App\Enums\ConsentStatus;
use App\Http\Controllers\Controller;
use App\Models\Consent;
use App\Services\Seo\Seo;
use App\Services\Tablet\TabletHub;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Tableta de receptie (Surface Go 4, Edge pe tot ecranul): pauza cu slide-uri, ecran de start, cod de 6 cifre,
 * documente trimise din admin care se deschid singure, formularul de abonament.
 */
class ReceptionTabletController extends Controller
{
    public function __construct(private readonly TabletHub $hub) {}

    public function index(Request $request, Seo $seo)
    {
        $seo->page('Tableta de recepție');
        $seo->noindex = true;
        $device = $this->hub->device($request);
        if (! $device) {
            return response()->view('tablet.pair', ['seo' => $seo]);
        }
        $this->hub->heartbeat($device, 'idle', $request);

        return response()->view('tablet.kiosk', ['seo' => $seo, 'device' => $device, 'slides' => $this->hub->slides(), 'version' => $this->hub->version(),
            'idleSeconds' => max(15, (int) Settings::get('tablet.idle_seconds', 45)), 'videoSound' => (bool) Settings::get('tablet.video_sound', false),
            'allowContract' => (bool) Settings::get('tablet.allow_contract', true), 'phone' => (string) Settings::get('clinic.phone')])
            ->header('Cache-Control', 'no-store');
    }

    public function pair(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12'], 'name' => ['nullable', 'string', 'max:60']],
            ['code.required' => 'Scrie codul de 6 cifre din panoul de control.']);
        $token = $this->hub->pair($data['code'], (string) ($data['name'] ?? ''), $request);
        if (! $token) {
            return back()->withErrors(['code' => 'Codul nu este corect sau a expirat. Generează unul nou din Tableta de recepție.']);
        }
        // Cookie de 5 ani, doar pe HTTPS in productie, inaccesibil din JavaScript.
        Cookie::queue(Cookie::make(TabletHub::COOKIE, $token, 60 * 24 * 365 * 5, '/', null, $request->isSecure(), true, false, 'lax'));

        return redirect(url('/tableta/'));
    }

    /** Intrebarea de la 2 secunde: ce afisez acum? Raspunsul poate deschide un document trimis din admin. */
    public function state(Request $request)
    {
        $device = $this->hub->device($request);
        if (! $device) {
            return response()->json(['paired' => false], 401);
        }
        $this->hub->heartbeat($device, $request->query('screen'), $request);
        $out = ['paired' => true, 'version' => $this->hub->version()];
        // Paginile de semnare doar raporteaza ce afiseaza; comenzile le preia ecranul principal al tabletei.
        if ($request->boolean('passive')) {
            return response()->json($out)->header('Cache-Control', 'no-store');
        }

        $command = $this->hub->claim($device);
        if ($command) {
            $out += match ($command->type) {
                'consent' => $this->openConsent($request, (int) ($command->payload['consent_id'] ?? 0)),
                'contract' => ['go' => url('/tableta/abonament')],
                'idle', 'reload' => ['action' => $command->type],
                default => [],
            };
        }

        return response()->json($out)->header('Cache-Control', 'no-store');
    }

    public function contract(Request $request, Seo $seo)
    {
        $device = $this->hub->device($request);
        if (! $device) {
            return redirect(url('/tableta/'));
        }
        $this->hub->heartbeat($device, 'contract', $request);
        $seo->page('Abonament HiKeVet');
        $seo->noindex = true;

        return response()->view('tablet.contract', ['seo' => $seo, 'prefill' => [], 'existingPets' => 0, 'user' => null,
            'list' => \App\Models\PriceList::active()])->header('Cache-Control', 'no-store');
    }

    /** Aplicatia instalabila (Edge → „Instalează acest site ca aplicație”): se deschide pe tot ecranul, fara bara browserului. */
    public function manifest()
    {
        return response()->json([
            'name' => 'HiKeVet Recepție', 'short_name' => 'HiKeVet', 'start_url' => url('/tableta/'), 'scope' => url('/'),
            'display' => 'fullscreen', 'orientation' => 'landscape', 'background_color' => '#21b073', 'theme_color' => '#21b073',
            'icons' => [['src' => asset('favicon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml']],
        ])->header('Content-Type', 'application/manifest+json');
    }

    private function openConsent(Request $request, int $id): array
    {
        $consent = Consent::query()->find($id);
        if (! $consent || $consent->status !== ConsentStatus::Pending) {
            return [];
        }
        $request->session()->put(ConsentTabletController::SESSION_KEY, $consent->id);

        return ['go' => url('/consimtamant-tableta/document')];
    }
}
