<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\Page;
use App\Services\Assistant\AssistantClient;
use App\Services\Assistant\ClaudeAssistantClient;
use App\Services\Cron\CronMonitor;
use App\Services\Tablet\TabletHub;
use App\Support\AppHosts;
use App\Support\Booking;
use App\Support\MailSender;
use App\Support\RolesSync;
use App\Support\Settings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AssistantClient::class, ClaudeAssistantClient::class);
        $this->app->singleton(CronMonitor::class);
        $this->app->scoped(TabletHub::class);
    }

    public function boot(): void
    {
        // Rolurile si drepturile noi ale versiunii instalate (vezi RolesSync): o data pe versiune, cu codul nou.
        $this->app->booted(fn () => RolesSync::check());

        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());

        // Cand adresa site-ului este HTTPS, toate linkurile generate sunt HTTPS, chiar daca serverul
        // primeste cererea prin HTTP de la un proxy (situatie obisnuita pe hosting shared).
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Jurnalul cron-ului: fiecare sarcina programata, cu durata si rezultatul (Sistem → Cron).
        Event::listen(ScheduledTaskStarting::class, fn ($e) => $this->app->make(CronMonitor::class)->starting($e));
        Event::listen(ScheduledTaskFinished::class, fn ($e) => $this->app->make(CronMonitor::class)->finished($e));
        Event::listen(ScheduledTaskFailed::class, fn ($e) => $this->app->make(CronMonitor::class)->failed($e));

        // Super Admin are toate permisiunile, inclusiv cele adaugate ulterior.
        Gate::before(fn ($user, $ability) => $user->hasRole(Role::SuperAdmin->value) ? true : null);

        // Pachetele de actualizare pot depasi limita implicita de 12 MB a incarcarilor Livewire; limita reala o da PHP (upload_max_filesize).
        config(['livewire.temporary_file_upload.rules' => ['required', 'file', 'max:204800']]);

        Password::defaults(fn () => Password::min(10)->letters()->numbers()->uncompromised(0));

        // Emailul de setare / resetare a parolei, in romana.
        ResetPassword::toMailUsing(function ($user, string $token) {
            $url = AppHosts::mailUrl('password.reset', ['token' => $token, 'email' => $user->email]);

            return (new MailMessage)
                ->subject('Setează parola contului HiKeVet')
                ->greeting('Bună, '.$user->name.'!')
                ->line('Ai cerut setarea unei parole noi pentru contul tău HiKeVet.')
                ->action('Setează parola', $url)
                ->line('Linkul este valabil 60 de minute. Dacă nu ai cerut tu acest lucru, ignoră mesajul.')
                ->salutation('Echipa HiKeVet');
        });

        // Pe langa limita pe minut, o limita pe IP (login: aceeasi parola incercata pe multe emailuri) si una pe zi.
        RateLimiter::for('login', fn (Request $r) => [Limit::perMinute(6)->by(mb_strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(20)->by('ip:'.$r->ip()), Limit::perDay(300)->by('day:'.$r->ip())]);
        RateLimiter::for('forms', fn (Request $r) => [Limit::perMinute(5)->by($r->ip()), Limit::perDay(60)->by('day:'.$r->ip())]);
        RateLimiter::for('contract', fn (Request $r) => [Limit::perMinute(4)->by($r->ip()), Limit::perDay(15)->by('day:'.$r->ip())]);
        RateLimiter::for('consent-code', fn (Request $r) => Limit::perMinute(8)->by($r->ip()));
        RateLimiter::for('tablet', fn (Request $r) => Limit::perMinute(90)->by($r->ip()));
        // Telefoanele clinicii ies pe acelasi IP (Wi-Fi), deci limita se socoteste pe telefon.
        RateLimiter::for('staff-app', fn (Request $r) => Limit::perMinute(240)->by('staff:'.hash('sha256', (string) ($r->header('X-Staff-Device') ?: $r->cookie('hv_staff') ?: $r->ip()))));
        RateLimiter::for('booking', fn (Request $r) => [Limit::perMinute(6)->by($r->ip()), Limit::perDay(25)->by('day:'.$r->ip())]);
        RateLimiter::for('assistant', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));

        // Datele clinicii sunt disponibile in toate sabloanele publice; se citesc o singura data pe cerere.
        View::composer(['site.*', 'account.*', 'tablet.*', 'booking.*', 'layouts.*', 'partials.*', 'errors::*'], function ($view) {
            // Calculat o singura data pe cerere (nu static: un proces poate servi mai multe cereri).
            $clinic = request()->attributes->get('hv.clinic') ?? [
                'name' => Settings::get('clinic.name'), 'phone' => Settings::get('clinic.phone'), 'email' => Settings::get('clinic.email'),
                'address' => Settings::get('clinic.address'), 'city' => Settings::get('clinic.city'), 'tagline' => Settings::get('clinic.tagline'),
                'instagram' => Settings::get('clinic.instagram'), 'facebook' => Settings::get('clinic.facebook'), 'tiktok' => Settings::get('clinic.tiktok'),
                'review_url' => Settings::get('clinic.review_url'), 'booking_url' => Booking::url(),
                'gtm_id' => Settings::get('marketing.gtm_id'), 'ga4_id' => Settings::get('marketing.ga4_id'),
                'verification' => Settings::get('marketing.search_console_verification'),
                ...self::pageFlags(),
            ];
            request()->attributes->set('hv.clinic', $clinic);
            $view->with('clinic', $clinic);
        });

        // Expeditorul emailurilor poate fi schimbat din admin (vezi MailSender).
        MailSender::apply();

        // Pe tableta de receptie, paginile de semnare au mod „kiosk”: fara legaturi spre site, cu revenire la pauza.
        View::composer(['layouts.bare', 'tablet.*'], function ($view) {
            $view->with('kiosk', app(TabletHub::class)->device(request()) !== null);
        });
    }

    /** Legaturi din subsol care apar doar cand pagina are continut: turul 3D (cu adresa de inserare) si politica publicata. */
    private static function pageFlags(): array
    {
        try {
            $pages = Page::query()->whereIn('slug', ['tur-3d', 'politica-de-confidentialitate'])->get()->keyBy('slug');
        } catch (\Throwable) {
            return ['tour' => false, 'privacy' => false];
        }
        $tour = $pages->get('tur-3d');

        return [
            'tour' => (bool) ($tour?->isPublished() && filled($tour->blocks['embed_url'] ?? null)),
            'privacy' => (bool) $pages->get('politica-de-confidentialitate')?->isPublished(),
        ];
    }
}
