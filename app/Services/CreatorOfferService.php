<?php

namespace App\Services;

use App\Model\CreatorOffer;
use App\Model\User;
use App\Providers\SettingsServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Subscription prices and limited-time offers on the Rates settings page.
 *
 * The user's price columns always hold what checkout charges. The 3, 6 and 12 month
 * columns are per-month prices that checkout multiplies by the bundle length. While an
 * offer runs, its creator_offers row keeps the regular prices and the user's columns hold
 * the regular prices less the offer's percentage. Ending or expiring the offer copies the
 * regular prices back. Rules: docs/payments-and-paywalls.md.
 */
class CreatorOfferService
{
    /** Price column for each subscription length in months. */
    public const PRICE_COLUMNS = [
        1 => 'profile_access_price',
        3 => 'profile_access_price_3_months',
        6 => 'profile_access_price_6_months',
        12 => 'profile_access_price_12_months',
    ];

    public const BUNDLE_MONTHS = [3, 6, 12];

    /** A bundle's per-month price is the monthly price less one of these percentages. */
    public const BUNDLE_DISCOUNTS = [0, 5, 10, 15, 20, 25, 30, 40, 50];

    public const OFFER_DISCOUNTS = [10, 20, 30, 40, 50];
    public const OFFER_DAYS = [3, 7, 14, 30];

    public static function cents(float $price): int
    {
        return (int) round($price * 100);
    }

    /** The price less a whole percentage, rounded half up to the cent as rates.js does. */
    public static function discounted(float $price, int $percent): float
    {
        return round(self::cents($price) * (100 - $percent) / 100) / 100;
    }

    /**
     * @param array<int, float|null> $prices prices by subscription length
     * @return array<int, float|null>
     */
    public static function offerPrices(array $prices, int $percent): array
    {
        return array_map(fn (?float $price) => $price === null ? null : self::discounted($price, $percent), $prices);
    }

    /** The whole percentage a price is below a regular price (0 when it is not lower). */
    public static function percentOff(?float $regular, ?float $price): int
    {
        $regularCents = self::cents((float) $regular);
        if ($price === null || $regularCents <= 0) {
            return 0;
        }

        return max(0, (int) round(100 - self::cents($price) * 100 / $regularCents));
    }

    /**
     * The "% off" each bundle button shows on the profile, keyed by the button's days: the
     * running offer's discount for that bundle, otherwise what the bundle saves against the
     * monthly price. 0 shows no label.
     *
     * @param array<int|string, float|int> $offerDiscounts the profile's offer discounts by days
     * @return array<int, int> by the button's days (90, 182, 365)
     */
    public static function bundleButtonDiscounts(User $user, array $offerDiscounts): array
    {
        $discounts = [];
        foreach ([90 => 3, 182 => 6, 365 => 12] as $days => $months) {
            $bundle = $user->getAttribute(self::PRICE_COLUMNS[$months]);
            if ($bundle === null) {
                $discounts[$days] = 0;

                continue;
            }
            $offerDiscount = max(0, (int) round($offerDiscounts[$days] ?? 0));
            $discounts[$days] = $offerDiscount ?: self::percentOff((float) $user->profile_access_price, (float) $bundle);
        }

        return $discounts;
    }

    /** The form choice that gives a saved bundle price: '' (not offered), a percentage, or 'keep'. */
    public static function bundleChoice(?float $monthly, ?float $bundle): string
    {
        if ($bundle === null) {
            return '';
        }
        foreach ($monthly === null ? [] : self::BUNDLE_DISCOUNTS as $percent) {
            if (self::cents(self::discounted($monthly, $percent)) === self::cents($bundle)) {
                return (string) $percent;
            }
        }

        return 'keep';
    }

    /**
     * Regular prices by subscription length: the offer row's copy while an offer runs.
     *
     * @return array<int, float|null>
     */
    public function regularPrices(User $user, ?CreatorOffer $offer): array
    {
        return $offer ? $this->priceColumns($offer, 'old_') : $this->priceColumns($user);
    }

    /** The whole percentage an offer takes off the regular monthly price. */
    public function offerPercent(User $user, CreatorOffer $offer): int
    {
        return self::percentOff((float) $offer->old_profile_access_price, (float) $user->profile_access_price);
    }

    /**
     * Regular prices from the Rates form: the monthly price and, per bundle, '' or null (not
     * offered), 'keep' (the saved price) or a percentage off the monthly price.
     *
     * @param array<int, string|null> $bundleChoices by bundle length in months
     * @return array<int, float|null>
     */
    public function pricesFromForm(User $user, ?CreatorOffer $offer, float $monthly, array $bundleChoices): array
    {
        $saved = $this->regularPrices($user, $offer);
        $prices = [1 => round($monthly, 2)];
        foreach (self::BUNDLE_MONTHS as $months) {
            $choice = (string) ($bundleChoices[$months] ?? '');
            $prices[$months] = match ($choice) {
                '' => null,
                'keep' => $saved[$months],
                default => self::discounted($prices[1], (int) $choice),
            };
        }

        return $prices;
    }

    /**
     * Bundle prices must stay in the site's subscription price range (the form validates the
     * monthly price itself), and prices less a running offer must not go below the minimum.
     *
     * @param array<int, float|null> $prices regular prices by subscription length
     * @return array<int, string> error message by subscription length
     */
    public function priceErrors(array $prices, int $offerPercent): array
    {
        $minimum = self::cents((float) getSetting('payments.minimum_subscription_price'));
        $maximum = self::cents((float) getSetting('payments.maximum_subscription_price'));
        $errors = [];
        foreach (self::BUNDLE_MONTHS as $months) {
            $price = $prices[$months] ?? null;
            if ($price !== null && self::cents($price) < $minimum) {
                $errors[$months] = __('This works out at :price a month, below the minimum of :amount.', ['price' => self::money($price), 'amount' => self::money($minimum / 100)]);
            } elseif ($price !== null && $maximum > 0 && self::cents($price) > $maximum) {
                $errors[$months] = __('This works out at :price a month, above the maximum of :amount.', ['price' => self::money($price), 'amount' => self::money($maximum / 100)]);
            }
        }
        if ($offerPercent > 0) {
            foreach (self::offerPrices($prices, $offerPercent) as $months => $price) {
                if ($price !== null && self::cents($price) < $minimum) {
                    $errors[$months] ??= __('With your :percent% offer this price would go below the minimum of :amount.', ['percent' => $offerPercent, 'amount' => self::money($minimum / 100)]);
                }
            }
        }

        return $errors;
    }

    /**
     * Saves the regular prices. While an offer runs they replace the offer row's copy and
     * checkout charges them less the offer's percentage, so the offer keeps running.
     *
     * @param array<int, float|null> $prices regular prices by subscription length
     */
    public function saveRegularPrices(User $user, array $prices): void
    {
        DB::transaction(function () use ($user, $prices) {
            $user = $this->lockUser($user);
            $offer = CreatorOffer::query()->where('user_id', $user->id)->lockForUpdate()->first();
            if (!$offer) {
                $user->update($this->columns($prices));

                return;
            }
            $percent = $this->offerPercent($user, $offer);
            $offer->update($this->columns($prices, 'old_'));
            $user->update($this->columns(self::offerPrices($prices, $percent)));
        });
    }

    /**
     * Starts an offer: the offer row keeps the current prices and checkout charges them less
     * the percentage until the offer ends.
     *
     * @throws ValidationException when an offer already runs or a price would go below the minimum
     */
    public function start(User $user, int $percent, int $days): CreatorOffer
    {
        return DB::transaction(function () use ($user, $percent, $days) {
            $user = $this->lockUser($user);
            if (CreatorOffer::query()->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['offer_discount' => __('An offer is already running.')]);
            }
            $regular = $this->regularPrices($user, null);
            $offerPrices = self::offerPrices($regular, $percent);
            $minimum = self::cents((float) getSetting('payments.minimum_subscription_price'));
            foreach ($offerPrices as $price) {
                if ($price !== null && self::cents($price) < $minimum) {
                    throw ValidationException::withMessages(['offer_discount' => __('This discount would take a price below the minimum of :amount.', ['amount' => self::money($minimum / 100)])]);
                }
            }
            $offer = CreatorOffer::query()->create(['user_id' => $user->id, 'expires_at' => Carbon::now()->addDays($days)] + $this->columns($regular, 'old_'));
            $user->update($this->columns($offerPrices));

            return $offer;
        });
    }

    /** Ends the user's offer now and charges the regular prices again. */
    public function end(User $user): bool
    {
        return DB::transaction(function () use ($user) {
            $offer = CreatorOffer::query()->where('user_id', $user->getKey())->lockForUpdate()->first();
            if (!$offer) {
                return false;
            }
            $this->restore($offer);

            return true;
        });
    }

    /** Restores the regular prices of every offer whose end time has passed. */
    public function expireDue(): int
    {
        $due = fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '<=', Carbon::now());
        $restored = 0;
        foreach (CreatorOffer::query()->where($due)->orderBy('id')->pluck('id') as $offerId) {
            $restored += DB::transaction(function () use ($offerId, $due) {
                $offer = CreatorOffer::query()->whereKey($offerId)->where($due)->lockForUpdate()->first();
                if (!$offer) {
                    return 0;
                }
                $this->restore($offer);

                return 1;
            });
        }

        return $restored;
    }

    private function restore(CreatorOffer $offer): void
    {
        $prices = $this->priceColumns($offer, 'old_');
        // The monthly price column is required; an offer row without one leaves it as it is.
        if ($prices[1] === null) {
            unset($prices[1]);
        }
        User::query()->whereKey($offer->user_id)->update($this->columns($prices));
        $offer->delete();
    }

    /** @return array<int, float|null> */
    private function priceColumns(Model $record, string $prefix = ''): array
    {
        $prices = [];
        foreach (self::PRICE_COLUMNS as $months => $column) {
            $value = $record->getAttribute($prefix.$column);
            $prices[$months] = $value === null ? null : (float) $value;
        }

        return $prices;
    }

    private function lockUser(User $user): User
    {
        return User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * @param array<int, float|null> $prices
     * @return array<string, float|null>
     */
    private function columns(array $prices, string $prefix = ''): array
    {
        $columns = [];
        foreach (self::PRICE_COLUMNS as $months => $column) {
            if (array_key_exists($months, $prices)) {
                $columns[$prefix.$column] = $prices[$months];
            }
        }

        return $columns;
    }

    private static function money(float $amount): string
    {
        return SettingsServiceProvider::getWebsiteFormattedAmount(number_format($amount, 2, '.', ','));
    }
}
