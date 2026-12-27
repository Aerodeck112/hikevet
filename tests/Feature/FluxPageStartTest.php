<?php

namespace Tests\Feature;

use App\Models\StaffDevice;
use App\Services\Flow\StaffAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Pagina /flux pe telefoane cu browser intern vechi: mesaj in loc de ecran alb, eroarea ajunge in jurnal. Date fictive. */
class FluxPageStartTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_has_fallback_and_client_errors_are_logged_only_for_paired_phones(): void
    {
        $this->seedBusiness();
        $token = Str::random(64);
        $old = Str::random(64);
        StaffDevice::query()->forceCreate(['name' => 'Telefon fictiv 1', 'token_hash' => hash('sha256', $token)]);
        $ua = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/74.0.3729.136 Mobile Safari/537.36 HiKeVetFlux/1.0.0';

        // Aplicatia vine cu tokenul nou in antet si cu un cookie ramas de la o activare veche: cookie-ul se inlocuieste.
        $page = $this->withHeaders([StaffAccess::HEADER => $token, 'User-Agent' => $ua])->withCookie(StaffAccess::COOKIE, $old)->get('/flux/');
        $page->assertOk()->assertSee('id="ec-fail"', false)->assertSee('Pagina nu a pornit pe acest telefon')->assertCookie(StaffAccess::COOKIE, $token);

        $log = sys_get_temp_dir().'/hv-flux-'.Str::random(8).'.log';
        config(['logging.default' => 'single', 'logging.channels.single.path' => $log]);
        Log::forgetChannel('single');
        $this->withHeaders([StaffAccess::HEADER => $token, 'User-Agent' => $ua])
            ->postJson('/flux/jurnal', ['errors' => ["Unexpected token '.' (flux.js:1)"]])->assertOk();
        $text = (string) @file_get_contents($log);
        $this->assertStringContainsString('ERROR: Flux: pagina nu a pornit pe telefonul „Telefon fictiv 1” (Android 10, browser intern Chrome 74)', $text);
        $this->assertStringContainsString("Unexpected token '.'", $text);

        // Fara telefon activat nu se scrie nimic.
        $this->flushHeaders()->withHeaders(['User-Agent' => $ua])->postJson('/flux/jurnal', ['errors' => ['nimic']])->assertOk();
        $this->assertStringNotContainsString('nimic', (string) file_get_contents($log));
        @unlink($log);
    }
}
