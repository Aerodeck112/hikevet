<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\ErrorLogPage;
use App\Support\ErrorLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Pagina „Erori”: ultimele erori din jurnal, cu datele personale ascunse. Jurnal fictiv. */
class ErrorLogPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_recent_errors_are_listed_newest_first_without_personal_data(): void
    {
        $this->seedBusiness();
        $dir = sys_get_temp_dir().'/hv-log-'.Str::random(8);
        mkdir($dir.'/logs', 0777, true);
        $this->app->useStoragePath($dir);
        file_put_contents($dir.'/logs/laravel.log', implode("\n", [
            '[2026-12-27 10:00:00] production.INFO: Totul e bine',
            '[2026-12-27 10:05:00] production.ERROR: Prima eroare pentru ion.popescu@example.test, telefon 0712 345 678 {"exception":"[object] (ErrorException(code: 0): Prima eroare at '.base_path('app/Foo.php').':12)',
            '[stacktrace]',
            '#0 '.base_path('app/Http/Controllers/Bar.php').'(34): x()',
            '"}',
            '[2026-12-27 10:06:00] production.ERROR: A doua eroare, password=secret123 {"userId":1,"exception":"[object] (RuntimeException(code: 0): A doua at '.base_path('vendor/x/y.php').':5)',
            '#0 '.base_path('resources/views/z.blade.php').'(7): y()',
        ])."\n");

        $entries = ErrorLog::recent();
        $this->assertCount(2, $entries);
        $this->assertSame('2026-12-27 10:06:00', $entries[0]['time']);
        $this->assertStringContainsString('password=[ascuns]', $entries[0]['message']);
        $this->assertSame('vendor/x/y.php:5', $entries[0]['where']);
        $this->assertSame('resources/views/z.blade.php:7', $entries[0]['frame']);
        $this->assertSame('Prima eroare pentru [email], telefon [număr]', $entries[1]['message']);
        $this->assertSame('app/Http/Controllers/Bar.php:34', $entries[1]['frame']);

        Livewire::actingAs($this->staff(Role::Admin))->test(ErrorLogPage::class)->assertOk()
            ->assertSee('A doua eroare')->assertDontSee('ion.popescu')->assertDontSee('secret123');
        $this->actingAs($this->staff(Role::Doctor))->get('/admin/erori')->assertForbidden();
    }
}
