<?php

namespace App\Services\Cards;

use App\Enums\ContractStatus;
use App\Enums\GiftCardStatus;
use App\Enums\SubscriptionCardStatus;
use App\Models\Contract;
use App\Models\GiftCard;
use App\Models\GiftCardMovement;
use App\Models\SubscriptionCard;
use App\Models\User;
use App\Support\Audit;
use App\Support\CardSerial;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Operatiunile de la receptie pe cardurile fizice. Fiecare operatiune blocheaza randul cardului,
 * scrie miscarea (la cardurile cadou) si lasa o urma in jurnalul de audit.
 * Cardul cadou nu este legat de Wallet: soldul lui se tine separat, in lei.
 */
class CardDesk
{
    public function activateGift(GiftCard $card, float $value, ?int $clientId, ?string $note, User $actor): GiftCard
    {
        $value = round($value, 2);
        if ($value <= 0) {
            throw new DomainException('Valoarea cardului trebuie să fie mai mare decât zero.');
        }

        return DB::transaction(function () use ($card, $value, $clientId, $note, $actor) {
            $card = GiftCard::query()->lockForUpdate()->findOrFail($card->id);
            if ($card->status !== GiftCardStatus::Available) {
                throw new DomainException('Cardul '.$card->serial.' a fost deja activat sau anulat.');
            }

            $card->forceFill([
                'status' => GiftCardStatus::Active, 'value' => $value, 'balance' => $value, 'user_id' => $clientId,
                'activated_at' => now(), 'activated_by' => $actor->id, 'notes' => $note ?: $card->notes,
            ])->save();
            $this->movement($card, 'activare', $value, $note, $actor);
            Audit::log('gift_card.activated', $card, 'Card cadou '.$card->serial.' activat cu '.$this->lei($value), null, ['value' => $value], $clientId);

            return $card;
        });
    }

    public function redeemGift(GiftCard $card, float $amount, ?string $note, User $actor): GiftCard
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new DomainException('Suma trebuie să fie mai mare decât zero.');
        }

        return DB::transaction(function () use ($card, $amount, $note, $actor) {
            $card = GiftCard::query()->lockForUpdate()->findOrFail($card->id);
            if ($card->status !== GiftCardStatus::Active) {
                throw new DomainException('Cardul '.$card->serial.' nu este activ ('.$card->status->label().').');
            }
            $balance = round((float) $card->balance, 2);
            if ($amount > $balance) {
                throw new DomainException('Pe card au rămas doar '.$this->lei($balance).'.');
            }

            $after = round($balance - $amount, 2);
            $card->forceFill(['balance' => $after, 'status' => $after <= 0 ? GiftCardStatus::Spent : GiftCardStatus::Active])->save();
            $this->movement($card, 'folosire', -$amount, $note, $actor);
            Audit::log('gift_card.redeemed', $card, 'Plată de '.$this->lei($amount).' cu cardul cadou '.$card->serial.', rămân '.$this->lei($after),
                ['balance' => $balance], ['balance' => $after], $card->user_id);

            return $card;
        });
    }

    public function cancelGift(GiftCard $card, string $reason, User $actor): GiftCard
    {
        return DB::transaction(function () use ($card, $reason, $actor) {
            $card = GiftCard::query()->lockForUpdate()->findOrFail($card->id);
            if ($card->status === GiftCardStatus::Cancelled) {
                throw new DomainException('Cardul este deja anulat.');
            }

            $balance = round((float) $card->balance, 2);
            $card->forceFill(['status' => GiftCardStatus::Cancelled, 'balance' => 0])->save();
            $this->movement($card, 'anulare', -$balance, $reason, $actor);
            Audit::log('gift_card.cancelled', $card, 'Card cadou '.$card->serial.' anulat: '.$reason, ['balance' => $balance], ['balance' => 0], $card->user_id);

            return $card;
        });
    }

    public function assignSubscription(SubscriptionCard $card, Contract $contract, User $actor): SubscriptionCard
    {
        if (! in_array($contract->status, [ContractStatus::Active, ContractStatus::AwaitingClinic], true)) {
            throw new DomainException('Cardul se poate da doar pentru un abonament activ sau care așteaptă plata la clinică.');
        }

        return DB::transaction(function () use ($card, $contract, $actor) {
            $card = SubscriptionCard::query()->lockForUpdate()->findOrFail($card->id);
            if ($card->status !== SubscriptionCardStatus::Available) {
                throw new DomainException('Cardul '.$card->serial.' nu este disponibil ('.$card->status->label().').');
            }
            $existing = SubscriptionCard::query()->where('contract_id', $contract->id)->where('status', SubscriptionCardStatus::Assigned)->value('serial');
            if ($existing) {
                throw new DomainException('Contractul '.$contract->number.' are deja cardul '.$existing.'. Dacă a fost pierdut, anulează-l întâi.');
            }

            $card->forceFill(['status' => SubscriptionCardStatus::Assigned, 'contract_id' => $contract->id, 'assigned_at' => now(), 'assigned_by' => $actor->id])->save();
            Audit::log('subscription_card.assigned', $card, 'Card '.$card->serial.' dat pentru abonamentul '.$contract->number.' ('.$contract->pet_name.')',
                null, ['contract' => $contract->number], $contract->user_id);

            return $card;
        });
    }

    /** Corecteaza o alocare gresita: cardul revine disponibil. Pentru carduri pierdute sau deteriorate se foloseste anularea. */
    public function releaseSubscription(SubscriptionCard $card, string $reason, User $actor): SubscriptionCard
    {
        return DB::transaction(function () use ($card, $reason) {
            $card = SubscriptionCard::query()->lockForUpdate()->findOrFail($card->id);
            if ($card->status !== SubscriptionCardStatus::Assigned) {
                throw new DomainException('Cardul nu este alocat.');
            }
            $contract = $card->contract;
            $card->forceFill(['status' => SubscriptionCardStatus::Available, 'contract_id' => null, 'assigned_at' => null, 'assigned_by' => null])->save();
            Audit::log('subscription_card.released', $card, 'Alocarea cardului '.$card->serial.' a fost anulată: '.$reason,
                ['contract' => $contract?->number], null, $contract?->user_id);

            return $card;
        });
    }

    public function cancelSubscription(SubscriptionCard $card, string $reason, User $actor): SubscriptionCard
    {
        return DB::transaction(function () use ($card, $reason) {
            $card = SubscriptionCard::query()->lockForUpdate()->findOrFail($card->id);
            if ($card->status === SubscriptionCardStatus::Cancelled) {
                throw new DomainException('Cardul este deja anulat.');
            }
            $card->forceFill(['status' => SubscriptionCardStatus::Cancelled])->save();
            Audit::log('subscription_card.cancelled', $card, 'Card '.$card->serial.' anulat: '.$reason, null, null, $card->contract?->user_id);

            return $card;
        });
    }

    /**
     * Adauga serii noi, in continuarea celor existente. Se foloseste dupa ce s-au tiparit carduri noi.
     *
     * @param  class-string<GiftCard|SubscriptionCard>  $model
     * @return array{0:string,1:string} prima si ultima serie adaugata
     */
    public function addSerials(string $model, int $count): array
    {
        if ($count < 1 || $count > 500) {
            throw new DomainException('Poți adăuga între 1 și 500 de serii o dată.');
        }
        $prefix = $model === GiftCard::class ? CardSerial::GIFT_PREFIX : CardSerial::SUBSCRIPTION_PREFIX;

        return DB::transaction(function () use ($model, $prefix, $count) {
            $last = (int) $model::query()->where('serial', 'like', $prefix.'%')->lockForUpdate()->get(['serial'])
                ->map(fn ($c) => (int) substr($c->serial, strlen($prefix)))->max();
            for ($i = 1; $i <= $count; $i++) {
                $model::query()->create(['serial' => CardSerial::make($prefix, $last + $i), 'status' => 'disponibil']);
            }
            $range = [CardSerial::make($prefix, $last + 1), CardSerial::make($prefix, $last + $count)];
            Audit::log($model === GiftCard::class ? 'gift_card.serials_added' : 'subscription_card.serials_added', null, 'Serii adăugate: '.$range[0].' – '.$range[1]);

            return $range;
        });
    }

    private function movement(GiftCard $card, string $type, float $amount, ?string $note, User $actor): void
    {
        GiftCardMovement::query()->create([
            'gift_card_id' => $card->id, 'type' => $type, 'amount' => $amount, 'balance_after' => $card->balance,
            'note' => $note ? mb_substr($note, 0, 255) : null, 'actor_id' => $actor->id, 'created_at' => now(),
        ]);
    }

    private function lei(float $value): string
    {
        return number_format($value, 2, ',', '.').' lei';
    }
}
