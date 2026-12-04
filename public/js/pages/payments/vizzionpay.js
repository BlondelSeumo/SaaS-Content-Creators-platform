"use strict";
/* global QRCode, trans */
/* exported VizzionPayPayer */

$(function () {
    VizzionPayPayment.init();
});

var VizzionPayPayment = {
    page: null,
    timer: null,
    request: null,
    attempts: 0,
    failures: 0,
    maxAttempts: 60,
    stopped: false,
    isTerminal: false,
    approved: false,
    listening: false,
    countdown: null,

    /**
     * Starts the card on the Pix page, or again each time the wallet deposit dialog loads a payment into it.
     */
    init: function () {
        this.stop();
        this.page = document.getElementById('vizzionpay-payment');
        if (!this.page) return;
        Object.assign(this, {request: null, attempts: 0, failures: 0, stopped: false, isTerminal: false, approved: false});

        const code = document.getElementById('pix-payment-code');
        const qr = document.getElementById('pix-qrcode');
        if (code && qr && code.value && typeof QRCode !== 'undefined') {
            new QRCode(qr, {text: code.value, width: 216, height: 216, quietZone: 8, quietZoneColor: '#ffffff'});
        }
        this.startCountdown();
        const copy = document.getElementById('pix-copy-code');
        if (copy) copy.addEventListener('click', () => this.copyCode());
        document.getElementById('pix-check-status').addEventListener('click', () => {
            this.attempts = 0;
            this.failures = 0;
            this.stopped = false;
            this.checkStatus();
        });
        if (!this.listening) {
            window.addEventListener('pagehide', () => this.stop());
            this.listening = true;
        }
        this.render({status: this.page.dataset.status, provider_status: this.page.dataset.providerStatus,
            review_required: this.page.dataset.reviewRequired === 'true'});
        if (!this.stopped) this.schedule();
    },

    copyCode: function () {
        const field = document.getElementById('pix-payment-code');
        const message = document.getElementById('pix-copy-status');
        const selectCode = () => {
            field.focus();
            field.select();
            message.textContent = trans('Select and copy the Pix code above.');
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(field.value).then(() => {
                message.textContent = trans('Pix code copied.');
            }, selectCode);
        } else {
            selectCode();
        }
    },

    checkStatus: function () {
        clearTimeout(this.timer);
        if (this.request || this.stopped) return;
        if (this.attempts >= this.maxAttempts) {
            this.pause(trans('Automatic checks have paused. You can check again without creating another payment.'));
            return;
        }
        this.attempts++;
        const button = document.getElementById('pix-check-status');
        button.disabled = true;
        this.request = $.ajax({
            url: this.page.dataset.statusUrl,
            type: 'GET',
            dataType: 'json',
            timeout: 15000,
            cache: false,
            success: response => {
                this.failures = 0;
                this.render(response);
            },
            error: response => {
                this.failures++;
                if (response.status === 401 || response.status === 403 || response.status === 404 || this.failures >= 3) {
                    this.pause(trans('We could not check your payment. Refresh this page or contact support before paying again.'));
                }
            },
            complete: () => {
                this.request = null;
                button.disabled = this.stopped && this.isTerminal;
                if (!this.stopped) this.schedule();
            }
        });
    },

    schedule: function () {
        this.timer = setTimeout(() => this.checkStatus(), 5000);
    },

    /**
     * Shows one state: waiting (the code), paid, or a problem with its title and message. A pending payment without a
     * code is a problem the buyer cannot pay, but checks continue in case the provider resolves it.
     */
    render: function (payment) {
        if (!payment || typeof payment.status !== 'string') {
            this.pause(trans('We could not check your payment. Refresh this page or contact support before paying again.'));
            return;
        }
        const missingCode = this.page.dataset.hasCode === 'false';
        let problem = null;
        let terminal = true;
        const approved = !payment.review_required && payment.status === 'approved';
        if (payment.review_required) {
            problem = [trans('This payment needs review'), trans('Please contact support before making another payment.')];
        } else if (approved) {
            problem = null;
        } else if (payment.provider_status === 'EXPIRED') {
            problem = [trans('This Pix code has expired'), trans('If you already paid, contact support with the reference below.')];
        } else if (['declined', 'canceled', 'refunded'].includes(payment.status)) {
            problem = [trans('This payment is no longer available'), trans('If you already paid, contact support with the reference below.')];
        } else {
            terminal = false;
            if (missingCode) {
                const reason = trans("The payment provider couldn't create a Pix code. You haven't been charged. Try again in a few minutes, or pay another way.");
                problem = [trans('Pix is unavailable right now'), reason];
            }
        }
        const waiting = !approved && !problem;
        document.getElementById('pix-payment-status').textContent = trans('Waiting for your payment…');
        document.getElementById('pix-payment-instructions').classList.toggle('d-none', !waiting);
        document.getElementById('pix-state-paid').classList.toggle('d-none', !approved);
        document.getElementById('pix-state-problem').classList.toggle('d-none', !problem);
        document.getElementById('pix-amount-strip').classList.toggle('d-none', !waiting);
        if (problem) {
            document.getElementById('pix-problem-title').textContent = problem[0];
            document.getElementById('pix-problem-message').textContent = problem[1];
        }
        const balance = document.getElementById('pix-paid-balance');
        if (approved && balance && typeof payment.balance === 'string') {
            balance.textContent = payment.balance;
            document.getElementById('pix-balance-row').classList.remove('d-none');
        }
        const next = document.getElementById('pix-payment-continue');
        next.classList.toggle('d-none', !approved);
        // The owner-authorized endpoint supplies the destination; a URL never establishes payment completion.
        if (approved && payment.redirect_url) next.href = payment.redirect_url;
        document.getElementById('pix-status-check-message').classList.add('d-none');
        this.isTerminal = terminal;
        this.approved = approved;
        document.getElementById('pix-check-status').disabled = terminal;
        if (terminal) this.stop();
    },

    /**
     * Counts down to the code's expiry; the bar shows the share of time left since the code was issued.
     */
    startCountdown: function () {
        const expiry = document.getElementById('pix-expires-at');
        const ends = expiry ? Date.parse(expiry.dateTime) : NaN;
        if (!Number.isFinite(ends)) return;
        const issued = Date.parse(expiry.dataset.issuedAt || '');
        const total = Number.isFinite(issued) && ends > issued ? ends - issued : null;
        const bar = document.getElementById('pix-expiry-bar');
        const update = () => {
            const left = Math.max(0, ends - Date.now());
            const minutes = Math.floor(left / 60000);
            const seconds = Math.floor(left % 60000 / 1000);
            expiry.textContent = left > 0 ? minutes + ':' + String(seconds).padStart(2, '0') : trans('Expired');
            if (bar && total) bar.style.width = Math.min(100, left / total * 100) + '%';
            if (left === 0) clearInterval(this.countdown);
        };
        update();
        if (typeof setInterval === 'function') this.countdown = setInterval(update, 1000);
    },

    pause: function (message) {
        this.stop();
        const target = document.getElementById('pix-status-check-message');
        target.textContent = message;
        target.classList.remove('d-none');
    },

    stop: function () {
        this.stopped = true;
        clearTimeout(this.timer);
        if (this.countdown && typeof clearInterval === 'function') clearInterval(this.countdown);
        this.countdown = null;
    }
};

/**
 * Pix payer phone and CPF/CNPJ, kept only in this browser when the buyer ticks "Remember on this device" (off by
 * default). The site never stores them; unticking forgets them on the next Pix payment.
 */
var VizzionPayPayer = {
    key: 'vizzionpay.payer',

    restore: function (prefix) {
        let saved = null;
        try {
            saved = JSON.parse(window.localStorage.getItem(this.key) || 'null');
        } catch (e) {
            return;
        }
        if (!saved || typeof saved !== 'object') return;
        const phone = document.getElementById(prefix + '-payer-phone');
        const payerDocument = document.getElementById(prefix + '-payer-document');
        if (phone && !phone.value && typeof saved.phone === 'string') phone.value = saved.phone;
        if (payerDocument && !payerDocument.value && typeof saved.document === 'string') payerDocument.value = saved.document;
        const remember = document.getElementById(prefix + '-payer-remember');
        if (remember) remember.checked = true;
    },

    remember: function (prefix) {
        const remember = document.getElementById(prefix + '-payer-remember');
        if (!remember) return;
        try {
            if (!remember.checked) {
                window.localStorage.removeItem(this.key);
                return;
            }
            const phone = document.getElementById(prefix + '-payer-phone');
            const payerDocument = document.getElementById(prefix + '-payer-document');
            window.localStorage.setItem(this.key, JSON.stringify({
                phone: phone ? phone.value.trim() : undefined,
                document: payerDocument ? payerDocument.value.trim() : undefined,
            }));
        } catch (e) {
            // Storage can be unavailable (private mode, blocked site data); paying still works.
        }
    }
};
