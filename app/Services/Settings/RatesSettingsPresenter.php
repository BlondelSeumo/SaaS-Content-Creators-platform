<?php

namespace App\Services\Settings;

use App\Model\CreatorOffer;
use App\Model\User;
use App\Providers\GenericHelperServiceProvider;
use App\Providers\SettingsServiceProvider;
use App\Services\CreatorOfferService;
use Illuminate\Support\Carbon;

/**
 * View data for the Rates settings page: the regular prices with each bundle's discount
 * choice, and either the running offer or the form that starts one. Prices for bundles are
 * shown as the totals fans pay; the columns hold per-month prices (see CreatorOfferService).
 */
class RatesSettingsPresenter
{
    public const DEFAULT_OFFER_DISCOUNT = 30;
    public const DEFAULT_OFFER_DAYS = 7;

    public function __construct(private CreatorOfferService $offers)
    {
    }

    /** @return array<string, mixed> */
    public function present(User $user, ?CreatorOffer $offer, bool $offersEnabled): array
    {
        $regular = $this->offers->regularPrices($user, $offer);

        return [
            'ratesCurrencySymbol' => SettingsServiceProvider::getWebsiteCurrencySymbol(),
            'ratesCurrencyLeft' => SettingsServiceProvider::leftAlignedCurrencyPosition(),
            'ratesMonthlyPrice' => $regular[1] === null ? '' : number_format($regular[1], 2, '.', ''),
            'ratesBundles' => $this->bundles($regular),
            'ratesOffer' => $offer ? $this->runningOffer($user, $offer, $regular) : null,
            'ratesOfferForm' => !$offer && $offersEnabled ? $this->offerForm($regular) : null,
        ];
    }

    /**
     * @param array<int, float|null> $regular
     * @return list<array<string, mixed>>
     */
    private function bundles(array $regular): array
    {
        $bundles = [];
        foreach (CreatorOfferService::BUNDLE_MONTHS as $months) {
            $price = $regular[$months];
            $choice = CreatorOfferService::bundleChoice($regular[1], $price);
            $options = [['value' => '', 'label' => __("Don't offer")]];
            foreach (CreatorOfferService::BUNDLE_DISCOUNTS as $percent) {
                $options[] = ['value' => (string) $percent, 'label' => $percent === 0 ? __('No discount') : __(':percent% off', ['percent' => $percent])];
            }
            if ($choice === 'keep') {
                $options[] = ['value' => 'keep', 'label' => __('Keep current price')];
            }
            $bundles[] = [
                'months' => $months,
                'field' => 'bundle_discount_'.$months,
                'label' => trans_choice('months', $months, ['number' => $months]),
                'choice' => $choice,
                'keepPrice' => $choice === 'keep' ? number_format($price, 2, '.', '') : null,
                'options' => $options,
                'summary' => $price === null ? __('Not offered') : __(':total total · :monthly a month', [
                    'total' => $this->money($price * $months),
                    'monthly' => $this->money($price),
                ]),
            ];
        }

        return $bundles;
    }

    /**
     * @param array<int, float|null> $regular
     * @return array<string, mixed>
     */
    private function runningOffer(User $user, CreatorOffer $offer, array $regular): array
    {
        $percent = $this->offers->offerPercent($user, $offer);
        $rows = $this->priceRows($regular, $this->offers->regularPrices($user, null));
        $date = GenericHelperServiceProvider::userDate($offer->expires_at, $user)?->translatedFormat('D, M j');
        // Past its end (or saved without one): cron:resetOffers restores it, and End offer now does so at once.
        if ($offer->expires_at === null || $offer->expires_at->lte(Carbon::now())) {
            return [
                'state' => 'secondary',
                'stateLabel' => __('Ended'),
                'title' => $date ? __('Ended on :date', ['date' => $date]) : __('Offer ended'),
                'profileLabel' => null,
                'detail' => __('Fans still pay the offer prices until your regular prices come back on their own. You can also end it now.'),
                'note' => __('Your offer has ended. Prices you save here are your regular prices.'),
                'rows' => $rows,
            ];
        }
        $daysLeft = max(0, (int) ceil(Carbon::now()->diffInSeconds($offer->expires_at, false) / 86400));

        return [
            'state' => 'success',
            'stateLabel' => __('Running'),
            'title' => $percent > 0
                ? __(':percent% off until :date', ['percent' => $percent, 'date' => $date])
                : __('Offer prices until :date', ['date' => $date]),
            'profileLabel' => $percent > 0 ? __('Limited offer main label', ['discount' => $percent, 'days_remaining' => $daysLeft]) : null,
            'detail' => null,
            'note' => $percent > 0
                ? __('An offer runs until :date. Prices you save here are your regular prices, and the offer stays :percent% off them.', ['date' => $date, 'percent' => $percent])
                : __('An offer runs until :date. Prices you save here are your regular prices.', ['date' => $date]),
            'rows' => $rows,
        ];
    }

    /**
     * @param array<int, float|null> $regular
     * @return array<string, mixed>
     */
    private function offerForm(array $regular): array
    {
        $ends = fn (int $days) => __('Ends :date. Fans who subscribe during the offer keep the offer price when they renew.', [
            'date' => GenericHelperServiceProvider::userDate(Carbon::now()->addDays($days))->translatedFormat('D, M j'),
        ]);

        return [
            'discounts' => array_map(fn (int $percent) => [
                'value' => $percent,
                'label' => __(':percent% off', ['percent' => $percent]),
            ], CreatorOfferService::OFFER_DISCOUNTS),
            'days' => array_map(fn (int $days) => [
                'value' => $days,
                'label' => trans_choice('days', $days, ['number' => $days]),
                'ends' => $ends($days),
            ], CreatorOfferService::OFFER_DAYS),
            'defaultDiscount' => self::DEFAULT_OFFER_DISCOUNT,
            'defaultDays' => self::DEFAULT_OFFER_DAYS,
            'ends' => $ends(self::DEFAULT_OFFER_DAYS),
            'rows' => $this->priceRows($regular, CreatorOfferService::offerPrices($regular, self::DEFAULT_OFFER_DISCOUNT)),
        ];
    }

    /**
     * Before and after amounts as fans pay them: the monthly price and each bundle's total.
     * `price` is the regular per-month price that rates.js discounts when the choice changes.
     *
     * @param array<int, float|null> $regular
     * @param array<int, float|null> $offer
     * @return list<array<string, mixed>>
     */
    private function priceRows(array $regular, array $offer): array
    {
        $rows = [];
        foreach (array_keys(CreatorOfferService::PRICE_COLUMNS) as $months) {
            if ($regular[$months] === null && $offer[$months] === null) {
                continue;
            }
            $rows[] = [
                'months' => $months,
                'label' => $months === 1 ? __('Monthly') : trans_choice('months', $months, ['number' => $months]),
                'price' => $regular[$months] === null ? null : number_format($regular[$months], 2, '.', ''),
                'regular' => $regular[$months] === null ? null : $this->money($regular[$months] * $months),
                'offer' => $offer[$months] === null ? null : $this->money($offer[$months] * $months),
            ];
        }

        return $rows;
    }

    private function money(float $amount): string
    {
        return SettingsServiceProvider::getWebsiteFormattedAmount(number_format($amount, 2, '.', ','));
    }
}
