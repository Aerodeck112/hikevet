<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Services\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ContactController extends Controller
{
    public static function stamp(): string
    {
        $ts = (string) time();

        return $ts.'.'.substr(hash_hmac('sha256', 'contact|'.$ts, (string) config('app.key')), 0, 24);
    }

    private static function stampOk(string $stamp): bool
    {
        [$ts, $sig] = array_pad(explode('.', $stamp, 2), 2, '');

        return ctype_digit($ts) && time() - (int) $ts >= 3
            && hash_equals(substr(hash_hmac('sha256', 'contact|'.$ts, (string) config('app.key')), 0, 24), $sig);
    }

    public function store(Request $request, Notifier $notifier)
    {
        // Camp capcana si timp minim de completare: robotii primesc acelasi raspuns ca oamenii.
        // Momentul afisarii formularului e semnat, ca un robot sa nu-l poata inventa.
        $isBot = $request->filled('website') || ! self::stampOk((string) $request->input('ts', ''));

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => __('Avem nevoie de acordul tău pentru a-ți putea răspunde.')], [
            'name' => __('numele'), 'email' => __('emailul'), 'phone' => __('telefonul'), 'message' => __('mesajul'),
        ]);

        if (! $isBot) {
            $message = ContactMessage::create([
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
                'message' => $data['message'], 'consent_processing' => true,
            ]);

            $notifier->send(Settings::emails('mail.clinic_recipients'), 'Mesaj nou din formularul de contact',
                '<p><strong>'.e($data['name']).'</strong> ('.e($data['email']).($data['phone'] ?? '' ? ', '.e($data['phone']) : '').')</p><p>'.nl2br(e($data['message'])).'</p>',
                'contact', 'contact_message', $message->id);
            // Confirmarea automata: cel mult una pe ora pentru aceeasi adresa (altfel formularul putea fi folosit
            // ca sa trimita in numele clinicii zeci de emailuri catre o adresa straina).
            if (Cache::add('contact.reply.'.hash('sha256', mb_strtolower($data['email'])), 1, now()->addHour())) {
                $notifier->send([$data['email']], 'Am primit mesajul tău',
                    '<p>Bună, '.e($data['name']).'!</p><p>Am primit mesajul tău și îți răspundem cât mai curând. Pentru urgențe, sună la '.e(Settings::get('clinic.phone')).'.</p>',
                    'contact_confirmation', 'contact_message', $message->id);
            }
        }

        return redirect()->away(site_url('/hikevet-contact/#formular'))->with('contact_sent', true);
    }
}
