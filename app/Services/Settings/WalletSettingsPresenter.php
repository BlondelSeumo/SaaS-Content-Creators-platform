<?php

namespace App\Services\Settings;

use App\Model\ManualPaymentMethod;
use App\Model\User;
use App\Model\UserPayoutAccount;
use App\Providers\PaymentsServiceProvider;
use App\Providers\SettingsServiceProvider;
use App\Services\Payments\VizzionPayPayments;
use Illuminate\Support\Collection;
use Illuminate\Support\ViewErrorBag;

/**
 * View data for the Wallet settings tabs. Moved out of the Blade views unchanged;
 * provider availability and preselection rules are not altered here.
 */
class WalletSettingsPresenter
{
    /** Online providers shown before "More payment options", as in the checkout dialog. */
    private const VISIBLE_METHODS = 4;

    /** Round amounts offered as quick choices; the ones inside the deposit limits show, four at most. */
    private const QUICK_AMOUNTS = [10, 25, 50, 100, 250, 500, 1000];

    public function __construct(private WalletPaymentMethodDefaults $defaults)
    {
    }

    /**
     * Deposit tab data: the enabled providers as tiles (logo, name, type and a short note), the
     * first four online providers shown with the rest behind "More payment options", the
     * preselected option, the amount limits with the quick amounts inside them, and which
     * validation errors reopen the manual transfer dialog. Layout: docs/settings-ui.md.
     */
    public function deposit(?array $lastDepositMethod, ?ViewErrorBag $errors = null): array
    {
        $depositPaymentMethods = [[
            'enabled' => VizzionPayPayments::isAvailable(true), 'id' => 'deposit-payment-vizzionpay', 'value' => 'payment-vizzionpay',
            'name' => 'VizzionPay', 'logo' => asset('/img/logos/vizzionpay.png'), 'type' => 'Pix', 'note' => __('Pay with Pix in Brazilian reais (BRL).'),
        ]];
        foreach ([
            'paypal' => [config('paypal.client_id') && config('paypal.secret'), __('Paypal'), __('Wallet & cards'), __('Pay with PayPal balance or linked cards.')],
            'stripe' => [getSetting('payments.stripe_secret_key') && getSetting('payments.stripe_public_key'), __('Stripe'), __('Cards & local methods'), __('Secure card checkout with supported local options.')],
            'nowpayments' => [getSetting('payments.nowpayments_api_key'), __('NowPayments'), __('Crypto'), __('Pay using supported cryptocurrencies.')],
            'mercado' => [getSetting('payments.mercado_access_token'), __('MercadoPago'), __('Cards & wallet'), __('Regional card and wallet payments.')],
            'ccbill' => [PaymentsServiceProvider::ccbillCredentialsProvided(), __('CCBill'), __('Card payments'), __('Card checkout through CCBill.')],
            'paystack' => [getSetting('payments.paystack_secret_key'), __('Paystack'), __('Cards & bank'), __('Card and bank payments where supported.')],
            'yookassa' => [getSetting('payments.yookassa_shop_id') && getSetting('payments.yookassa_secret_key'), __('YooMoney'), __('Cards & wallet'), __('YooKassa checkout with supported methods.')],
            'mollie' => [getSetting('payments.mollie_api_key'), __('Mollie'), __('Cards & local methods'), __('Mollie checkout with regional options.')],
            'flutterwave' => [getSetting('payments.flutterwave_secret_key'), __('Flutterwave'), __('Cards & mobile money'), __('Card and mobile money payments.')],
            'coingate' => [getSetting('payments.coingate_api_token'), __('CoinGate'), __('Crypto'), __('Pay using supported cryptocurrencies.')],
            'xendit' => [getSetting('payments.xendit_secret_key'), __('Xendit'), __('Cards, e-wallets & bank'), __('Regional payment methods through Xendit.')],
            'paddle' => [getSetting('payments.paddle_api_key') && getSetting('payments.paddle_hosted_checkout_url'), __('Paddle'), __('Cards & wallets'), __('Hosted checkout with card and wallet options.')],
            'cryptocom' => [getSetting('payments.cryptocom_secret_key'), __('Crypto.com'), __('Crypto'), __('Pay using Crypto.com supported assets.')],
            'oxxo' => [getSetting('payments.stripe_secret_key') && getSetting('payments.stripe_public_key') && getSetting('payments.stripe_oxxo_provider_enabled'), __('Oxxo'), __('Cash voucher'), __('Pay in cash using an OXXO voucher.')],
            'verotel' => [getSetting('payments.verotel_merchant_id') && getSetting('payments.verotel_shop_id') && getSetting('payments.verotel_signature_key'), __('Verotel'), __('Card payments'), __('Card checkout through Verotel.')],
            'razorpay' => [getSetting('payments.razorpay_api_key') && getSetting('payments.razorpay_api_secret'), __('Razorpay'), __('Cards, UPI & banking'), __('Regional checkout with card and bank options.')],
        ] as $key => [$enabled, $name, $type, $note]) {
            $depositPaymentMethods[] = [
                'enabled' => (bool) $enabled, 'id' => 'deposit-payment-'.$key, 'value' => 'payment-'.$key,
                'name' => $name, 'logo' => asset('/img/logos/'.$key.'.svg'), 'type' => $type, 'note' => $note,
            ];
        }
        $manualDepositMethods = ManualPaymentMethod::enabledFor(ManualPaymentMethod::DEPOSIT)
            ->map(fn ($method) => [
                'id' => $method->id,
                'key' => $method->key,
                'name' => $method->name,
                'instructions' => $method->instructions,
                'receiving_details' => $method->receiving_details ?? [],
                'request_fields' => $method->request_fields ?? [],
                'submission_settings' => $method->submission_settings ?? [],
            ])->all();
        if (!getSetting('payments.allow_manual_payments')) {
            $manualDepositMethods = [];
        }
        foreach ($manualDepositMethods as $manualMethod) {
            $depositPaymentMethods[] = [
                'enabled' => true,
                'id' => 'deposit-payment-manual-'.$manualMethod['id'],
                'value' => 'payment-manual',
                'manual_method_id' => $manualMethod['id'],
                'name' => $manualMethod['name'], 'logo' => null,
                'type' => __('Manual review'),
                'note' => __('Send payment using the instructions, then submit for review.'),
                'icon' => match ($manualMethod['key']) {
                    // The default deposit method ("Bank transfer") uses the legacy offline-payments key.
                    'offline', 'bank_transfer' => 'business-outline',
                    'pix' => 'qr-code-outline',
                    'crypto' => 'logo-bitcoin',
                    'paypal' => 'logo-paypal',
                    default => 'wallet-outline',
                },
            ];
        }
        $enabledDepositPaymentMethods = array_values(array_filter($depositPaymentMethods, fn ($method) => $method['enabled']));
        $enabledCount = count($enabledDepositPaymentMethods);
        $preferredDepositMethod = old('provider')
            ? ['provider' => old('provider'), 'manual_method_id' => old('manual_method_id')]
            : $lastDepositMethod;
        $selectedDepositMethodId = $this->defaults->depositOptionId($enabledDepositPaymentMethods, $preferredDepositMethod);

        // Like the checkout dialog, a long list shows the first four online providers and the rest behind "More payment
        // options", unless only one would be hidden; manual methods always show, and the toggle closes the list.
        $tiles = array_map(fn (array $method) => $method + ['column' => 'col-12 col-md-6'], $enabledDepositPaymentMethods);
        $onlineTiles = array_values(array_filter($tiles, fn (array $method) => !array_key_exists('manual_method_id', $method)));
        $manualTiles = array_values(array_filter($tiles, fn (array $method) => array_key_exists('manual_method_id', $method)));
        $shown = count($onlineTiles) > self::VISIBLE_METHODS + 1 ? self::VISIBLE_METHODS : count($onlineTiles);
        $moreTiles = array_slice($onlineTiles, $shown);
        // A manual tile left alone on its row fills it, as the original layout did for its manual tile.
        $rowTiles = $moreTiles === [] ? count($onlineTiles) + count($manualTiles) : count($manualTiles);
        if ($manualTiles !== [] && $rowTiles % 2 === 1) {
            $manualTiles[array_key_last($manualTiles)]['column'] = 'col-12';
        }

        // Field errors of a rejected manual submission reopen its dialog; the rest stay on the page.
        $errorMessages = collect($errors?->getBag('default')->getMessages() ?? []);
        $isDialogError = fn ($messages, string $key) => $key === 'submitted_fields' || str_starts_with($key, 'submitted_fields.');
        $selectedMethod = collect($enabledDepositPaymentMethods)->firstWhere('id', $selectedDepositMethodId);
        $depositDialogOpen = $errorMessages->contains($isDialogError) && isset($selectedMethod['manual_method_id']);
        $amount = old('amount');
        $depositAmount = is_scalar($amount) ? (string) $amount : '';
        $minimum = PaymentsServiceProvider::getDepositMinimumAmount();
        $maximum = PaymentsServiceProvider::getDepositMaximumAmount();

        return $this->amountField() + [
            'enabledDepositPaymentMethods' => $enabledDepositPaymentMethods,
            'enabledDepositPaymentMethodCount' => $enabledCount,
            'depositMethods' => array_slice($onlineTiles, 0, $shown),
            'depositMoreMethods' => $moreTiles,
            'depositMoreOpen' => in_array($selectedDepositMethodId, array_column($moreTiles, 'id'), true),
            'depositManualTiles' => $manualTiles,
            'manualDepositMethods' => $manualDepositMethods,
            'selectedDepositMethodId' => $selectedDepositMethodId,
            'depositAmount' => $depositAmount,
            'depositMinimum' => $minimum,
            'depositMaximum' => $maximum,
            'depositLimitsLabel' => $this->limitsLabel($minimum, $maximum),
            'depositAmountChoices' => array_map(fn (int $choice) => [
                'value' => $choice,
                'label' => SettingsServiceProvider::getWebsiteFormattedAmount($choice),
                'selected' => is_numeric($depositAmount) && (float) $depositAmount === (float) $choice,
            ], array_slice(array_values(array_filter(self::QUICK_AMOUNTS, fn (int $choice) => $choice >= $minimum && $choice <= $maximum)), 0, 4)),
            'depositPageErrors' => $errorMessages->when($depositDialogOpen, fn ($messages) => $messages->reject($isDialogError))->flatten()->all(),
            'depositDialogErrors' => $depositDialogOpen ? $errorMessages->filter($isDialogError)->flatten()->all() : [],
            'depositDialogOpen' => $depositDialogOpen,
        ];
    }

    /** Checkout billing fields, their current values and whether the panel must start open. */
    public function billing(User $user, Collection $countries, ?ViewErrorBag $errors): array
    {
        $billingFields = [
            'first_name' => ['label' => __('First name'), 'autocomplete' => 'given-name'],
            'last_name' => ['label' => __('Last name'), 'autocomplete' => 'family-name'],
            'billing_address' => ['label' => __('Address'), 'autocomplete' => 'street-address'],
            'city' => ['label' => __('City'), 'autocomplete' => 'address-level2'],
            'state' => ['label' => __('State'), 'autocomplete' => 'address-level1'],
            'postcode' => ['label' => __('Postal code'), 'autocomplete' => 'postal-code'],
        ];
        $billingValues = [];
        foreach ([...array_keys($billingFields), 'country'] as $billingField) {
            $value = old($billingField, $user->{$billingField});
            $billingValues[$billingField] = is_scalar($value) ? (string) $value : '';
        }
        $billingComplete = collect($billingValues)->every(fn ($value, $field) => mb_strlen(trim($value)) >= ($field === 'billing_address' ? 3 : 1) && mb_strlen($value) <= 255)
            && $countries->contains('name', $billingValues['country']);

        $errorBag = $errors?->getBag('default');

        return [
            'billingFields' => $billingFields,
            'billingValues' => $billingValues,
            'billingComplete' => $billingComplete,
            'billingExpanded' => !$billingComplete || ($errorBag !== null && collect(array_keys($billingValues))->contains(fn ($field) => $errorBag->has($field))),
            'billingSummary' => trim($billingValues['first_name'].' '.$billingValues['last_name']).' · '.$billingValues['city'].', '.$billingValues['country'],
        ];
    }

    /** Withdrawal amount limits, methods, saved payout accounts and the preselected method/account. */
    public function withdrawal(Collection $payoutAccounts, ?string $lastWithdrawalMethod): array
    {
        $withdrawalMethodOptions = PaymentsServiceProvider::getWithdrawalMethodOptions();
        $activePayoutAccounts = $payoutAccounts->where('is_active', true);
        $selectedWithdrawalMethod = $lastWithdrawalMethod !== null && array_key_exists($lastWithdrawalMethod, $withdrawalMethodOptions)
            ? (string) $lastWithdrawalMethod
            : (string) (collect($withdrawalMethodOptions)->keys()
                ->first(fn ($methodId) => $activePayoutAccounts->contains('manual_method_id', $methodId))
                ?? array_key_first($withdrawalMethodOptions));
        $methodPayoutAccounts = $activePayoutAccounts->where('manual_method_id', $selectedWithdrawalMethod);
        $feePercentage = (float) getSetting('payments.withdrawal_default_fee_percentage');
        $minimum = PaymentsServiceProvider::getWithdrawalMinimumAmount();
        $maximum = PaymentsServiceProvider::getWithdrawalMaximumAmount();

        return $this->amountField() + [
            'withdrawalMinimum' => $minimum,
            'withdrawalMaximum' => $maximum,
            'withdrawalLimitsLabel' => $this->limitsLabel($minimum, $maximum),
            // The one line under the amount; its limits sit beside the heading.
            'withdrawalFeeNote' => getSetting('payments.withdrawal_allow_fees') && $feePercentage > 0
                ? __('A :feeAmount% fee will be applied.', ['feeAmount' => $feePercentage])
                : '',
            'withdrawalMethodOptions' => $withdrawalMethodOptions,
            'activePayoutAccounts' => $activePayoutAccounts,
            'selectedWithdrawalMethod' => $selectedWithdrawalMethod,
            'methodPayoutAccounts' => $methodPayoutAccounts,
            'selectedWithdrawalPayoutAccountId' => ($methodPayoutAccounts->firstWhere('is_default', true) ?: $methodPayoutAccounts->first())?->id,
        ];
    }

    /** Currency parts of the shared amount field (elements.settings.wallet.amount-field) on both tabs. */
    private function amountField(): array
    {
        $symbol = SettingsServiceProvider::getWebsiteCurrencySymbol();
        $code = SettingsServiceProvider::getAppCurrencyCode();

        return [
            'walletCurrencySymbol' => $symbol,
            'walletCurrencyLeft' => SettingsServiceProvider::leftAlignedCurrencyPosition(),
            // Sites without a symbol already show the code in its place.
            'walletCurrencyCode' => $code === $symbol ? '' : $code,
        ];
    }

    /** The limits shown beside an amount heading, in the site's currency format. */
    private function limitsLabel(mixed $minimum, mixed $maximum): string
    {
        return __(':min min · :max max', [
            'min' => SettingsServiceProvider::getWebsiteFormattedAmount($minimum),
            'max' => SettingsServiceProvider::getWebsiteFormattedAmount($maximum),
        ]);
    }

    /** Payout-account dialog state: which view opens, the method being edited and the selectable methods. */
    public function payoutAccountDialog(?UserPayoutAccount $editingPayoutAccount, Collection $manualWithdrawalMethods, ?ViewErrorBag $errors): array
    {
        $editingPayoutAccountId = old('payout_account_id') ?? $editingPayoutAccount?->id;
        $errorKeys = $errors?->getBag('default')->keys() ?? [];
        $payoutAccountFormErrors = collect($errorKeys)->contains(fn ($key) => in_array($key, ['label', 'manual_method_id', 'payout_account_id', 'payout_account_mode', 'isDefault']) || str_starts_with($key, 'account_details'));
        $accountMethods = clone $manualWithdrawalMethods;
        // An account saved with a method that was later disabled can still be edited.
        if ($editingPayoutAccount?->manualMethod && !$accountMethods->contains('id', $editingPayoutAccount->manual_method_id)) {
            $accountMethods = $accountMethods->push($editingPayoutAccount->manualMethod);
        }

        return [
            'editingPayoutAccountId' => $editingPayoutAccountId,
            'selectedPayoutMethod' => (string) old('manual_method_id', $editingPayoutAccount?->manual_method_id ?: $manualWithdrawalMethods->first()?->id),
            'showPayoutAccountForm' => $editingPayoutAccountId || $payoutAccountFormErrors,
            'accountMethods' => $accountMethods,
        ];
    }

    /** Stripe Connect payout readiness shown as a status row on the Withdraw tab. */
    public function stripeConnect(User $user): array
    {
        [$state, $label, $copy, $actionUrl, $actionLabel] = match (true) {
            !$user->country_id => ['warning', __('Country needed'), __('You must set the country on your profile before you can start onboarding and withdraw money'), route('my.settings', ['type' => 'profile']), __('Set your country')],
            !$user->stripe_account_id => ['secondary', __('Not started'), __("We're using Stripe to get you paid quickly and keep your personal and payment information secure. Thousands of companies around the world trust Stripe to process payments for their users. Set up a Stripe account to get paid with us"), route('withdrawals.onboarding'), __('Start onboarding')],
            !$user->stripe_onboarding_verified => ['warning', __('Pending verification'), __('Your onboarding request is pending approval'), route('withdrawals.onboarding'), __('Update details')],
            default => ['success', __('Ready'), __('Your Stripe account is set up to receive withdrawals.'), route('withdrawals.onboarding'), __('Update details')],
        };

        return [
            'stripeConnectReady' => $state === 'success',
            'stripeConnectState' => $state,
            'stripeConnectLabel' => $label,
            'stripeConnectCopy' => $copy,
            'stripeConnectActionUrl' => $actionUrl,
            'stripeConnectActionLabel' => $actionLabel,
        ];
    }
}
