<?php

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Translation;
use App\Services\Translations\ContentTranslations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Servicii noi de fizioterapie: laserterapie, terapie Tecar, terapie cu ultrasunete, electrostimulare si
 * magnetoterapie, intr-o categorie noua „Fizioterapie și recuperare”. Textele (RO, EN, HU) vin din fisierele de
 * continut livrate cu site-ul (database/seeders/data), aceleasi ca la o instalare noua. Un serviciu sau o categorie
 * care exista deja (de exemplu, adaugate de mana in admin, cu aceeasi adresa) nu se modifica.
 */
return new class extends Migration
{
    public function up(): void
    {
        // La o instalare noua tabelele sunt goale: serviciile le adauga seederul, in ordinea lor.
        if (! Schema::hasTable('services') || ! Schema::hasTable('translations') || ! Service::query()->exists()) {
            return;
        }

        $added = $this->data('services-added.json');
        $pages = ['en' => $this->data('i18n/en-pages.json'), 'hu' => $this->data('i18n/hu-pages.json')];
        $texts = ['en' => $this->data('i18n/en-services.json'), 'hu' => $this->data('i18n/hu-services.json')];

        $categories = [];
        foreach ($added['service_categories'] ?? [] as $c) {
            $category = ServiceCategory::query()->where('slug', $c['slug'])->first();
            if (! $category) {
                $category = ServiceCategory::query()->create(['slug' => $c['slug'], 'name' => $c['name'], 'sort' => $c['sort']]);
                foreach ($pages as $locale => $data) {
                    $this->translate($category, $locale, ['name' => $data['service_categories'][$c['slug']]['name'] ?? null]);
                }
            }
            $categories[$c['slug']] = $category->id;
        }

        $sort = (int) Service::query()->max('sort');
        foreach ($added['services'] ?? [] as $s) {
            if (Service::query()->where('slug', $s['slug'])->exists()) {
                continue;
            }
            $service = Service::query()->create([
                'service_category_id' => $categories[$s['category']] ?? null, 'slug' => $s['slug'], 'name' => $s['name'],
                'excerpt' => $s['excerpt'], 'body' => $s['body'], 'icon' => $s['icon'], 'image' => $s['image'] ?? null,
                'booking_url' => $s['booking_url'] ?: null, 'sort' => ++$sort, 'is_published' => true, 'duration_minutes' => 30,
            ]);
            foreach ($texts as $locale => $data) {
                $this->translate($service, $locale, $data['services'][$s['slug']] ?? []);
            }
        }

        ContentTranslations::flush();
    }

    /** @param  array<string, mixed>  $fields */
    private function translate(object $model, string $locale, array $fields): void
    {
        foreach (['name', 'excerpt', 'body'] as $field) {
            if (! empty($fields[$field])) {
                Translation::query()->updateOrCreate(
                    ['translatable_type' => $model->getMorphClass(), 'translatable_id' => $model->getKey(), 'locale' => $locale, 'field' => $field],
                    ['value' => $fields[$field]]);
            }
        }
    }

    private function data(string $file): array
    {
        $path = database_path('seeders/data/'.$file);

        return is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
    }

    public function down(): void {}
};
