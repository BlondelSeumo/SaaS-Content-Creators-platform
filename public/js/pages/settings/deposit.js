/**
 * Wallet deposit tab: the amount with its quick amounts, the payment method tiles and the billing
 * details, then the manual transfer dialog for manual methods. The choices are copied into the
 * hidden #wallet-deposit form.
 */
"use strict";
/* global app, trans, onEnter, ManualPaymentUploads, bootstrap, launchToast, getWebsiteFormattedAmount, VizzionPayPayment, VizzionPayPayer */

$(function () {
    if (typeof VizzionPayPayer !== 'undefined') VizzionPayPayer.restore('deposit');

    $('#deposit-amount').on('input', function () {
        DepositSettings.markAmountChip();
        DepositSettings.updateSummary();
    }).on('change', function () {
        DepositSettings.depositAmountValidation();
    });

    $('.deposit-amount-chip').on('click', function () {
        DepositSettings.chooseAmount($(this).attr('data-amount'));
    });

    // "More payment options" opens the rest of the online providers, as in the checkout dialog.
    $('.deposit-more-methods').on('show.bs.collapse hide.bs.collapse', function (event) {
        const toggle = $('[data-bs-target="#' + this.id + '"]');
        toggle.find('.deposit-methods-more-label').toggleClass('d-none', event.type === 'show');
        toggle.find('.deposit-methods-fewer-label').toggleClass('d-none', event.type !== 'show');
    });

    $('.deposit-continue-btn').on('click', function () {
        DepositSettings.initPayment();
    });

    $('.deposit-manual-submit').on('click', function () {
        DepositSettings.submitManualDeposit();
    });

    $('#deposit-manual-dialog').on('show.bs.modal', function () {
        DepositSettings.updateDialogTitle();
    });

    $('input[name="payment-radio-option"]').on('change', function () {
        $('.payment-error').addClass('d-none');
        DepositSettings.triggerManualPaymentDetails();
    });

    DepositSettings.triggerManualPaymentDetails();
    DepositSettings.initBillingSection();
    DepositSettings.initReceivingDetailCopy();
    DepositSettings.focusValidationError($('.deposit-validation-errors')[0]);

    onEnter('.deposit-form-wrapper', function () {
        DepositSettings.initPayment();
    });
    // Enter in a dialog field goes through the dialog's checks; the fields belong to the hidden form,
    // which would otherwise submit without the chosen method. File pickers keep Enter to open.
    $(document).on('keydown', '#deposit-manual-dialog input:not([type="file"]), #deposit-manual-dialog select', function (event) {
        if (event.key !== 'Enter' || event.ctrlKey || event.metaKey || event.altKey) return;
        event.preventDefault();
        DepositSettings.submitManualDeposit();
    });
});


/**
 * Deposit class
 */
var DepositSettings = {

    stripe: null,
    paymentProvider: null,

    initReceivingDetailCopy: function () {
        $(document).off('click.manualReceivingDetails', '[data-manual-receiving-copy]')
            .on('click.manualReceivingDetails', '[data-manual-receiving-copy]', function (event) {
                event.preventDefault();
                DepositSettings.copyReceivingDetail(this);
            });
    },

    copyReceivingDetail: async function (button) {
        const value = button.getAttribute('data-copy-value');
        if (!value) return false;
        let copied = false;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            try {
                await navigator.clipboard.writeText(value);
                copied = true;
            } catch {
                // Clipboard permission can be denied even on HTTPS; try the native fallback.
            }
        }
        if (!copied) copied = this.copyReceivingText(value);
        launchToast(copied ? 'success' : 'danger', copied ? trans('Success') : trans('Error'),
            copied ? trans('Copied!') : trans('Could not copy payment details.'));
        return copied;
    },

    copyReceivingText: function (value) {
        const previousFocus = document.activeElement;
        const textarea = document.createElement('textarea');
        textarea.value = value;
        textarea.readOnly = true;
        textarea.tabIndex = -1;
        textarea.className = 'position-fixed top-0 start-0 opacity-0 pe-none';
        document.body.appendChild(textarea);
        try {
            textarea.select();
            return document.execCommand('copy');
        } catch {
            return false;
        } finally {
            textarea.remove();
            if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus({preventScroll: true});
        }
    },

    /**
     * Continues from the page: online methods go to the provider's checkout, manual
     * methods open the dialog with their instructions and request fields.
     */
    initPayment: function () {
        if (!DepositSettings.depositAmountValidation()) {
            DepositSettings.focusValidationError($('#deposit-amount')[0]);
            return false;
        }

        // Checked in page order: amount, payment method, then the billing details below it.
        const processor = DepositSettings.getSelectedPaymentMethod();
        if (processor === false || (processor === 'manual' && !DepositSettings.selectedManualPanel().length)) {
            $('.payment-error').removeClass('d-none');
            DepositSettings.focusValidationError($('.payment-error')[0]);
            return false;
        }
        $('.payment-error').addClass('d-none');
        if (processor === 'vizzionpay' && (!DepositSettings.validatePayerField('#deposit-payer-phone')
            || !DepositSettings.validatePayerField('#deposit-payer-document'))) return false;
        if (processor === 'vizzionpay' && typeof VizzionPayPayer !== 'undefined') VizzionPayPayer.remember('deposit');
        if (!DepositSettings.validateBillingDetails()) return false;
        if (processor === 'manual') {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('deposit-manual-dialog')).show();
            return true;
        }
        DepositSettings.updateDepositForm();
        if (processor === 'vizzionpay' && document.getElementById('deposit-pix-dialog')) {
            DepositSettings.submitPix();
            return true;
        }
        $('.payment-button').trigger('click');
        return true;
    },

    pixRequest: null,

    /**
     * Creates the Pix charge without leaving the page and shows it in the Pix dialog. Field errors return to the
     * phone/document fields; anything unexpected falls back to the regular page flow.
     */
    submitPix: function () {
        if (DepositSettings.pixRequest) return false;
        const form = $('#wallet-deposit');
        const button = $('.deposit-continue-btn');
        button.prop('disabled', true);
        DepositSettings.pixRequest = $.ajax({
            type: 'POST',
            url: form.attr('action'),
            data: form.serialize(),
            dataType: 'json',
            headers: {Accept: 'application/json'},
            success: function (response) {
                if (!response || typeof response.html !== 'string') {
                    $('.payment-button').trigger('click');
                    return;
                }
                DepositSettings.showPix(response.html);
            },
            error: function (result) {
                const response = result.responseJSON || {};
                if (result.status !== 422) {
                    if (result.status === 200 || !response.message) {
                        $('.payment-button').trigger('click');
                    } else {
                        launchToast('danger', trans('Error'), response.message);
                    }
                    return;
                }
                let focused = false;
                $.each(response.errors || {}, function (field, messages) {
                    const selector = {payer_phone: '#deposit-payer-phone', payer_document: '#deposit-payer-document'}[field];
                    const message = Array.isArray(messages) ? messages[0] : messages;
                    const input = selector ? $(selector) : null;
                    if (!input || !input.length) {
                        launchToast('danger', trans('Error'), message);
                        return;
                    }
                    input.addClass('is-invalid').siblings('.invalid-feedback').text(message);
                    if (!focused) input[0].focus();
                    focused = true;
                });
            },
            complete: function () {
                DepositSettings.pixRequest = null;
                button.prop('disabled', false);
            }
        });
        return true;
    },

    showPix: function (html) {
        const dialog = document.getElementById('deposit-pix-dialog');
        $(dialog).find('.deposit-pix-dialog-body').html(html);
        if (!dialog.dataset.bound) {
            // Closing stops the checks; a payment confirmed while open refreshes the balance.
            dialog.addEventListener('hidden.bs.modal', function () {
                VizzionPayPayment.stop();
                if (VizzionPayPayment.approved) window.location.reload();
            });
            dialog.dataset.bound = '1';
        }
        bootstrap.Modal.getOrCreateInstance(dialog).show();
        VizzionPayPayment.init();
    },

    /**
     * Submits a manual transfer from its dialog once the chosen method's fields and receipts are valid.
     */
    submitManualDeposit: function () {
        if (!DepositSettings.manualPaymentValidation()) {
            const panel = DepositSettings.selectedManualPanel()[0];
            DepositSettings.focusValidationError(panel?.querySelector('.is-invalid:not(:disabled):not([type="hidden"])')
                || document.querySelector('.invalid-files:not(.d-none)'));
            return false;
        }
        DepositSettings.updateDepositForm();
        $('.payment-button').trigger('click');
        return true;
    },

    focusValidationError: function (element) {
        if (!element) return;
        element.focus({preventScroll: true});
        element.scrollIntoView({behavior: 'smooth', block: 'center'});
    },

    /**
     * Returns currently selected payment method
     */
    getSelectedPaymentMethod: function () {
        const selected = $('input[name="payment-radio-option"]:checked');
        const val = selected.val();
        DepositSettings.provider = null;
        DepositSettings.manualMethodId = null;
        if (val) {
            if (val === 'payment-manual') {
                DepositSettings.manualMethodId = selected.attr('data-manual-method-id') || null;
            }
            switch (val) {
            case 'payment-vizzionpay':
                DepositSettings.provider = 'vizzionpay';
                break;
            case 'payment-stripe':
                DepositSettings.provider = 'stripe';
                break;
            case 'payment-paypal':
                DepositSettings.provider = 'paypal';
                break;
            case 'payment-manual':
                DepositSettings.provider = 'manual';
                break;
            case 'payment-nowpayments':
                DepositSettings.provider = 'nowpayments';
                break;
            case 'payment-ccbill':
                DepositSettings.provider = 'ccbill';
                break;
            case 'payment-paystack':
                DepositSettings.provider = 'paystack';
                break;
            case 'payment-yookassa':
                DepositSettings.provider = 'yookassa';
                break;
            case 'payment-mollie':
                DepositSettings.provider = 'mollie';
                break;
            case 'payment-flutterwave':
                DepositSettings.provider = 'flutterwave';
                break;
            case 'payment-coingate':
                DepositSettings.provider = 'coingate';
                break;
            case 'payment-xendit':
                DepositSettings.provider = 'xendit';
                break;
            case 'payment-paddle':
                DepositSettings.provider = 'paddle';
                break;
            case 'payment-cryptocom':
                DepositSettings.provider = 'cryptocom';
                break;
            case 'payment-oxxo':
                DepositSettings.provider = 'oxxo';
                break;
            case 'payment-mercado':
                DepositSettings.provider = 'mercado';
                break;
            case 'payment-verotel':
                DepositSettings.provider = 'verotel';
                break;
            case 'payment-razorpay':
                DepositSettings.provider = 'razorpay';
                break;
            }
            return DepositSettings.provider || false;
        }
        return false;
    },

    /**
     * Enables only the chosen manual method's fields and matches the button and summary to the method.
     */
    triggerManualPaymentDetails: function() {
        const isManual = this.getSelectedPaymentMethod() === 'manual';
        const isPix = this.getSelectedPaymentMethod() === 'vizzionpay';
        $('.deposit-vizzionpay-details').toggleClass('d-none', !isPix);
        $('#deposit-payer-phone').prop('disabled', !isPix);
        $('#deposit-payer-document').prop('disabled', !isPix);
        $('.manual-method-panel').addClass('d-none').find('.manual-request-field').prop('disabled', true);
        if (isManual) {
            DepositSettings.selectedManualPanel().removeClass('d-none').find('.manual-request-field').prop('disabled', false);
        }
        $('.deposit-continue-btn').text(isManual ? trans('Continue') : trans('Add funds'));
        $('.invalid-files').addClass('d-none');
        DepositSettings.updateSummary();
    },

    /**
     * The line next to the button: where the payment continues, and for how much.
     */
    updateSummary: function () {
        const method = DepositSettings.getSelectedPaymentMethod();
        const name = DepositSettings.selectedMethodName();
        const amount = DepositSettings.amountValue();
        let message = '';
        if (method === 'manual') {
            message = trans("Next you'll see how to pay with :method, then submit it for review.", {method: name});
        } else if (method === 'vizzionpay') {
            message = trans('Continue to scan the Pix QR code or copy the payment code.');
        } else if (method) {
            message = amount === null
                ? trans("You'll go to :provider to pay securely.", {provider: name})
                : trans("You'll go to :provider to pay :amount securely.", {provider: name, amount: DepositSettings.money(amount)});
        }
        $('.deposit-provider-summary-text').text(message);
        $('.deposit-provider-summary-lock').toggleClass('d-none', method === 'manual');
        $('.deposit-provider-summary').toggleClass('d-none', message === '');
    },

    updateDialogTitle: function () {
        const name = DepositSettings.selectedMethodName();
        const amount = DepositSettings.amountValue();
        $('#deposit-manual-dialog-title').text(amount === null ? name : trans('Pay :amount with :method', {amount: DepositSettings.money(amount), method: name}));
    },

    selectedMethodName: function () {
        return $('input[name="payment-radio-option"]:checked').attr('data-method-name') || '';
    },

    money: function (amount) {
        return getWebsiteFormattedAmount(Number(amount).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
    },

    /**
     * Updates deposit form with predefined values
     */
    updateDepositForm: function () {
        $('#payment-type').val('deposit');
        $('#provider').val(DepositSettings.provider);
        $('#wallet-deposit-amount').val($('#deposit-amount').val());
        $('#manual-method-id').val(DepositSettings.provider === 'manual' ? DepositSettings.manualMethodId : '');
    },

    initBillingSection: function () {
        const section = $('#deposit-billing-information');
        if (!section.length) return;

        section.on('show.bs.collapse', function () {
            $('.deposit-billing-summary').addClass('d-none');
            $('.deposit-billing-edit').attr('aria-expanded', 'true');
        }).on('hidden.bs.collapse', function () {
            DepositSettings.updateBillingSummary();
            $('.deposit-billing-summary').removeClass('d-none');
            $('.deposit-billing-edit').attr('aria-expanded', 'false');
        });
        $('.deposit-billing-done').on('click', function (event) {
            event.preventDefault();
            if (DepositSettings.validateBillingDetails()) bootstrap.Collapse.getOrCreateInstance(section[0], {toggle: false}).hide();
        });
        $('#deposit-billing-information input, #deposit-billing-information select').on('input change', function () {
            $(this).removeClass('is-invalid');
            $('.deposit-billing-error').addClass('d-none');
        });
    },

    updateBillingSummary: function () {
        const name = [$('#deposit-billing-first_name').val(), $('#deposit-billing-last_name').val()]
            .map(value => String(value || '').trim()).filter(Boolean).join(' ');
        const place = [$('#deposit-billing-city').val(), $('#deposit-billing-country').val()]
            .map(value => String(value || '').trim()).filter(Boolean).join(', ');
        $('.deposit-billing-summary-value').text([name, place].filter(Boolean).join(' · '));
    },

    validateBillingDetails: function () {
        let firstInvalid = null;
        $('#deposit-billing-information input, #deposit-billing-information select').each(function () {
            const invalid = !String($(this).val() || '').trim() || !this.checkValidity();
            $(this).toggleClass('is-invalid', invalid);
            if (invalid && !firstInvalid) firstInvalid = this;
        });
        $('.deposit-billing-error').toggleClass('d-none', !firstInvalid);
        if (!firstInvalid) return true;

        const section = $('#deposit-billing-information');
        if (section.hasClass('show')) {
            DepositSettings.focusValidationError(firstInvalid);
        } else {
            section.one('shown.bs.collapse', function () { DepositSettings.focusValidationError(firstInvalid); });
            bootstrap.Collapse.getOrCreateInstance(section[0], {toggle: false}).show();
        }
        return false;
    },

    /**
     * A quick amount fills the field like typing it would.
     */
    chooseAmount: function (amount) {
        $('#deposit-amount').val(amount);
        DepositSettings.markAmountChip();
        DepositSettings.depositAmountValidation();
        DepositSettings.updateSummary();
    },

    /**
     * Marks the quick amount that equals the field, if any.
     */
    markAmountChip: function () {
        const amount = $('#deposit-amount').val();
        $('.deposit-amount-chip').each(function () {
            const chip = $(this);
            chip.attr('aria-pressed', amount !== '' && Number(amount) === Number(chip.attr('data-amount')) ? 'true' : 'false');
        });
    },

    /**
     * The typed amount when it is inside the deposit limits, otherwise null.
     */
    amountValue: function () {
        const depositAmount = $('#deposit-amount').val();
        const amount = Number(depositAmount);
        return depositAmount && Number.isFinite(amount) && amount >= Number(app.depositMinAmount) && amount <= Number(app.depositMaxAmount)
            ? amount : null;
    },

    /**
     * Validates deposit amount field
     * @returns {boolean}
     */
    depositAmountValidation: function () {
        const valid = DepositSettings.amountValue() !== null;
        $('#deposit-amount').toggleClass('is-invalid', !valid);
        $('.wallet-amount-control').toggleClass('border-danger', !valid);
        $('.deposit-amount-feedback').toggleClass('d-block', !valid);
        if (valid) $('#wallet-deposit-amount').val($('#deposit-amount').val());
        return valid;
    },

    /**
     * Validates manual payment files
     * @returns {boolean}
     */
    manualPaymentValidation: function () {
        let hasErrors = false;
        const panel = DepositSettings.selectedManualPanel();
        if (!panel.length) {
            return false;
        }
        panel.find('.manual-request-field').each(function () {
            if (this.type === 'file') return;
            const invalid = !this.checkValidity() || (this.required && !String($(this).val() || '').trim());
            $(this).toggleClass('is-invalid', invalid);
            hasErrors = hasErrors || invalid;
        });
        if (typeof ManualPaymentUploads !== 'undefined' && !ManualPaymentUploads.validate(panel[0])) hasErrors = true;
        const minimumAttachments = Number(panel.attr('data-minimum-attachments') || 0);
        const customFileCount = typeof ManualPaymentUploads !== 'undefined' ? ManualPaymentUploads.countUploaded(panel[0]) : 0;
        const filesInvalid = customFileCount < minimumAttachments;
        $('.invalid-files').toggleClass('d-none', !filesInvalid)
            .text(trans('Please attach the required payment proof.') + ' (' + minimumAttachments + ')');
        hasErrors = hasErrors || filesInvalid;
        return !hasErrors;
    },

    validatePayerField: function (selector) {
        const field = $(selector);
        if (!field.length) return true;
        const valid = String(field.val() || '').trim() !== '' && field[0].checkValidity();
        field.toggleClass('is-invalid', !valid);
        if (!valid) field[0].focus();
        return valid;
    },

    selectedManualPanel: function () {
        return $('.manual-method-panel').filter(function () {
            return $(this).attr('data-method-id') === String(DepositSettings.manualMethodId);
        });
    }
};
