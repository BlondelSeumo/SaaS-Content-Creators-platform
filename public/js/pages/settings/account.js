/**
 * Account settings component
 */
"use strict";
/* global app, launchToast, trans */

$(function () {
    AccountSettings.initTimezoneSelect();
    $('#user_timezone_detect').on('click', function (event) {
        event.preventDefault();
        AccountSettings.useDeviceTimezone();
    });
});

// eslint-disable-next-line no-unused-vars
var AccountSettings = {

    timezoneSelect: null,

    /**
     * Searchable timezone list; the plain select keeps working if the library is missing
     */
    initTimezoneSelect: function () {
        const select = $('#user_timezone');
        if (!select.length) {
            return;
        }
        if (typeof $.fn.selectize === 'undefined') {
            select.on('change', function () {
                AccountSettings.saveTimezone($(this).val());
            });
            return;
        }
        AccountSettings.timezoneSelect = select.selectize({
            // The empty value is "Site default", a real choice and not a placeholder.
            allowEmptyOption: true,
            // Search by city or region, so "America" and "Bucharest" both find results.
            searchField: ['text', 'optgroup'],
            onChange: function (value) {
                AccountSettings.saveTimezone(value);
            }
        })[0].selectize;
    },

    /**
     * Saves the chosen timezone; an empty value returns the account to the site timezone
     */
    saveTimezone: function (timezone) {
        $.ajax({
            type: 'POST',
            data: {key: 'timezone', value: timezone},
            dataType: 'json',
            url: app.baseUrl + '/my/settings/save',
            success: function (result) {
                if (result.success) {
                    launchToast('success', trans('Success'), result.message);
                } else {
                    launchToast('danger', trans('Error'), result.message);
                }
            },
            error: function () {
                launchToast('danger', trans('Error'), trans('Setting save failed'));
            }
        });
    },

    /**
     * Picks the timezone the browser reports for this device
     */
    useDeviceTimezone: function () {
        const timezone = typeof Intl !== 'undefined' ? Intl.DateTimeFormat().resolvedOptions().timeZone : null;
        const select = $('#user_timezone');
        const known = select.find('option').filter(function () {
            return this.value === timezone;
        }).length > 0;
        if (!timezone || !known) {
            launchToast('danger', trans('Error'), trans('Your device timezone was not recognised. Please choose one from the list.'));
            return;
        }
        if (AccountSettings.timezoneSelect) {
            AccountSettings.timezoneSelect.setValue(timezone);
            return;
        }
        select.val(timezone).trigger('change');
    },

};
