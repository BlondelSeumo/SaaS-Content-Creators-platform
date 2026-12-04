/**
 * Rates settings: the Paid profile switch, bundle totals and the offer preview.
 * Bundle prices are the monthly price less a percentage, rounded like CreatorOfferService.
 */
"use strict";
/* global GeneralSettings, getWebsiteFormattedAmount, trans */

$(function () {
    $('#paid-profile').on('change',function () {
        const key = $(this).attr('id');
        const val = $(this).prop("checked");
        GeneralSettings.updateFlagSetting(key,val);

        $('.paid-profile-rates').toggleClass('d-none', !val);
        $('[data-free-profile-info]').toggleClass('d-none', val);
    });

    $('[data-rates-monthly]').on('input', RatesSettings.updateBundles);
    $('[data-bundle-months]').on('change', RatesSettings.updateBundles);
    $('[data-offer-form]').on('change', 'input[type="radio"]', RatesSettings.updateOffer);
    RatesSettings.updateBundles();
    RatesSettings.updateOffer();
});

var RatesSettings = {

    /**
     * A form or data value in cents, or null when it is not a positive amount.
     */
    cents: function (value) {
        const amount = parseFloat(String(value).replace(',', '.'));
        return amount > 0 ? Math.round(amount * 100) : null;
    },

    /**
     * Cents less a whole percentage, rounded half up to the cent.
     */
    discounted: function (cents, percent) {
        return Math.round(cents * (100 - percent) / 100);
    },

    money: function (cents) {
        return getWebsiteFormattedAmount((cents / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
    },

    /**
     * Shows each bundle's total and per-month price for the chosen discount.
     */
    updateBundles: function () {
        const monthly = RatesSettings.cents($('[data-rates-monthly]').val());
        $('[data-bundle-months]').each(function () {
            const select = $(this);
            const months = Number(select.data('bundle-months'));
            const choice = String(select.val());
            let perMonth = null;
            if (choice === 'keep') {
                perMonth = RatesSettings.cents(select.data('keep-price'));
            } else if (choice !== '' && monthly !== null) {
                perMonth = RatesSettings.discounted(monthly, Number(choice));
            }
            let summary = choice === '' ? trans('Not offered') : '';
            if (perMonth !== null) {
                summary = trans(':total total · :monthly a month', {
                    total: RatesSettings.money(perMonth * months),
                    monthly: RatesSettings.money(perMonth),
                });
            }
            $('[data-bundle-summary="' + months + '"]').text(summary);
        });
    },

    /**
     * Shows the offer price of each saved price and the end date for the chosen length.
     */
    updateOffer: function () {
        const form = $('[data-offer-form]');
        if (!form.length) {
            return;
        }
        const percent = Number(form.find('input[name="offer_discount"]:checked').val()) || 0;
        form.find('[data-offer-row]').each(function () {
            const row = $(this);
            const price = RatesSettings.cents(row.data('price'));
            if (price !== null) {
                row.find('[data-offer-amount]').text(RatesSettings.money(RatesSettings.discounted(price, percent) * Number(row.data('months'))));
            }
        });
        const ends = form.find('input[name="offer_days"]:checked').data('ends-label');
        if (ends) {
            form.find('[data-offer-ends]').text(ends);
        }
    },
};
