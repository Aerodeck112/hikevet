<?php

namespace App\Services\Wallet;

use App\Enums\BalanceType;
use Illuminate\Support\Facades\DB;

/**
 * Aduce soldurile de bonus ale fiecarui client la regula Wallet din 30.11.2026, pornind de la istoric:
 *
 *   bonus (servicii)       = suma depusa - bonusul folosit la servicii (plati nesterse) + ajustarile manuale ale bonusului
 *   limita pentru produse  = o treime din suma depusa - cat s-a platit din sold pe produse (plati nesterse)
 *                            + ajustarile manuale ale limitei
 *
 * Soldul principal (banii clientului) nu se atinge. Pentru fiecare client se scrie cate o tranzactie de corectie
 * pe bonus si pe limita, doar daca soldul de acum difera de cel calculat. Bonusul vechi pentru produse (X/2 din
 * regula veche) si orice corectie anterioara (versiunea 0.7.1) dispar in calcul, pentru ca rezultatul depinde doar de
 * depuneri, plati si ajustari. Rularea repetata nu mai schimba nimic. Clientii nu primesc email.
 *
 * Se ruleaza o data, la actualizare (migrare), si dupa importul din WordPress.
 */
class WalletRuleSync
{
    public const TYPE = 'wallet_rule_sync';

    /** @return array{clients:int,bonus_delta:float,limit_delta:float} */
    public function run(): array
    {
        $out = ['clients' => 0, 'bonus_delta' => 0.0, 'limit_delta' => 0.0];
        $users = DB::table('wallet_transactions')->whereIn('balance_type', [BalanceType::WalletPrincipal->value, BalanceType::WalletServiceBonus->value,
            BalanceType::WalletProductBonus->value])->distinct()->pluck('user_id');

        foreach ($users as $userId) {
            DB::transaction(function () use ($userId, &$out) {
                $tx = fn () => DB::table('wallet_transactions')->where('user_id', $userId);
                $deposited = (float) $tx()->where('balance_type', BalanceType::WalletPrincipal->value)->where('type', 'wallet_deposit_principal')->sum('amount_delta');
                $treatments = fn (string $category) => DB::table('treatments')->where('user_id', $userId)->where('payment_category', $category)->whereNull('deleted_at');
                $serviceBonusUsed = (float) $treatments('service')->sum('bonus_used');
                $productSpent = (float) $treatments('product')->sum('principal_used');
                $bonusAdjust = (float) $tx()->where('balance_type', BalanceType::WalletServiceBonus->value)->where('type', 'manual_balance_adjust')->sum('amount_delta');
                $limitAdjust = (float) $tx()->where('balance_type', BalanceType::WalletProductBonus->value)->where('type', 'manual_product_limit_adjust')->sum('amount_delta');

                $bonusTarget = max(0, round($deposited * WalletLedger::BONUS_MULTIPLIER - $serviceBonusUsed + $bonusAdjust, 2));
                $limitTarget = max(0, round($deposited * WalletLedger::PRODUCT_SHARE - $productSpent + $limitAdjust, 2));
                $bonusDelta = round($bonusTarget - (float) $tx()->where('balance_type', BalanceType::WalletServiceBonus->value)->sum('amount_delta'), 2);
                $limitDelta = round($limitTarget - (float) $tx()->where('balance_type', BalanceType::WalletProductBonus->value)->sum('amount_delta'), 2);
                if (abs($bonusDelta) < 0.005 && abs($limitDelta) < 0.005) {
                    return;
                }

                $note = sprintf('Wallet recalculat după regula nouă: bonus egal cu suma depusă (%s lei), doar pentru servicii; din banii depuși, cel mult o treime la produse.',
                    number_format($deposited, 2, ',', '.'));
                $base = ['user_id' => $userId, 'type' => self::TYPE, 'points_delta' => 0, 'note' => $note, 'related_type' => 'wallet_rule_sync', 'related_id' => null,
                    'actor_id' => null, 'actor_name' => 'Regula Wallet', 'pet_id' => null, 'reverses_id' => null, 'idempotency_key' => null, 'created_at' => now()];
                if (abs($bonusDelta) >= 0.005) {
                    DB::table('wallet_transactions')->insert($base + ['balance_type' => BalanceType::WalletServiceBonus->value, 'amount_delta' => $bonusDelta]);
                }
                if (abs($limitDelta) >= 0.005) {
                    DB::table('wallet_transactions')->insert($base + ['balance_type' => BalanceType::WalletProductBonus->value, 'amount_delta' => $limitDelta]);
                }
                $out['clients']++;
                $out['bonus_delta'] += $bonusDelta;
                $out['limit_delta'] += $limitDelta;
            });
        }

        return $out;
    }
}
