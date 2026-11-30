<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\OnlinePayment;
use App\Models\WalletTopupRequest;
use App\Services\Clients\ClientAccounts;
use App\Services\Notifications\Notifier;
use App\Services\Payments\StripeCheckout;
use App\Services\Seo\Seo;
use App\Services\Wallet\WalletLedger;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DashboardController extends Controller
{
    public function index(Request $request, Seo $seo, WalletLedger $ledger)
    {
        $user = $request->user();
        $seo->page(__('Contul meu'));
        $seo->noindex = true;

        $pets = $user->activePets()->get();
        $contracts = $user->contracts()->with('pet')->latest('id')->get();
        $treatments = $user->treatments()->whereNull('deleted_at')->latest('id')->limit(40)->get();
        $topups = WalletTopupRequest::query()->where('user_id', $user->id)->latest('id')->limit(5)->get();
        $hasActive = $ledger->hasActiveSubscription($user);

        // Abonamentul curent al fiecarui animal: activ, apoi in asteptare, apoi cel mai recent.
        $byPet = $contracts->groupBy('pet_id')->map(fn ($list) => $list->sortBy(fn ($c) => [
            ['active' => 0, 'awaiting_clinic' => 1][$c->status->value] ?? 2, -($c->expires_at?->timestamp ?? 0)])->first());

        return view('account.dashboard', [
            'seo' => $seo, 'user' => $user,
            'pets' => $pets,
            'petContracts' => $byPet,
            'petServices' => $treatments->groupBy('pet_id'),
            'contracts' => $contracts,
            'balances' => $ledger->balances($user),
            'hasActive' => $hasActive,
            'period' => $this->pointsPeriod($user, $ledger),
            'transactions' => $user->walletTransactions()->latest('id')->limit(60)->get(),
            'treatments' => $treatments,
            'notifications' => $user->clientNotifications()->limit(20)->get(),
            'topups' => $topups,
            'todo' => $this->todo($user, $contracts, $topups),
            'cardPayments' => StripeCheckout::enabled(),
            'onlinePayments' => OnlinePayment::query()->where('user_id', $user->id)->whereIn('status', ['paid', 'paid_needs_review', 'pending'])->latest('id')->limit(5)->get(),
        ]);
    }

    /** Ce are clientul de facut acum, in ordinea importantei. */
    private function todo($user, $contracts, $topups): array
    {
        $items = [];
        foreach ($contracts->where('status', \App\Enums\ContractStatus::AwaitingClinic) as $c) {
            $items[] = ['kind' => 'pay', 'contract' => $c];
        }
        foreach ($contracts->where('status', \App\Enums\ContractStatus::Active) as $c) {
            if ($c->expires_at && $c->expires_at->isFuture() && $c->expires_at->lte(now()->addDays(14))) {
                $items[] = ['kind' => 'renew', 'contract' => $c];
            }
        }
        foreach ($topups->where('status', 'pending') as $t) {
            $items[] = ['kind' => 'topup', 'topup' => $t];
        }
        if ($user->must_set_password) {
            $items[] = ['kind' => 'password'];
        }

        return $items;
    }

    /** Punctele perioadei curente (primite la plata abonamentelor active, folosite de atunci). */
    private function pointsPeriod($user, WalletLedger $ledger): array
    {
        $remaining = $ledger->points($user);
        $since = $user->contracts()->where('status', 'active')->min('paid_at');
        if (! $since) {
            return ['received' => 0, 'used' => 0, 'remaining' => $remaining, 'percent' => null];
        }
        $received = (int) $user->walletTransactions()->where('balance_type', 'subscription')->where('created_at', '>=', $since)
            ->where('points_delta', '>', 0)->where('type', '!=', 'treatment_reversal')->sum('points_delta');
        $base = max($received, $remaining, 1);

        return ['received' => $received, 'used' => max(0, $received - $remaining), 'remaining' => $remaining,
            'percent' => (int) round(max(0, min(100, $remaining / $base * 100)))];
    }

    /** Contractul se descarca doar de catre titular; fisierul nu are URL public. */
    public function contractPdf(Request $request, Contract $contract)
    {
        abort_unless($contract->user_id === $request->user()->id, 403);
        abort_unless($contract->pdf_path && Storage::disk('private')->exists($contract->pdf_path), 404);
        Audit::log('contract.downloaded', $contract, 'Contract descărcat de client', null, null, $contract->user_id);

        return Storage::disk('private')->download($contract->pdf_path, 'contract-'.$contract->number.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /** Clientul doar solicita alimentarea; soldul se schimba numai cand personalul confirma plata la clinica. */
    public function requestTopup(Request $request, WalletLedger $ledger, Notifier $notifier)
    {
        $user = $request->user();
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:20000']], [], ['amount' => __('suma')]);

        if (! $ledger->hasActiveSubscription($user)) {
            return back()->withFragment('wallet')->with('error', __('Wallet-ul poate fi alimentat doar cu abonament activ.'));
        }

        $amount = round((float) $data['amount'], 2);
        $topup = WalletTopupRequest::create(['user_id' => $user->id, 'amount' => $amount]);
        $html = 'Clientul <strong>'.e($user->name).'</strong> a solicitat o depunere de <strong>'.WalletLedger::money($amount).' lei</strong>.<br>'
            .'După confirmarea plății la clinică: sold principal '.WalletLedger::money($amount).' lei (din care cel mult '.WalletLedger::money(WalletLedger::bonusFor($amount)['product_limit'])
            .' lei la produse) și bonus pentru servicii '.WalletLedger::money(WalletLedger::bonusFor($amount)['bonus']).' lei.';
        $notifier->client($user, 'Solicitare alimentare Wallet promoțional', $html, 'wallet_request', $topup->id);
        $notifier->send(Settings::emails('mail.clinic_recipients'), 'HikeVet - solicitare wallet la clinică', $html, 'wallet_request', 'wallet_request', $topup->id, $user->id);

        return back()->withFragment('wallet')->with('status', __('Solicitarea a fost trimisă. Plata se face la clinică, iar soldul apare după confirmare.'));
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'], 'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:250'], 'city' => ['nullable', 'string', 'max:120'],
            'marketing' => ['nullable', 'boolean'],
        ]);

        $user->forceFill(['name' => $data['name'], 'phone' => $data['phone'] ?? null, 'address' => $data['address'] ?? null, 'city' => $data['city'] ?? null,
            'marketing_opt_in_at' => $request->boolean('marketing') ? ($user->marketing_opt_in_at ?? now()) : null])->save();

        return back()->withFragment('profil')->with('status', __('Datele au fost salvate.'));
    }

    public function resendActivation(Request $request, ClientAccounts $accounts)
    {
        $accounts->sendActivation($request->user());

        return back()->with('status', __('Am retrimis emailul pentru setarea parolei.'));
    }
}
