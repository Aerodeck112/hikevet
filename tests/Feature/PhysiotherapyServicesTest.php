<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Translation;
use Database\Seeders\SiteContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhysiotherapyServicesTest extends TestCase
{
    use RefreshDatabase;

    private const SLUGS = ['laserterapie', 'terapie-tecar', 'terapie-cu-ultrasunete', 'electrostimulare', 'magnetoterapie'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
        $this->seed(SiteContentSeeder::class);
    }

    public function test_new_install_has_the_five_physiotherapy_services_in_their_own_category(): void
    {
        $category = ServiceCategory::query()->where('slug', 'recuperare')->firstOrFail();
        $this->assertSame('Fizioterapie și recuperare', $category->getRawOriginal('name'));
        $this->assertEqualsCanonicalizing(self::SLUGS, $category->services()->pluck('slug')->all());
        $this->assertSame(28, Service::published()->count());

        $this->get('/servicii/')->assertOk()->assertSee('Fizioterapie și recuperare')->assertSee('Laserterapie')->assertSee('Terapie Tecar')
            ->assertSee('Terapie cu ultrasunete')->assertSee('Electrostimulare')->assertSee('Magnetoterapie');
    }

    public function test_each_page_answers_with_its_scene_and_booking_and_the_laser_page_shows_the_clinic_photo(): void
    {
        foreach (self::SLUGS as $slug) {
            $this->get("/{$slug}/")->assertOk()->assertSee('vet-scene-art', false)->assertSee('Cere o programare')
                ->assertSee('doar la recomandarea medicului');
        }
        $this->get('/laserterapie/')->assertSee('media/2026/clinica/laserterapie.webp', false)->assertSee('ochelari de protecție');
        $this->assertFileExists(public_path('media/2026/clinica/laserterapie.webp'));
        $this->assertFileExists(public_path('media/2026/clinica/laserterapie-640.webp'));
        // Ultrasunetul terapeutic nu e confundat cu ecografia.
        $this->get('/terapie-cu-ultrasunete/')->assertSee('Nu este același lucru cu ecografia');
    }

    public function test_pages_are_translated_in_english_and_hungarian(): void
    {
        $this->get('/en/laserterapie/')->assertOk()->assertSee('Laser Therapy')->assertSee('Goggles on!');
        $this->get('/en/terapie-tecar/')->assertOk()->assertSee('TECAR Therapy');
        $this->get('/hu/magnetoterapie/')->assertOk()->assertSee('Magnetoterápia');
        $this->get('/hu/electrostimulare/')->assertOk()->assertSee('Elektrostimuláció');
        $this->get('/en/servicii/')->assertOk()->assertSee('Physiotherapy and rehabilitation');
        $this->get('/hu/servicii/')->assertOk()->assertSee('Fizioterápia és rehabilitáció');
    }

    public function test_the_update_adds_the_services_to_an_existing_site_once_and_leaves_existing_ones_alone(): void
    {
        // Un site instalat inainte de 0.8.6: fara serviciile noi si fara categorie.
        $ids = Service::query()->whereIn('slug', self::SLUGS)->pluck('id');
        Translation::query()->where('translatable_type', (new Service)->getMorphClass())->whereIn('translatable_id', $ids)->delete();
        Service::query()->whereIn('id', $ids)->delete();
        ServiceCategory::query()->where('slug', 'recuperare')->delete();
        // Clinica adaugase deja de mana o pagina de electrostimulare: ramane cum a scris-o.
        Service::query()->create(['slug' => 'electrostimulare', 'name' => 'Electrostimulare (textul clinicii)', 'is_published' => true, 'sort' => 50]);
        $maxBefore = (int) Service::query()->max('sort');

        $migration = require database_path('migrations/2026_12_10_000001_add_physiotherapy_services.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, ServiceCategory::query()->where('slug', 'recuperare')->count());
        $this->assertSame(1, Service::query()->where('slug', 'laserterapie')->count());
        $this->assertSame('Electrostimulare (textul clinicii)', Service::query()->where('slug', 'electrostimulare')->value('name'));
        $laser = Service::query()->where('slug', 'laserterapie')->firstOrFail();
        $this->assertGreaterThan($maxBefore, $laser->sort);
        $this->assertSame('media/2026/clinica/laserterapie.webp', $laser->image);
        $this->assertSame('recuperare', $laser->category->slug);

        $this->get('/laserterapie/')->assertOk()->assertSee('Laserterapie');
        $this->get('/en/laserterapie/')->assertOk()->assertSee('Laser Therapy');
        $this->get('/hu/terapie-cu-ultrasunete/')->assertOk()->assertSee('Ultrahangterápia');
        $this->get('/en/servicii/')->assertSee('Physiotherapy and rehabilitation');
    }
}
