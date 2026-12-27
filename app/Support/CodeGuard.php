<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Limita globala (pe tot site-ul, nu pe IP) pentru codurile scurte de 6 cifre: limita pe IP nu opreste un atacator
 * care schimba adresele. Dupa prea multe coduri gresite intr-o ora, introducerea codurilor se opreste temporar
 * si apare o eroare in Sistem → Erori.
 */
class CodeGuard
{
    public static function blocked(string $scope): bool
    {
        return Cache::has('codeguard.lock.'.$scope);
    }

    public static function failed(string $scope, int $max = 30, int $lockMinutes = 30): void
    {
        $key = 'codeguard.fail.'.$scope.'.'.now()->format('YmdH');
        Cache::add($key, 0, now()->addHours(2));
        $count = (int) Cache::increment($key);
        if ($count >= $max && Cache::add('codeguard.lock.'.$scope, 1, now()->addMinutes($lockMinutes))) {
            Log::error('Securitate: '.$count.' coduri greșite într-o oră la „'.$scope.'”. Introducerea codurilor e oprită '.$lockMinutes.' minute (posibilă încercare de ghicire).');
        }
    }
}
