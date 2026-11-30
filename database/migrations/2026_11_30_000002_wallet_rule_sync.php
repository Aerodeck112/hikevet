<?php

use App\Services\Wallet\WalletRuleSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Regula Wallet din 30.11.2026, aplicata si depunerilor de pana acum: bonus egal cu suma depusa, doar pentru servicii;
 * din banii depusi, cel mult o treime la produse. Calculul este in WalletRuleSync. Clientii nu primesc email.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new WalletRuleSync)->run();
    }

    public function down(): void
    {
        DB::table('wallet_transactions')->where('type', WalletRuleSync::TYPE)->delete();
    }
};
