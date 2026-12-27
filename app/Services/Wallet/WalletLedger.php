<?php

namespace App\Services\Wallet;

use App\Enums\BalanceType;
use App\Enums\Permission;
use App\Models\Pet;
use App\Models\Treatment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Notifications\Notifier;
use App\Support\Audit;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registrul Wallet: portare a regulilor din hikevet-client-wallet-core 3.1.0, cu regula de bonus din 30.11.2026.
 *
 * Soldurile nu sunt stocate nicaieri: se calculeaza mereu ca suma a tranzactiilor.
 * Punctele de abonament si banii din Wallet sunt solduri separate; bonusurile nu sunt bani.
 *
 * La X lei depusi: X lei sold principal (banii clientului) + X lei bonus, in total 2X.
 * - Bonusul (sold wallet_service_bonus) se foloseste doar la servicii si acopera cel mult jumatate din pretul unui serviciu.
 * - Produsele se platesc doar din soldul principal, fara bonus, si din banii depusi cel mult o treime (X/3) poate merge
 *   la produse. Soldul wallet_product_bonus este limita ramasa pentru produse; o plata de produs scade si soldul, si limita.
 */
class WalletLedger
{
    /** Bonusul acordat la o depunere, fata de suma depusa (doar pentru servicii). */
    public const BONUS_MULTIPLIER = 1;

    /** Partea din banii depusi care se poate cheltui pe produse. */
    public const PRODUCT_SHARE = 1 / 3;

    /** Cuvinte din denumire care exclud automat bonusul (wallet_bonus_exclusion_reason, WAL:858). */
    public const BONUS_EXCLUSION_KEYWORDS = ['deparazit', 'antiparazitar', 'medicament', 'laborator extern', 'analiza externa',
        'implant', 'ct', 'rmn', 'reactiv', 'material chirurgical'];

    public function __construct(private readonly Notifier $notifier) {}

    public function amount(User $user, BalanceType $type): float
    {
        return round((float) WalletTransaction::query()->where('user_id', $user->id)->where('balance_type', $type->value)->sum('amount_delta'), 2);
    }

    public function points(User $user, BalanceType $type = BalanceType::Subscription): int
    {
        return (int) WalletTransaction::query()->where('user_id', $user->id)->where('balance_type', $type->value)->sum('points_delta');
    }

    /**
     * bonus / service_bonus = bonusul pentru servicii; product_limit = cat din banii depusi mai poate merge la produse;
     * product_bonus = cat se poate plati acum la produse (limita, dar nu mai mult decat soldul principal).
     *
     * @return array{subscription_points:int,principal:float,bonus:float,service_bonus:float,product_bonus:float,product_limit:float,service_buying_power:float,product_buying_power:float}
     */
    public function balances(User $user): array
    {
        $p = max(0, $this->amount($user, BalanceType::WalletPrincipal));
        $s = max(0, $this->amount($user, BalanceType::WalletServiceBonus));
        $limit = max(0, $this->amount($user, BalanceType::WalletProductBonus));
        $products = min($limit, $p);

        return [
            'subscription_points' => $this->points($user),
            'principal' => round($p, 2),
            'bonus' => round($s, 2),
            'service_bonus' => round($s, 2),
            'product_bonus' => round($products, 2),
            'product_limit' => round($limit, 2),
            'service_buying_power' => round($p + min($s, $p), 2),
            'product_buying_power' => round($products, 2),
        ];
    }

    public function hasActiveSubscription(User $user): bool
    {
        return $user->contracts()->where('status', 'active')->where('expires_at', '>', now())->exists();
    }

    public function record(User $user, string $type, BalanceType $balance, float $amountDelta = 0, int $pointsDelta = 0, string $note = '',
        string $relatedType = '', int $relatedId = 0, ?User $actor = null, ?Pet $pet = null, ?string $idempotencyKey = null, ?int $reversesId = null, ?string $actorName = null): WalletTransaction
    {
        return WalletTransaction::create([
            'user_id' => $user->id, 'type' => $type, 'balance_type' => $balance->value,
            'amount_delta' => round($amountDelta, 2), 'points_delta' => $pointsDelta, 'note' => $note ?: null,
            'related_type' => $relatedType ?: null, 'related_id' => $relatedId ?: null,
            'actor_id' => $actor?->id, 'actor_name' => $actorName ?? $actor?->name, 'pet_id' => $pet?->id,
            'idempotency_key' => $idempotencyKey, 'reverses_id' => $reversesId,
        ]);
    }

    /** Bonusul (servicii) si partea pentru produse la o depunere de $amount lei. @return array{bonus:float,product_limit:float} */
    public static function bonusFor(float $amount): array
    {
        return ['bonus' => round($amount * self::BONUS_MULTIPLIER, 2), 'product_limit' => round($amount * self::PRODUCT_SHARE, 2)];
    }

    /**
     * Alimentare: X lei principal + X lei bonus pentru servicii; din cei X lei, cel mult X/3 la produse. La clinica $actor este
     * angajatul; la plata online cu cardul $actor lipseste, iar $idempotencyKey (sesiunea Stripe) impiedica dubla creditare.
     */
    public function deposit(User $user, float $amount, ?User $actor, string $note = '', ?string $idempotencyKey = null, ?string $actorName = null): WalletTransaction
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new DomainException('Suma depusă trebuie să fie mai mare decât zero.');
        }
        if (! $this->hasActiveSubscription($user)) {
            throw new DomainException('Wallet-ul poate fi alimentat doar cu abonament activ.');
        }

        return DB::transaction(function () use ($user, $amount, $actor, $note, $idempotencyKey, $actorName) {
            ['bonus' => $bonus, 'product_limit' => $limit] = self::bonusFor($amount);
            $main = $this->record($user, 'wallet_deposit_principal', BalanceType::WalletPrincipal, $amount, 0,
                'Depunere client'.($note ? ' | '.$note : ''), 'wallet_credit', 0, $actor, null, $idempotencyKey, null, $actorName);
            $this->record($user, 'wallet_bonus_services', BalanceType::WalletServiceBonus, $bonus, 0, 'Bonus 100% servicii', 'wallet_credit', $main->id, $actor,
                null, $idempotencyKey ? $idempotencyKey.':services' : null, null, $actorName);
            $this->record($user, 'wallet_product_limit', BalanceType::WalletProductBonus, $limit, 0, 'Din suma depusă, cel mult o treime la produse', 'wallet_credit', $main->id, $actor,
                null, $idempotencyKey ? $idempotencyKey.':products' : null, null, $actorName);

            Audit::log('wallet.deposit', $main, "Alimentare Wallet {$amount} lei", null, ['amount' => $amount, 'bonus' => $bonus], $user->id);
            $this->notifier->client($user, 'Wallet promoțional alimentat', sprintf(
                'Sold principal: <strong>%s lei</strong>, din care cel mult <strong>%s lei</strong> la produse.<br>Bonus pentru servicii: <strong>%s lei</strong>.',
                self::money($amount), self::money($limit), self::money($bonus)), 'wallet_credit', $main->id);

            return $main;
        });
    }

    public function bonusExclusionReason(string $name): string
    {
        $n = mb_strtolower(Str::ascii(trim($name)));
        foreach (self::BONUS_EXCLUSION_KEYWORDS as $keyword) {
            if (str_contains($n, $keyword)) {
                return 'Categorie cu medicamente, consumabile sau cost extern';
            }
        }

        return '';
    }

    /**
     * Serviciu: bonusul acopera cel mult jumatate din pret, restul din soldul principal.
     * Produs: totul din soldul principal, in limita partii din banii depusi care poate merge la produse.
     *
     * @return array{principal_used:float,bonus_used:float,bonus_type:BalanceType,sufficient:bool,limit_ok:bool}
     */
    public function calculatePurchase(User $user, string $category, float $amount, bool $bonusBlocked = false): array
    {
        $amount = max(0, round($amount, 2));
        $b = $this->balances($user);
        if ($category === 'product') {
            return ['principal_used' => $amount, 'bonus_used' => 0.0, 'bonus_type' => BalanceType::WalletProductBonus,
                'sufficient' => $amount <= $b['principal'] + 0.0001 && $amount <= $b['product_limit'] + 0.0001, 'limit_ok' => $amount <= $b['product_limit'] + 0.0001];
        }
        $bonus = $bonusBlocked ? 0 : min($b['service_bonus'], round($amount / 2, 2));
        $principal = round($amount - $bonus, 2);

        return ['principal_used' => $principal, 'bonus_used' => round($bonus, 2), 'bonus_type' => BalanceType::WalletServiceBonus,
            'sufficient' => $principal <= $b['principal'] + 0.0001, 'limit_ok' => true];
    }

    /** Plata unui serviciu sau produs din Wallet (handle_wallet_purchase). */
    public function purchase(User $user, string $category, string $name, float $amount, User $actor, ?Pet $pet = null, string $notes = '', bool $manualBonusBlock = false): Treatment
    {
        $name = trim($name);
        if (! in_array($category, ['service', 'product'], true) || $name === '' || $amount <= 0) {
            throw new DomainException('Date tranzacție incomplete.');
        }
        if (! $this->hasActiveSubscription($user)) {
            throw new DomainException('Este necesar abonament activ.');
        }

        return DB::transaction(function () use ($user, $category, $name, $amount, $actor, $pet, $notes, $manualBonusBlock) {
            // Blocheaza contul pe durata operatiei: doua operatii simultane nu pot cheltui acelasi sold de doua ori.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $reason = $this->bonusExclusionReason($name);
            $blocked = $manualBonusBlock || $reason !== '';
            $calc = $this->calculatePurchase($user, $category, $amount, $blocked);

            if (! $calc['limit_ok']) {
                throw new DomainException('Din banii depuși, la produse se mai pot folosi doar '.self::money($this->balances($user)['product_limit']).' lei (cel mult o treime din fiecare depunere).');
            }
            if (! $calc['sufficient']) {
                throw new DomainException('Sold principal insuficient. Necesar: '.self::money($calc['principal_used']).' lei.');
            }

            $treatment = Treatment::create([
                'user_id' => $user->id, 'pet_id' => $pet?->id, 'pet_name' => $pet?->name, 'name' => $name,
                'price_standard' => $amount, 'points_used' => 0, 'payment_category' => $category,
                'principal_used' => $calc['principal_used'], 'bonus_used' => $calc['bonus_used'],
                'bonus_balance_type' => $calc['bonus_type']->value, 'bonus_blocked' => $blocked,
                'bonus_block_reason' => $reason ?: ($manualBonusBlock ? 'Exclus manual' : null),
                'notes' => $notes ?: null, 'actor_id' => $actor->id,
            ]);

            $note = ($category === 'product' ? 'Produs: ' : 'Serviciu: ').$name
                .($reason ? ' | Bonus exclus automat' : ($manualBonusBlock ? ' | Bonus exclus manual' : ''));

            $this->record($user, 'wallet_purchase_principal', BalanceType::WalletPrincipal, -$calc['principal_used'], 0, $note, 'wallet_purchase', $treatment->id, $actor, $pet);
            if ($calc['bonus_used'] > 0) {
                $this->record($user, 'wallet_service_bonus_spend', BalanceType::WalletServiceBonus, -$calc['bonus_used'], 0, $note, 'wallet_purchase', $treatment->id, $actor, $pet);
            }
            if ($category === 'product') {
                $this->record($user, 'wallet_product_limit_spend', BalanceType::WalletProductBonus, -$calc['principal_used'], 0, $note, 'wallet_purchase', $treatment->id, $actor, $pet);
            }

            Audit::log('wallet.purchase', $treatment, $note, null, ['amount' => $amount, 'principal' => $calc['principal_used'], 'bonus' => $calc['bonus_used']], $user->id);
            $this->notifier->client($user, 'Plată din Wallet promoțional', sprintf(
                'Valoare: <strong>%s lei</strong>.<br>Principal: <strong>%s lei</strong>.<br>Bonus: <strong>%s lei</strong>.',
                self::money($amount), self::money($calc['principal_used']), self::money($calc['bonus_used'])), 'wallet_purchase', $treatment->id);

            return $treatment;
        });
    }

    /** Serviciu inclus in abonament: consuma doar puncte de abonament (handle_add_treatment). */
    /**
     * Scade din punctele de abonament un serviciu inclus. $performedOn este ziua in care s-a facut serviciul, cand se
     * trece mai tarziu (nu in viitor); registrul pastreaza momentul real al inregistrarii.
     * Cu $exceptionReason se inregistreaza un produs sau o exceptie (de exemplu, o deparazitare pe care clinica
     * accepta s-o scada din puncte), cu valoarea in puncte pusa de angajat: doar cine poate face ajustari de sold,
     * cu motiv scris, vizibil in istoric, in jurnal si in notificarea catre client.
     */
    public function consumeSubscriptionService(User $user, string $name, int $points, User $actor, ?Pet $pet = null, float $unitPrice = 0, string $notes = '',
        ?CarbonInterface $performedOn = null, ?string $exceptionReason = null): Treatment
    {
        $name = trim($name);
        $exceptionReason = trim((string) $exceptionReason);
        $exception = $exceptionReason !== '';
        if ($name === '' || $points <= 0) {
            throw new DomainException('Date tratament incomplete.');
        }
        if ($performedOn && $performedOn->copy()->startOfDay()->gt(now()->startOfDay())) {
            throw new DomainException('Data serviciului nu poate fi în viitor.');
        }
        if ($exception && ! $actor->can(Permission::WALLET_ADJUST)) {
            throw new DomainException('Produsele și excepțiile din puncte le pot înregistra doar cei care pot face ajustări de sold.');
        }
        if (! $exception && str_contains(mb_strtolower(Str::ascii($name)), 'deparazit')) {
            throw new DomainException('Deparazitările nu sunt incluse în abonament. Dacă totuși se scad din puncte, alege „Produs sau excepție” și scrie motivul.');
        }

        return DB::transaction(function () use ($user, $name, $points, $actor, $pet, $unitPrice, $notes, $performedOn, $exception, $exceptionReason) {
            // Blocheaza contul pe durata operatiei: doua operatii simultane nu pot cheltui acelasi sold de doua ori.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            if ($this->points($user) < $points) {
                throw new DomainException('Puncte abonament insuficiente.');
            }

            $date = $performedOn?->toDateString();
            $treatment = Treatment::create([
                'user_id' => $user->id, 'pet_id' => $pet?->id, 'pet_name' => $pet?->name, 'name' => $name,
                'price_standard' => $unitPrice, 'points_used' => $points, 'payment_category' => 'subscription',
                'notes' => $notes ?: null, 'actor_id' => $actor->id, 'performed_on' => $date,
                'exception_reason' => $exception ? $exceptionReason : null,
            ]);

            $when = $date ? 'Efectuat la '.$performedOn->format('d.m.Y').' | ' : '';
            $why = $exception ? ' | Produs sau excepție aprobată de '.$actor->name.': '.$exceptionReason : '';
            $this->record($user, 'treatment_consume', BalanceType::Subscription, 0, -$points,
                trim(($pet ? 'Animal: '.$pet->name.' | ' : '').$when.$name.$why), 'treatment', $treatment->id, $actor, $pet);

            Audit::log($exception ? 'treatment.exception' : 'treatment.created', $treatment,
                ($exception ? 'Produs sau excepție scăzută din punctele de abonament: ' : 'Serviciu inclus în abonament: ').$name,
                null, array_filter(['points' => $points, 'performed_on' => $date, 'reason' => $exception ? $exceptionReason : null]), $user->id);
            $this->notifier->client($user, $exception ? 'Puncte de abonament folosite' : 'Serviciu utilizat din abonament',
                ($exception ? 'Produs sau serviciu: ' : 'Serviciu: ').'<strong>'.e($name).'</strong>.'
                .($date ? '<br>Data: <strong>'.$performedOn->format('d.m.Y').'</strong>.' : '')
                .'<br>Puncte: <strong>'.$points.'</strong>.', 'treatment', $treatment->id);

            return $treatment;
        });
    }

    /** Ajustare manuala: numele complet al angajatului este obligatoriu, soldul nu poate deveni negativ. */
    public function manualAdjust(User $user, BalanceType $balance, float $delta, string $employeeName, User $actor, string $reason = ''): WalletTransaction
    {
        if (! in_array($balance, BalanceType::adjustable(), true)) {
            throw new DomainException('Tip de sold invalid.');
        }
        if (! self::validEmployeeName($employeeName)) {
            throw new DomainException('Scrie numele și prenumele angajatului care aplică ajustarea.');
        }

        $delta = $balance->isPoints() ? (int) $delta : round($delta, 2);
        if ((float) $delta === 0.0) {
            throw new DomainException('Ajustarea nu poate fi zero.');
        }

        return DB::transaction(function () use ($user, $balance, $delta, $employeeName, $actor, $reason) {
            // Blocheaza contul pe durata operatiei: doua operatii simultane nu pot cheltui acelasi sold de doua ori.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $available = $balance->isPoints() ? $this->points($user, $balance) : $this->amount($user, $balance);
            if ($delta < 0 && abs($delta) > $available + 0.0001) {
                throw new DomainException('Sold insuficient pentru această ajustare.');
            }

            $employeeName = trim(preg_replace('/\s+/', ' ', $employeeName));
            $note = 'Ajustare manuală '.mb_strtolower($balance->label()).' | Aplicat de: '.$employeeName.($reason ? ' | Motiv: '.$reason : '');
            $type = $balance === BalanceType::WalletProductBonus ? 'manual_product_limit_adjust' : 'manual_balance_adjust';
            $tx = $this->record($user, $type, $balance, $balance->isPoints() ? 0 : $delta,
                $balance->isPoints() ? (int) $delta : 0, $note, 'manual_adjust', 0, $actor, null, null, null, $employeeName);

            Audit::log('wallet.manual_adjust', $tx, $note, null, ['balance' => $balance->value, 'delta' => $delta], $user->id);
            $this->notifier->client($user, 'Ajustare manuală sold', sprintf(
                'Tip sold: <strong>%s</strong>.<br>Modificare: <strong>%s %s</strong>.<br>Ajustare aplicată de: <strong>%s</strong>.%s',
                e($balance->label()), $balance->isPoints() ? (int) $delta : self::money($delta), $balance->isPoints() ? 'puncte' : 'lei',
                e($employeeName), $reason ? '<br>Motiv: '.e($reason) : ''), 'manual_adjust', $tx->id);

            return $tx;
        });
    }

    /** Stergere controlata: motiv obligatoriu, soldurile se restituie prin tranzactii inverse. */
    public function deleteTreatment(Treatment $treatment, string $reason, User $actor): void
    {
        if (trim($reason) === '') {
            throw new DomainException('Motivul ștergerii este obligatoriu.');
        }
        if ($treatment->isDeleted()) {
            throw new DomainException('Operațiunea este deja ștearsă.');
        }

        DB::transaction(function () use ($treatment, $reason, $actor) {
            $user = $treatment->client;
            $note = 'Restituire după ștergere: '.$treatment->name.' | Motiv: '.$reason;

            if ($treatment->payment_category === 'subscription') {
                $this->record($user, 'treatment_reversal', BalanceType::Subscription, 0, (int) $treatment->points_used, $note, 'treatment_delete', $treatment->id, $actor);
            } else {
                $this->record($user, 'wallet_purchase_reversal', BalanceType::WalletPrincipal, (float) $treatment->principal_used, 0, $note, 'treatment_delete', $treatment->id, $actor);
                if ((float) $treatment->bonus_used > 0) {
                    $this->record($user, 'wallet_bonus_reversal', BalanceType::WalletServiceBonus, (float) $treatment->bonus_used, 0, $note, 'treatment_delete', $treatment->id, $actor);
                }
                if ($treatment->payment_category === 'product') {
                    $this->record($user, 'wallet_product_limit_reversal', BalanceType::WalletProductBonus, (float) $treatment->principal_used, 0, $note, 'treatment_delete', $treatment->id, $actor);
                }
            }

            $treatment->forceFill(['deleted_at' => now(), 'deleted_by' => $actor->id, 'delete_reason' => $reason, 'restored_at' => null, 'restored_by' => null])->save();
            Audit::log('treatment.deleted', $treatment, $note, null, null, $user->id);
        });
    }

    /** Restaurare: operatiunea se aplica din nou doar daca exista sold suficient. */
    public function restoreTreatment(Treatment $treatment, User $actor): void
    {
        if (! $treatment->isDeleted()) {
            throw new DomainException('Operațiunea nu este ștearsă.');
        }

        DB::transaction(function () use ($treatment, $actor) {
            $user = $treatment->client;
            $note = 'Restaurare operațiune: '.$treatment->name;

            if ($treatment->payment_category === 'subscription') {
                if ($this->points($user) < (int) $treatment->points_used) {
                    throw new DomainException('Puncte insuficiente pentru restaurare.');
                }
                $this->record($user, 'treatment_restore_consume', BalanceType::Subscription, 0, -(int) $treatment->points_used, $note, 'treatment_restore', $treatment->id, $actor);
            } else {
                $isProduct = $treatment->payment_category === 'product';
                $principal = (float) $treatment->principal_used;
                $bonus = (float) $treatment->bonus_used;
                if ($this->amount($user, BalanceType::WalletPrincipal) + 0.0001 < $principal
                    || ($bonus > 0 && $this->amount($user, BalanceType::WalletServiceBonus) + 0.0001 < $bonus)
                    || ($isProduct && $this->amount($user, BalanceType::WalletProductBonus) + 0.0001 < $principal)) {
                    throw new DomainException('Sold insuficient pentru restaurare.');
                }
                $this->record($user, 'wallet_restore_consume', BalanceType::WalletPrincipal, -$principal, 0, $note, 'treatment_restore', $treatment->id, $actor);
                if ($bonus > 0) {
                    $this->record($user, 'wallet_bonus_restore_consume', BalanceType::WalletServiceBonus, -$bonus, 0, $note, 'treatment_restore', $treatment->id, $actor);
                }
                if ($isProduct) {
                    $this->record($user, 'wallet_product_limit_restore_consume', BalanceType::WalletProductBonus, -$principal, 0, $note, 'treatment_restore', $treatment->id, $actor);
                }
            }

            $treatment->forceFill(['deleted_at' => null, 'restored_at' => now(), 'restored_by' => $actor->id])->save();
            Audit::log('treatment.restored', $treatment, $note, null, null, $user->id);
        });
    }

    public static function validEmployeeName(string $name): bool
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if ($name === '') {
            return false;
        }

        return count(array_filter(preg_split('/\s+/u', $name))) >= 2 && mb_strlen($name) >= 5;
    }

    public static function money(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }
}
