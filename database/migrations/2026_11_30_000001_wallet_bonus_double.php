<?php

use App\Services\Wallet\BonusRuleUpgrade;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Regula noua a bonusului Wallet (bonus = dublul sumei depuse, cel mult o treime la produse), aplicata si
 * depunerilor facute pana acum. Detaliile calculului sunt in BonusRuleUpgrade. Clientii nu primesc email.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new BonusRuleUpgrade)->run();
    }

    public function down(): void
    {
        DB::table('wallet_transactions')->where('type', BonusRuleUpgrade::TYPE)->delete();
    }
};
