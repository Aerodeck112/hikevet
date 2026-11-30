<?php

namespace App\Services\Wallet;

use App\Enums\BalanceType;
use Illuminate\Support\Facades\DB;

/**
 * Aduce la regula noua de bonus tranzactiile Wallet facute dupa regula veche (inclusiv cele mutate din WordPress).
 *
 * Regula veche: la X lei depusi, X lei bonus servicii + X/2 lei bonus produse, doua solduri separate.
 * Regula noua: un singur bonus de 2X lei (sold wallet_service_bonus), din care cel mult 2X/3 la produse
 * (sold wallet_product_bonus = limita ramasa pentru produse).
 *
 * Pentru fiecare depunere veche: bonusul creste cu X, limita pentru produse cu X/6 (X/2 exista deja).
 * Tot ce s-a miscat pe vechiul bonus de produse (plati, restituiri, ajustari) se reflecta si in bonusul unic,
 * pentru ca acum o plata de produs scade si bonusul, si limita.
 *
 * Se poate rula de mai multe ori: pentru fiecare client se tine minte (in related_id) ultima tranzactie veche luata in calcul.
 */
class BonusRuleUpgrade
{
    public const TYPE = 'wallet_bonus_rule_change';

    /** Tipurile scrise pe soldul wallet_product_bonus dupa regula noua; nu se oglindesc in bonus. */
    public const NEW_LIMIT_TYPES = ['wallet_bonus_product_limit', 'wallet_product_limit_spend', 'wallet_product_limit_reversal',
        'wallet_product_limit_restore_consume', 'manual_product_limit_adjust', self::TYPE];

    /** @return array{clients:int,bonus_added:float,limit_added:float} */
    public function run(): array
    {
        $out = ['clients' => 0, 'bonus_added' => 0.0, 'limit_added' => 0.0];
        $users = DB::table('wallet_transactions')->whereIn('balance_type', [BalanceType::WalletServiceBonus->value, BalanceType::WalletProductBonus->value])
            ->where(fn ($q) => $q->where('type', 'wallet_bonus_services')->orWhere('balance_type', BalanceType::WalletProductBonus->value))
            ->distinct()->pluck('user_id');

        foreach ($users as $userId) {
            DB::transaction(function () use ($userId, &$out) {
                $done = (int) DB::table('wallet_transactions')->where('user_id', $userId)->where('type', self::TYPE)->max('related_id');

                $grants = DB::table('wallet_transactions')->where('user_id', $userId)->where('id', '>', $done)
                    ->where('balance_type', BalanceType::WalletServiceBonus->value)->where('type', 'wallet_bonus_services')->get(['id', 'amount_delta']);
                $productMoves = DB::table('wallet_transactions')->where('user_id', $userId)->where('id', '>', $done)
                    ->where('balance_type', BalanceType::WalletProductBonus->value)->whereNotIn('type', array_merge(self::NEW_LIMIT_TYPES, ['wallet_bonus_products']))
                    ->get(['id', 'amount_delta']);
                if ($grants->isEmpty() && $productMoves->isEmpty()) {
                    return;
                }

                $deposited = round((float) $grants->sum('amount_delta'), 2);
                $bonusDelta = round($deposited + (float) $productMoves->sum('amount_delta'), 2);
                $limitDelta = round($deposited / 6, 2);
                $last = max((int) $grants->max('id'), (int) $productMoves->max('id'));
                // Si randurile vechi de tip „bonus produse acordat” trebuie sa ramana in urma reperului, ca sa nu fie numarate din nou.
                $last = max($last, (int) DB::table('wallet_transactions')->where('user_id', $userId)->where('type', 'wallet_bonus_products')->max('id'));

                $note = sprintf('Bonus recalculat după regula nouă: bonusul este dublul sumei depuse (%s lei depuși cu regula veche), din care cel mult o treime la produse.',
                    number_format($deposited, 2, ',', '.'));
                $base = ['user_id' => $userId, 'type' => self::TYPE, 'points_delta' => 0, 'note' => $note, 'related_type' => 'bonus_rule_change',
                    'related_id' => $last, 'actor_id' => null, 'actor_name' => 'Regula nouă de bonus', 'pet_id' => null, 'reverses_id' => null, 'created_at' => now()];
                if ($bonusDelta != 0.0) {
                    DB::table('wallet_transactions')->insert($base + ['balance_type' => BalanceType::WalletServiceBonus->value, 'amount_delta' => $bonusDelta,
                        'idempotency_key' => "bonus2x:{$userId}:{$last}:bonus"]);
                }
                if ($limitDelta != 0.0) {
                    DB::table('wallet_transactions')->insert($base + ['balance_type' => BalanceType::WalletProductBonus->value, 'amount_delta' => $limitDelta,
                        'idempotency_key' => "bonus2x:{$userId}:{$last}:limit"]);
                }
                if ($bonusDelta == 0.0 && $limitDelta == 0.0) {
                    // Reperul trebuie salvat oricum, altfel aceleasi randuri ar fi verificate la fiecare rulare.
                    DB::table('wallet_transactions')->insert($base + ['balance_type' => BalanceType::WalletServiceBonus->value, 'amount_delta' => 0,
                        'idempotency_key' => "bonus2x:{$userId}:{$last}:bonus"]);
                }
                $out['clients']++;
                $out['bonus_added'] += $bonusDelta;
                $out['limit_added'] += $limitDelta;
            });
        }

        return $out;
    }
}
