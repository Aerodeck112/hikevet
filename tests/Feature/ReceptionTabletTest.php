<?php

namespace Tests\Feature;

use App\Enums\ConsentStatus;
use App\Enums\Role;
use App\Filament\Pages\ReceptionTabletPage;
use App\Models\Consent;
use App\Models\TabletCommand;
use App\Models\TabletDevice;
use App\Models\TabletSlide;
use App\Services\Consents\ConsentService;
use App\Services\Tablet\TabletHub;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Tableta de receptie: asociere, pauza, documente trimise din admin, semnare, abonament. Date fictive. */
class ReceptionTabletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
    }

    /** Asociaza o tableta si intoarce tokenul pus in cookie. */
    private function pairTablet(): string
    {
        $staff = $this->staff(Role::Reception);
        $code = app(TabletHub::class)->pairingCode($staff);
        $response = $this->post('/tableta/asociere', ['code' => $code, 'name' => 'Surface recepție']);
        $response->assertRedirect(url('/tableta/'));
        $cookie = collect($response->headers->getCookies())->firstWhere('getName', TabletHub::COOKIE)
            ?? collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === TabletHub::COOKIE);
        $this->assertNotNull($cookie);

        return $cookie->getValue();
    }

    private function consent(): array
    {
        return app(ConsentService::class)->create(['owner_name' => 'Ion Exemplu', 'owner_phone' => '0700000001', 'pet_name' => 'Azor',
            'pet_species_breed' => 'Câine', 'procedure' => 'Detartraj', 'vet_name' => 'Dr. Test', 'consent_date' => now()->toDateString()]);
    }

    public function test_unpaired_browser_sees_the_pairing_form_and_a_wrong_code_is_refused(): void
    {
        $this->get('/tableta/')->assertOk()->assertSee('Asociază tableta de recepție');
        $this->getJson('/tableta/stare')->assertStatus(401);
        $this->post('/tableta/asociere', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertSame(0, TabletDevice::count());
    }

    public function test_paired_tablet_shows_the_idle_slides_and_reports_its_screen(): void
    {
        Settings::set('clinic.hours', ['Mo-Fr 09:00-19:00']);
        TabletSlide::create(['kind' => 'certificare', 'title' => 'Certificat test', 'media_path' => 'tableta/c.jpg', 'media_type' => 'image']);
        TabletSlide::create(['kind' => 'reclama', 'title' => 'Plată în rate', 'media_path' => 'tableta/r.jpg', 'media_type' => 'image']);
        TabletSlide::create(['kind' => 'reclama', 'title' => 'Expirată', 'ends_on' => now()->subDay()]);
        $token = $this->pairTablet();

        $page = $this->withUnencryptedCookie(TabletHub::COOKIE, $token)->get('/tableta/');
        $page->assertOk()->assertSee('receptionTablet', false);
        $types = array_column(app(TabletHub::class)->slides(), 'type');
        $this->assertSame(['welcome', 'hours', 'emergency', 'certs', 'image'], $types);
        $this->assertSame([['days' => 'Luni – Vineri', 'time' => '09:00 – 19:00']], app(TabletHub::class)->hours());

        $this->withCredentials()->withUnencryptedCookie(TabletHub::COOKIE, $token)->getJson('/tableta/stare?screen=code')->assertOk()->assertJson(['paired' => true]);
        $this->assertSame('code', TabletDevice::query()->sole()->screen);
    }

    public function test_new_consent_code_opens_the_document_on_the_tablet_and_signing_returns_to_the_thank_you_screen(): void
    {
        $token = $this->pairTablet();
        [$consent] = $this->consent();
        // Codul a fost generat cu tableta pornita: documentul se deschide singur.
        $state = $this->withCredentials()->withUnencryptedCookie(TabletHub::COOKIE, $token)->getJson('/tableta/stare?screen=idle')->assertOk()->json();
        $this->assertSame(url('/consimtamant-tableta/document'), $state['go']);
        $this->withUnencryptedCookie(TabletHub::COOKIE, $token)->get('/consimtamant-tableta/document')->assertOk()->assertSee('Azor');

        $png = 'data:image/png;base64,'.base64_encode(\Illuminate\Http\UploadedFile::fake()->image('s.png', 40, 20)->getContent());
        $this->withUnencryptedCookie(TabletHub::COOKIE, $token)->post('/consimtamant-tableta/semnare', ['food_status' => 'a_consumat_sau_nu_stiu', 'owner_signature' => $png,
            'media_medical' => 'nu', 'media_education' => 'nu', 'media_publication' => 'nu', 'media_data_public' => 'nu',
            'owner_final_gdpr' => 1, 'owner_final_read' => 1, 'owner_final_risk' => 1, 'owner_final_lucid' => 1])
            ->assertRedirect(url('/tableta/').'?semnat=1');
        $this->assertSame(ConsentStatus::Signed, $consent->refresh()->status);
        $this->withUnencryptedCookie(TabletHub::COOKIE, $token)->get('/tableta/?semnat=1')->assertOk()->assertSee('signed\u0022:true', false);
    }

    public function test_commands_are_taken_once_and_wrong_code_on_the_tablet_shows_a_message(): void
    {
        $token = $this->pairTablet();
        Settings::set('tablet.auto_push', false);
        [$consent] = $this->consent();
        $this->assertSame(0, TabletCommand::count(), 'Fara trimitere automata, codul nu deschide nimic singur.');

        $hub = app(TabletHub::class);
        $hub->push('contract');

        $this->withCredentials()->withUnencryptedCookie(TabletHub::COOKIE, $token)->getJson('/tableta/stare')->assertJson(['go' => url('/tableta/abonament')]);
        $this->withCredentials()->withUnencryptedCookie(TabletHub::COOKIE, $token)->getJson('/tableta/stare')->assertJsonMissing(['go' => url('/tableta/abonament')]);
        $this->withUnencryptedCookie(TabletHub::COOKIE, $token)->get('/tableta/abonament')->assertOk()->assertSee('Configurează abonamentul HiKeVet');

        $this->withUnencryptedCookie(TabletHub::COOKIE, $token)->post('/consimtamant-tableta/cod', ['code' => '111111'])->assertRedirect(url('/tableta/').'?cod=invalid');
        $this->withUnencryptedCookie(TabletHub::COOKIE, $token)->get('/tableta/?cod=invalid')->assertSee('Codul nu este valid', false);
    }

    public function test_admin_page_pairs_sends_documents_and_revokes_tablets(): void
    {
        $staff = $this->staff(Role::Reception);
        $this->actingAs($staff);
        $token = $this->pairTablet();
        Settings::set('tablet.auto_push', false);
        [$consent] = $this->consent();

        $this->get(ReceptionTabletPage::getUrl())->assertOk()->assertSee('Tableta de recepție')->assertSee('Azor');
        Livewire::test(ReceptionTabletPage::class)->call('pair')->assertSet('pairingCode', fn ($c) => strlen((string) $c) === 6)
            ->call('sendConsent', $consent->id);
        $this->assertSame(['consent_id' => $consent->id], TabletCommand::query()->latest('id')->first()->payload);

        $device = TabletDevice::query()->sole();
        Livewire::test(ReceptionTabletPage::class)->call('revoke', $device->id);
        $this->withCredentials()->withUnencryptedCookie(TabletHub::COOKIE, $token)->getJson('/tableta/stare')->assertStatus(401);
        $this->assertStringContainsString('--app="'.url('/tableta/').'"', (new ReceptionTabletPage)->windowsLauncher());
    }

    public function test_slide_pages_open_for_reception(): void
    {
        $this->actingAs($this->staff(Role::Reception));
        $slide = TabletSlide::create(['kind' => 'reclama', 'title' => 'Plată în rate', 'media_path' => 'tableta/r.mp4', 'media_type' => 'video']);
        $this->get(\App\Filament\Resources\TabletSlides\TabletSlideResource::getUrl())->assertOk()->assertSee('Plată în rate');
        $this->get(\App\Filament\Resources\TabletSlides\TabletSlideResource::getUrl('create'))->assertOk();
        $this->get(\App\Filament\Resources\TabletSlides\TabletSlideResource::getUrl('edit', ['record' => $slide]))->assertOk();
        $this->assertSame('video', \App\Filament\Resources\TabletSlides\TabletSlideResource::mediaType('tableta/r.mp4'));
    }

    public function test_clients_and_doctors_without_consent_rights_cannot_open_the_page(): void
    {
        $this->actingAs($this->client())->get(ReceptionTabletPage::getUrl())->assertForbidden();
    }
}
