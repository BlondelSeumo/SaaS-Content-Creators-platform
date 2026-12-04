"use strict";
/* global app, bootstrap, launchToast, trans */

// Generate avatar / Generate cover: an optional description, a preview, then Use. Generating only returns a
// preview; the profile changes when Use saves it.
var AiProfileAsset = {
    element: null,
    type: 'avatar',
    token: null,
    busy: false,
    session: 0,

    init: function () {
        const element = document.getElementById('ai-profile-asset-dialog');
        if (!element) return;
        AiProfileAsset.element = $(element);
        // The triggers are real buttons, so Enter and Space already fire this click.
        $(document).on('click', '[data-ai-profile-asset]', function () { AiProfileAsset.open($(this).attr('data-ai-profile-asset')); });
        AiProfileAsset.element.on('submit', '.ai-profile-asset-form', function (event) {
            event.preventDefault();
            AiProfileAsset.generate();
        });
        AiProfileAsset.element.on('click', '[data-ai-profile-asset-action]', function () {
            const action = $(this).attr('data-ai-profile-asset-action');
            if (action === 'use') AiProfileAsset.use();
            else if (action === 'retry') AiProfileAsset.generate();
            else AiProfileAsset.showView('create');
        });
        AiProfileAsset.element.on('click', '.ai-profile-asset-preferences', AiProfileAsset.editPreferences);
        // A request still running when the dialog closes is ignored; its preview is replaced by the next one.
        AiProfileAsset.element.on('hidden.bs.modal', function () {
            AiProfileAsset.session++;
            AiProfileAsset.setBusy(false);
        });
    },

    open: function (type) {
        if (!['avatar', 'cover'].includes(type)) return;
        AiProfileAsset.type = type;
        AiProfileAsset.token = null;
        AiProfileAsset.session++;
        const title = AiProfileAsset.element.find('.modal-title');
        title.text(title.attr('data-' + type));
        const prompt = AiProfileAsset.element.find('#ai-profile-asset-prompt');
        prompt.val('').attr('placeholder', prompt.attr('data-' + type));
        AiProfileAsset.message(null);
        AiProfileAsset.setBusy(false);
        AiProfileAsset.showView('create');
        bootstrap.Modal.getOrCreateInstance(AiProfileAsset.element[0]).show();
    },

    showView: function (view) {
        const result = view === 'result';
        AiProfileAsset.element.find('.ai-profile-asset-form').toggleClass('d-none', result);
        AiProfileAsset.element.find('.ai-profile-asset-result').toggleClass('d-none', !result);
    },

    request: function (suffix, data) {
        return Promise.resolve($.ajax({
            type: 'POST',
            url: app.baseUrl + '/my/settings/assets/ai/' + AiProfileAsset.type + suffix,
            data: data,
            dataType: 'json',
            headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')}
        }));
    },

    generate: function () {
        if (AiProfileAsset.busy) return;
        const session = AiProfileAsset.session;
        const prompt = String(AiProfileAsset.element.find('#ai-profile-asset-prompt').val() || '').trim();
        AiProfileAsset.message(null);
        AiProfileAsset.setBusy(true);
        return AiProfileAsset.request('', {prompt: prompt}).then(function (response) {
            if (session !== AiProfileAsset.session) return;
            if (!response || !response.success || !AiProfileAsset.isPreview(response.preview)) throw {responseJSON: response};
            AiProfileAsset.token = response.token;
            AiProfileAsset.renderPreview(response.preview);
            AiProfileAsset.showView('result');
        }).catch(function (error) {
            if (session === AiProfileAsset.session) AiProfileAsset.error(error);
        }).finally(function () {
            if (session === AiProfileAsset.session) AiProfileAsset.setBusy(false);
        });
    },

    use: function () {
        if (AiProfileAsset.busy || !AiProfileAsset.token) return;
        const session = AiProfileAsset.session;
        const type = AiProfileAsset.type;
        AiProfileAsset.message(null);
        AiProfileAsset.setBusy(true);
        return AiProfileAsset.request('/use', {token: AiProfileAsset.token}).then(function (response) {
            if (session !== AiProfileAsset.session) return;
            if (!response || !response.success || !response.assetSrc) throw {responseJSON: response};
            AiProfileAsset.applyAsset(type, response.assetSrc);
            bootstrap.Modal.getOrCreateInstance(AiProfileAsset.element[0]).hide();
            launchToast('success', trans('Success'), type === 'cover' ? trans('Cover updated') : trans('Avatar updated'));
        }).catch(function (error) {
            if (session === AiProfileAsset.session) AiProfileAsset.error(error);
        }).finally(function () {
            if (session === AiProfileAsset.session) AiProfileAsset.setBusy(false);
        });
    },

    applyAsset: function (type, src) {
        if (type === 'cover') {
            $('.profile-cover-bg img').attr('src', src);
            return;
        }
        $('.avatar-holder img').attr('src', src);
        $('.user-avatar').attr('src', src);
    },

    isPreview: function (src) {
        return typeof src === 'string' && /^data:image\//.test(src);
    },

    // An avatar shows the current one beside the new one; a cover shows its wide result.
    renderPreview: function (src) {
        const preview = AiProfileAsset.element.find('.ai-profile-asset-preview').empty();
        if (AiProfileAsset.type === 'cover') {
            $('<img>').addClass('w-100 rounded-3 border').attr({src: src, alt: trans('New cover')}).appendTo(preview);
            return;
        }
        const row = $('<div>').addClass('d-flex align-items-center justify-content-center gap-3 py-2').appendTo(preview);
        const current = $('.avatar-holder img').attr('src');
        if (current) {
            row.append(AiProfileAsset.avatar(current, 48, trans('Now'), ''));
            row.append($('<ion-icon>').attr({name: 'arrow-forward-outline', 'aria-hidden': 'true'}).addClass('text-body-secondary'));
        }
        row.append(AiProfileAsset.avatar(src, 112, trans('New'), trans('New avatar')));
    },

    avatar: function (src, size, caption, alt) {
        return $('<figure>').addClass('d-flex flex-column align-items-center gap-1 mb-0')
            .append($('<img>').addClass('rounded-circle object-fit-cover border').attr({src: src, width: size, height: size, alt: alt}))
            .append($('<figcaption>').addClass('small text-body-secondary').text(caption));
    },

    setBusy: function (busy) {
        AiProfileAsset.busy = busy;
        const element = AiProfileAsset.element;
        element.find('#ai-profile-asset-prompt, [data-ai-profile-asset-action], .ai-profile-asset-generate').prop('disabled', busy);
        element.find('.ai-profile-asset-generate .spinner-border').toggleClass('d-none', !busy);
        element.find('.ai-profile-asset-generate-icon').toggleClass('d-none', busy).toggleClass('d-inline-flex', !busy);
        const label = element.find('.ai-profile-asset-generate-label');
        label.text(label.attr(busy ? 'data-busy' : 'data-idle'));
        element.find('.ai-profile-asset-preview').toggleClass('opacity-50', busy);
        element.find('.ai-profile-asset-spinner').toggleClass('d-none', !busy);
    },

    editPreferences: function () {
        bootstrap.Modal.getOrCreateInstance(AiProfileAsset.element[0]).hide();
        const panel = document.getElementById('profile-ai-options');
        if (!panel) return;
        bootstrap.Collapse.getOrCreateInstance(panel, {toggle: false}).show();
        panel.scrollIntoView({behavior: 'smooth', block: 'center'});
    },

    message: function (text) {
        AiProfileAsset.element.find('.ai-profile-asset-message').toggleClass('d-none', !text).text(text || '');
    },

    error: function (error) {
        const response = error && error.responseJSON;
        const errors = response && response.errors ? Object.values(response.errors).flat() : [];
        AiProfileAsset.message(errors[0] || (response && response.message) || trans('Image generation failed. Please try again.'));
    }
};

$(AiProfileAsset.init);
