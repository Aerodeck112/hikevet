<?php

use App\Models\Page;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\Translation;
use App\Services\Translations\ContentTranslations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/**
 * Clinica nu are ambulanta veterinara, ci doar transport (un taxi pentru animale). Serviciul „Serviciu de ambulanta”
 * devine „Transport veterinar”, cu adresa /transport-veterinar/ (adresa veche face 301 spre cea noua), textul nu mai
 * promite ingrijiri pe drum (oxigen, perfuzii, evaluarea functiilor vitale) si spune clar ca nu este ambulanta.
 * Pe pagina Video Vet, fraza „sunati la serviciul nostru de ambulanta” devine „sunati-ne imediat”.
 * Textele vin din fisierele de continut livrate cu site-ul (database/seeders/data), aceleasi ca la o instalare noua.
 */
return new class extends Migration
{
    private const OLD = 'serviciu-de-ambulanta';

    private const NEW = 'transport-veterinar';

    private const VIDEO = [
        'ro' => [' însă, recomandăm puternic să apelați la serviciul nostru de ambulanță la numărul', ', vă recomandăm să ne sunați imediat la numărul'],
        'en' => ['*However, if you notice an emergency, we strongly recommend calling our ambulance service on', '*If you notice an emergency, please call us straight away on'],
        'hu' => ['*Ha azonban sürgős esetet észlelsz, nyomatékosan javasoljuk, hogy hívd mentőszolgálatunkat a következő számon', '*Ha sürgős esetet észlelsz, javasoljuk, hogy azonnal hívj minket a következő számon'],
    ];

    public function up(): void
    {
        $this->service();
        $this->videoVet();

        if (! Redirect::query()->where('from_path', '/'.self::OLD.'/')->exists()) {
            Redirect::query()->create(['from_path' => '/'.self::OLD.'/', 'to_path' => '/'.self::NEW.'/', 'status_code' => 301,
                'note' => 'Serviciul de ambulanta a devenit Transport veterinar (taxi)']);
        }

        Cache::forget('redirects.map');
        ContentTranslations::flush();
    }

    private function service(): void
    {
        $service = Service::query()->where('slug', self::OLD)->first();
        if (! $service || Service::query()->where('slug', self::NEW)->exists()) {
            return;
        }

        $ro = collect($this->data('site-content.json')['services'] ?? [])->firstWhere('slug', self::NEW);
        if (! $ro) {
            return;
        }
        $service->forceFill(['slug' => self::NEW, 'name' => $ro['name'], 'excerpt' => $ro['excerpt'], 'body' => $ro['body'], 'icon' => 'car',
            'seo_title' => null, 'seo_description' => null])->save();

        foreach (['en', 'hu'] as $locale) {
            $t = $this->data("i18n/{$locale}-services.json")['services'][self::NEW] ?? null;
            foreach (['name', 'excerpt', 'body'] as $field) {
                if (! empty($t[$field])) {
                    Translation::query()->updateOrCreate(
                        ['translatable_type' => Service::class, 'translatable_id' => $service->id, 'locale' => $locale, 'field' => $field],
                        ['value' => $t[$field]]);
                }
            }
            // Titlurile SEO traduse vechi pomeneau ambulanta; fara ele se folosesc numele si descrierea noi.
            Translation::query()->where(['translatable_type' => Service::class, 'translatable_id' => $service->id, 'locale' => $locale])
                ->whereIn('field', ['seo_title', 'seo_description'])->delete();
        }
    }

    private function videoVet(): void
    {
        $page = Page::query()->where('slug', 'video-vet')->first();
        if (! $page) {
            return;
        }

        foreach (['body', 'lead'] as $field) {
            if (is_string($page->{$field}) && str_contains($page->{$field}, self::VIDEO['ro'][0])) {
                $page->{$field} = str_replace(self::VIDEO['ro'][0], self::VIDEO['ro'][1], $page->{$field});
            }
        }
        if (is_array($page->blocks)) {
            $page->blocks = $this->replaceDeep($page->blocks, ...self::VIDEO['ro']);
        }
        $page->save();

        foreach (['en', 'hu'] as $locale) {
            Translation::query()->where(['translatable_type' => Page::class, 'translatable_id' => $page->id, 'locale' => $locale])
                ->get()->each(function (Translation $t) use ($locale) {
                    [$old, $new] = self::VIDEO[$locale];
                    if (! is_string($t->value)) {
                        return;
                    }
                    $decoded = json_decode($t->value, true);
                    if (is_array($decoded)) {
                        $changed = $this->replaceDeep($decoded, $old, $new);
                        if ($changed !== $decoded) {
                            $t->value = json_encode($changed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                            $t->save();
                        }
                    } elseif (str_contains($t->value, $old)) {
                        $t->value = str_replace($old, $new, $t->value);
                        $t->save();
                    }
                });
        }
    }

    private function replaceDeep(array $value, string $old, string $new): array
    {
        array_walk_recursive($value, function (&$v) use ($old, $new) {
            if (is_string($v)) {
                $v = str_replace($old, $new, $v);
            }
        });

        return $value;
    }

    private function data(string $file): array
    {
        $path = database_path('seeders/data/'.$file);

        return is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
    }

    public function down(): void {}
};
