<?php

namespace App\Support;

use App\Services\Install\Installer;
use Database\Seeders\RolesSeeder;
use Throwable;

/**
 * Dupa o actualizare, completeaza rolurile si drepturile noi cu codul abia instalat.
 *
 * Actualizarea ruleaza migrarile in acelasi proces PHP care incarcase deja vechile liste de roluri, deci o migrare
 * nu vede rolurile adaugate chiar de versiunea instalata (asa a lipsit rolul „assistant” dupa 0.9.0). Prima cerere
 * dupa actualizare (pagina sau cron) porneste cu codul nou si completeaza ce lipseste, o singura data pe versiune.
 */
class RolesSync
{
    public static function check(): void
    {
        try {
            if (app()->runningUnitTests() || ! app(Installer::class)->isInstalled()) {
                return;
            }
            self::run();
        } catch (Throwable $e) {
            report($e); // nu opreste niciodata site-ul
        }
    }

    /** @return array{roles: list<string>, permissions: list<string>}|null null daca era deja la zi pentru versiunea curenta */
    public static function run(): ?array
    {
        $version = (string) config('hikevet.version');
        if (Settings::get('roles.synced_version') === $version) {
            return null;
        }
        $made = RolesSeeder::ensure();
        Settings::set('roles.synced_version', $version);
        if ($made['roles'] !== [] || $made['permissions'] !== []) {
            Audit::log('roles.sync', null, 'Roluri și drepturi completate după actualizare: '
                .implode(', ', array_merge($made['roles'], $made['permissions'])));
        }

        return $made;
    }
}
