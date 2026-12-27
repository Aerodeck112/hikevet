<?php

namespace App\Support;

/**
 * Domeniile pe care raspunde aplicatia, din APP_URL: domeniul, varianta cu/fara „www.” si subdomeniile lui.
 *
 * O cerere cu alt antet Host primeste 400. Altfel un atacator putea cere „parola uitata” pentru adresa
 * administratorului cu Host: site-ul-lui, iar emailul pleca cu un link de resetare catre site-ul atacatorului.
 * Daca APP_URL nu e inca un domeniu real (instalare, localhost, IP), nu se restrange nimic.
 */
class AppHosts
{
    /** @return list<string> expresii regulate pentru TrustHosts */
    public static function patterns(): array
    {
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) || ! str_contains($host, '.')
            || str_ends_with($host, '.test') || str_ends_with($host, '.local')) {
            return [];
        }
        $base = preg_replace('/^www\./', '', $host);

        return ['^(.+\.)?'.preg_quote($base, '/').'$'];
    }

    /** Adresa absoluta pentru un link trimis pe email: mereu pe domeniul din APP_URL, niciodata din cererea curenta. */
    public static function mailUrl(string $route, array $parameters = []): string
    {
        $root = rtrim((string) config('app.url'), '/');

        return $root !== '' ? $root.route($route, $parameters, false) : route($route, $parameters);
    }
}
