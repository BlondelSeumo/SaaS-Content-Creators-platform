"use strict";
/* global app, bootstrap, FileUpload, mediaSettings, messenger, StoryCreator, trans */

var AiMediaGenerator = {
    element: null,
    config: null,
    settings: null,
    context: null,
    opener: null,
    session: 0,
    selection: 0,
    open: false,
    busy: false,
    uploading: false,
    requestKey: null,
    reference: null,
    referenceUpload: null,
    references: {},
    generations: {},
    current: null,
    previewKey: null,
    timer: null,
    requests: new Set(),
    historyStep: false,

    init: function () {
        const element = document.getElementById('ai-media-dialog');
        if (!element) return;
        AiMediaGenerator.element = $(element);
        try {
            AiMediaGenerator.config = JSON.parse(element.getAttribute('data-ai-media-config'));
        } catch (error) {
            return;
        }
        $(document).on('click', '.ai-media-open', function () { AiMediaGenerator.show(this); });
        AiMediaGenerator.element.on('hidden.bs.modal', AiMediaGenerator.close);
        AiMediaGenerator.element.on('submit', '.ai-media-form', function (event) {
            event.preventDefault();
            AiMediaGenerator.generate();
        });
        AiMediaGenerator.element.on('change input', '.ai-media-form input, .ai-media-form textarea, .ai-media-form select', function () {
            AiMediaGenerator.requestKey = null;
            AiMediaGenerator.updateControls();
        });
        AiMediaGenerator.element.on('click', '.ai-media-refresh', AiMediaGenerator.load);
        AiMediaGenerator.element.on('click', '.ai-media-reference-choose', function () {
            if (AiMediaGenerator.element.find('.ai-media-references').hasClass('d-none')) AiMediaGenerator.loadReferences();
            else AiMediaGenerator.showReferences(false);
        });
        AiMediaGenerator.element.on('click', '.ai-media-reference-close', function () { AiMediaGenerator.showReferences(false); });
        AiMediaGenerator.element.on('click', '.ai-media-reference-remove', function () { AiMediaGenerator.selectReference(null); });
        AiMediaGenerator.element.on('click', '[data-ai-reference-id]', function () {
            AiMediaGenerator.selectReference(AiMediaGenerator.references[$(this).attr('data-ai-reference-id')]);
        });
        AiMediaGenerator.element.on('click', '[data-ai-generation-id]', function () {
            AiMediaGenerator.openResult(AiMediaGenerator.generations[$(this).attr('data-ai-generation-id')]);
        });
        AiMediaGenerator.element.on('click', '[data-ai-media-action]', function () {
            const action = $(this).attr('data-ai-media-action');
            if (action === 'use') AiMediaGenerator.use();
            else if (action === 'back') AiMediaGenerator.back();
            else AiMediaGenerator.action(action);
        });
        AiMediaGenerator.initReferenceUpload();
    },

    captureContext: function (area) {
        const state = typeof messenger !== 'undefined' ? messenger.state : null;
        return {
            area: area,
            uploader: FileUpload.myDropzone,
            generation: FileUpload.restoreGeneration,
            conversation: area === 'message' && state ? JSON.stringify([
                state.activeConversationUserID, !!state.newConversationMode, !!state.messageTemplateMode, state.receiverIDs || []
            ]) : null,
            storyMode: area === 'story' && typeof StoryCreator !== 'undefined' ? StoryCreator.mode : null
        };
    },

    contextMatches: function () {
        if (!AiMediaGenerator.context || !FileUpload.myDropzone) return false;
        const current = AiMediaGenerator.captureContext(AiMediaGenerator.context.area);
        return current.uploader === AiMediaGenerator.context.uploader
            && current.generation === AiMediaGenerator.context.generation
            && current.conversation === AiMediaGenerator.context.conversation
            && current.storyMode === AiMediaGenerator.context.storyMode;
    },

    show: function (opener) {
        const area = opener.getAttribute('data-ai-media-area');
        if (!FileUpload.myDropzone || (area === 'message' && typeof messenger !== 'undefined' && messenger.state.messageTemplateMode)) return;
        AiMediaGenerator.opener = opener;
        AiMediaGenerator.session++;
        AiMediaGenerator.open = true;
        AiMediaGenerator.context = AiMediaGenerator.captureContext(area);
        AiMediaGenerator.requestKey = null;
        AiMediaGenerator.current = null;
        AiMediaGenerator.settings = null;
        AiMediaGenerator.previewKey = null;
        AiMediaGenerator.element.find('.ai-media-message').addClass('d-none');
        AiMediaGenerator.showReferences(false);
        AiMediaGenerator.element.find('.ai-media-current-preview, .ai-media-current-actions').empty();
        AiMediaGenerator.showView('create');
        AiMediaGenerator.setValue('aspect_ratio', ['story', 'reel'].includes(area) ? '9:16' : '1:1');
        AiMediaGenerator.updateControls();
        bootstrap.Modal.getOrCreateInstance(AiMediaGenerator.element[0]).show(opener);
        AiMediaGenerator.load();
    },

    // The dialog shows either the create screen (prompt and gallery) or one result; the header stays the same.
    showView: function (view) {
        const result = view === 'result';
        AiMediaGenerator.element.find('.ai-media-create').toggleClass('d-none', result);
        AiMediaGenerator.element.find('.ai-media-result').toggleClass('d-none', !result);
        AiMediaGenerator.element.find('.modal-body').each(function () { this.scrollTop = 0; });
        if (!result) AiMediaGenerator.element.find('.ai-media-result video').each(function () { this.pause(); });
        // Keep keyboard focus on a visible control when the screen changes.
        const target = result ? '[data-ai-media-action="back"]' : AiMediaGenerator.current ? '[data-ai-generation-id="' + AiMediaGenerator.current.id + '"]' : null;
        if (target) AiMediaGenerator.element.find(target).each(function () { this.focus({preventScroll: true}); });
    },

    // A result is one browser history step on the page's own address, so Back (browser, phone or the dialog's
    // button) returns to the gallery and Forward reopens the result.
    openResult: function (generation) {
        if (!generation) return;
        AiMediaGenerator.selectGeneration(generation);
        AiMediaGenerator.showView('result');
        if (!window.history || !window.history.pushState) return;
        // Keep the page's own history state; Messenger keeps its conversation there.
        const page = window.history.state;
        const state = Object.assign({}, page && typeof page === 'object' ? page : {}, {aiMediaGeneration: generation.id});
        if (AiMediaGenerator.historyStep) window.history.replaceState(state, '');
        else window.history.pushState(state, '');
        AiMediaGenerator.historyStep = true;
    },

    back: function () {
        if (AiMediaGenerator.historyStep) window.history.back();
        else AiMediaGenerator.showView('create');
    },

    // Entering or leaving the result step is the dialog's alone: page scripts never see it, so Messenger does not
    // reload its conversation (and reset the composer) behind the dialog.
    onHistory: function (event) {
        const state = event.originalEvent ? event.originalEvent.state : null;
        const id = state && state.aiMediaGeneration;
        if (!id && !AiMediaGenerator.historyStep) return;
        event.stopImmediatePropagation();
        AiMediaGenerator.historyStep = !!id;
        if (!AiMediaGenerator.open) return;
        const generation = id && AiMediaGenerator.generations[String(id)];
        if (generation) AiMediaGenerator.selectGeneration(generation);
        AiMediaGenerator.showView(generation ? 'result' : 'create');
    },

    close: function () {
        AiMediaGenerator.open = false;
        AiMediaGenerator.session++;
        AiMediaGenerator.stopPolling();
        AiMediaGenerator.requests.forEach(function (request) { if (request.abort) request.abort(); });
        AiMediaGenerator.requests.clear();
        AiMediaGenerator.element.find('video').each(function () { this.pause(); });
        if (AiMediaGenerator.referenceUpload) AiMediaGenerator.referenceUpload.removeAllFiles(true);
        AiMediaGenerator.uploading = false;
        AiMediaGenerator.busy = false;
        // Closing on a result removes its step, so the next Back leaves the page as usual.
        if (AiMediaGenerator.historyStep) window.history.back();
        if (AiMediaGenerator.opener && document.contains(AiMediaGenerator.opener)) AiMediaGenerator.opener.focus({preventScroll: true});
    },

    request: function (method, url, data) {
        if (!AiMediaGenerator.isLocalUrl(url)) return Promise.reject({responseJSON: {message: trans('Unable to load generated media.')}});
        const request = $.ajax({
            method: method, url: url, data: data,
            headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json'}
        });
        AiMediaGenerator.requests.add(request);
        return Promise.resolve(request).finally(function () { AiMediaGenerator.requests.delete(request); });
    },

    isLocalUrl: function (value) {
        if (typeof value !== 'string' || !value) return false;
        try { return new URL(value, window.location.href).origin === window.location.origin; }
        catch (error) { return false; }
    },

    mediaUrl: function (value) {
        if (!value) return null;
        try {
            const url = new URL(value, window.location.href);
            return ['http:', 'https:'].includes(url.protocol) ? url.href : null;
        } catch (error) { return null; }
    },

    isCurrent: function (session) {
        return AiMediaGenerator.open && session === AiMediaGenerator.session;
    },

    load: function () {
        const session = AiMediaGenerator.session;
        AiMediaGenerator.element.find('.ai-media-refresh').prop('disabled', true);
        AiMediaGenerator.element.find('.ai-media-history-empty').removeClass('d-none').text(trans('Loading…'));
        return AiMediaGenerator.request('GET', AiMediaGenerator.config.index_url, {area: AiMediaGenerator.context.area}).then(function (response) {
            if (!AiMediaGenerator.isCurrent(session)) return;
            AiMediaGenerator.settings = response;
            AiMediaGenerator.generations = {};
            (response.generations || []).forEach(AiMediaGenerator.rememberGeneration);
            AiMediaGenerator.renderHistory();
            AiMediaGenerator.updateControls();
            const selected = AiMediaGenerator.current && AiMediaGenerator.generations[String(AiMediaGenerator.current.id)];
            if (selected) AiMediaGenerator.selectGeneration(selected);
            else if (!AiMediaGenerator.current) {
                const active = (response.generations || []).find(function (item) { return AiMediaGenerator.isActive(item); });
                if (active) AiMediaGenerator.selectGeneration(active);
            }
        }).catch(function (error) { if (AiMediaGenerator.isCurrent(session)) AiMediaGenerator.error(error); })
            .finally(function () { if (AiMediaGenerator.isCurrent(session)) AiMediaGenerator.element.find('.ai-media-refresh').prop('disabled', false); });
    },

    canGenerate: function () {
        const settings = AiMediaGenerator.settings;
        const area = AiMediaGenerator.context && AiMediaGenerator.context.area;
        return !!(settings && settings.enabled && settings.eligible && (settings.areas || []).includes(area));
    },

    // Media type, format and duration are radio groups; these read and set the checked option.
    value: function (name) {
        return AiMediaGenerator.element.find('[name="' + name + '"]:checked').val();
    },

    setValue: function (name, value) {
        AiMediaGenerator.element.find('[name="' + name + '"]').val(value === null ? [] : [value]);
    },

    updateControls: function () {
        const settings = AiMediaGenerator.settings || {};
        const types = settings.types || ['image', 'video'];
        const canGenerate = AiMediaGenerator.canGenerate();
        let type = AiMediaGenerator.value('type');
        if (!types.includes(type) && types.length) {
            type = types[0];
            AiMediaGenerator.setValue('type', type);
        }
        const durations = (settings.durations || []).map(Number);
        AiMediaGenerator.element.find('[name="duration"]').each(function () {
            $(this).prop('disabled', !durations.includes(Number(this.value)));
        });
        if (!durations.includes(Number(AiMediaGenerator.value('duration')))) AiMediaGenerator.setValue('duration', durations.length ? String(durations[0]) : null);
        AiMediaGenerator.element.find('.ai-media-duration').toggleClass('d-none', type !== 'video');
        AiMediaGenerator.element.find('.ai-media-type').toggleClass('d-none', types.length < 2);
        AiMediaGenerator.element.find('.ai-media-form').toggleClass('d-none', !canGenerate);
        AiMediaGenerator.element.find('.ai-media-inputs').prop('disabled', !canGenerate || AiMediaGenerator.busy);
        AiMediaGenerator.element.find('[name="type"]').each(function () {
            $(this).prop('disabled', !types.includes(this.value) || !settings.limits || Number(settings.limits[this.value] || 0) < 1);
        });
        const remaining = Number((settings.remaining || {})[type] || 0);
        AiMediaGenerator.element.find('.ai-media-submit').prop('disabled', !canGenerate || AiMediaGenerator.busy || AiMediaGenerator.uploading || remaining < 1);
        AiMediaGenerator.element.find('.ai-media-allowance').text(canGenerate ? AiMediaGenerator.allowanceText(types, settings.remaining || {}) : '');
        if (settings.enabled === false || settings.eligible === false || (settings.areas && !settings.areas.includes(AiMediaGenerator.context.area))) {
            AiMediaGenerator.message(trans('New generation is unavailable. Your saved results remain available.'), 'info');
        }
    },

    allowanceText: function (types, remaining) {
        const parts = types.map(function (type) {
            const count = Number(remaining[type] || 0);
            return AiMediaGenerator.plural(type === 'video' ? ':count video|:count videos' : ':count image|:count images', count);
        });
        return parts.length ? trans(':items left today', {items: parts.join(' · ')}) : '';
    },

    // trans() falls back to the English "singular|plural" key when a locale or cached bundle lacks it;
    // trans_choice() would show that raw key instead.
    plural: function (key, count) {
        const forms = trans(key, {count: count}).split('|');
        return forms[count === 1 ? 0 : forms.length - 1];
    },

    newRequestKey: function () {
        return window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID()
            : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2) + '-' + Math.random().toString(36).slice(2);
    },

    generate: function () {
        if (!AiMediaGenerator.canGenerate() || AiMediaGenerator.busy || AiMediaGenerator.uploading) return;
        if (!AiMediaGenerator.contextMatches()) return AiMediaGenerator.staleContext();
        const prompt = String(AiMediaGenerator.element.find('[name="prompt"]').val() || '').trim();
        if (!prompt) return;
        const type = AiMediaGenerator.value('type');
        const duration = Number(AiMediaGenerator.value('duration'));
        if (!(AiMediaGenerator.settings.types || []).includes(type)) return;
        if (type === 'video' && !(AiMediaGenerator.settings.durations || []).map(Number).includes(duration)) return;
        const data = {
            request_key: AiMediaGenerator.requestKey || (AiMediaGenerator.requestKey = AiMediaGenerator.newRequestKey()),
            type: type, area: AiMediaGenerator.context.area, prompt: prompt,
            aspect_ratio: AiMediaGenerator.value('aspect_ratio')
        };
        if (type === 'video') data.duration = duration;
        if (AiMediaGenerator.reference) data.reference_id = AiMediaGenerator.reference.attachmentID || AiMediaGenerator.reference.id;
        const session = AiMediaGenerator.session;
        AiMediaGenerator.busy = true;
        AiMediaGenerator.updateControls();
        AiMediaGenerator.element.find('.ai-media-message').addClass('d-none');
        return AiMediaGenerator.request('POST', AiMediaGenerator.config.create_url, data).then(function (response) {
            if (!AiMediaGenerator.isCurrent(session)) return;
            AiMediaGenerator.requestKey = null;
            AiMediaGenerator.settings.remaining = response.remaining || AiMediaGenerator.settings.remaining;
            AiMediaGenerator.openResult(response.generation);
            AiMediaGenerator.renderHistory();
        }).catch(function (error) { if (AiMediaGenerator.isCurrent(session)) AiMediaGenerator.error(error); })
            .finally(function () {
                if (!AiMediaGenerator.isCurrent(session)) return;
                AiMediaGenerator.busy = false;
                AiMediaGenerator.updateControls();
            });
    },

    rememberGeneration: function (generation) {
        if (generation && generation.id) AiMediaGenerator.generations[String(generation.id)] = generation;
    },

    isActive: function (generation) {
        return generation && ['queued', 'submitting', 'generating', 'importing', 'processing'].includes(generation.status);
    },

    selectGeneration: function (generation) {
        if (!generation) return;
        AiMediaGenerator.stopPolling();
        AiMediaGenerator.selection++;
        AiMediaGenerator.current = generation;
        AiMediaGenerator.rememberGeneration(generation);
        AiMediaGenerator.renderCurrent();
        AiMediaGenerator.markSelected();
        if (AiMediaGenerator.isActive(generation)) AiMediaGenerator.schedulePoll(4000);
    },

    schedulePoll: function (delay) {
        AiMediaGenerator.stopPolling();
        if (!AiMediaGenerator.open) return;
        const session = AiMediaGenerator.session;
        const id = AiMediaGenerator.current && AiMediaGenerator.current.id;
        const selection = AiMediaGenerator.selection;
        AiMediaGenerator.timer = window.setTimeout(function () {
            if (!AiMediaGenerator.isCurrent(session) || AiMediaGenerator.selection !== selection || !AiMediaGenerator.current || AiMediaGenerator.current.id !== id) return;
            AiMediaGenerator.request('GET', AiMediaGenerator.current.show_url).then(function (response) {
                if (!AiMediaGenerator.isCurrent(session) || AiMediaGenerator.selection !== selection || !AiMediaGenerator.current || AiMediaGenerator.current.id !== id) return;
                AiMediaGenerator.current = response.generation;
                AiMediaGenerator.rememberGeneration(response.generation);
                AiMediaGenerator.settings.remaining = response.remaining || AiMediaGenerator.settings.remaining;
                AiMediaGenerator.renderCurrent();
                AiMediaGenerator.renderHistory();
                AiMediaGenerator.updateControls();
                if (AiMediaGenerator.isActive(response.generation)) AiMediaGenerator.schedulePoll(Math.min(15000, delay + 2000));
            }).catch(function (error) {
                if (!AiMediaGenerator.isCurrent(session) || AiMediaGenerator.selection !== selection) return;
                AiMediaGenerator.error(error);
                // Recovery is explicit after an error; refresh never creates another provider job.
            });
        }, delay);
    },

    stopPolling: function () {
        if (AiMediaGenerator.timer !== null) window.clearTimeout(AiMediaGenerator.timer);
        AiMediaGenerator.timer = null;
    },

    renderHistory: function () {
        const list = AiMediaGenerator.element.find('.ai-media-history').empty();
        const items = Object.values(AiMediaGenerator.generations).sort(function (a, b) { return Number(b.id) - Number(a.id); }).slice(0, 20);
        AiMediaGenerator.element.find('.ai-media-history-empty').text(trans('No generated media yet.')).toggleClass('d-none', items.length > 0);
        items.forEach(function (generation) {
            const label = (generation.prompt || trans(generation.type === 'video' ? 'Video' : 'Image')) + ' · ' + (generation.message || AiMediaGenerator.statusLabel(generation.status));
            const button = $('<button type="button">').addClass('btn p-0 m-0 w-100 border rounded-3 overflow-hidden position-relative')
                .attr({'data-ai-generation-id': generation.id, 'aria-label': label, title: label});
            const frame = $('<span>').addClass('ratio ratio-1x1 d-block bg-body-tertiary').appendTo(button);
            const attachment = generation.status === 'ready' ? generation.attachment : null;
            const thumbnail = attachment && AiMediaGenerator.mediaUrl(attachment.thumbnail || (attachment.type === 'image' ? attachment.path : null));
            if (thumbnail) {
                $('<img>').addClass('w-100 h-100 object-fit-cover').attr({src: thumbnail, alt: '', loading: 'lazy'}).appendTo(frame);
            } else {
                if (AiMediaGenerator.isActive(generation)) frame.addClass('placeholder-glow').append($('<span>').addClass('placeholder bg-primary-subtle'));
                AiMediaGenerator.tileState(generation).appendTo(frame);
            }
            // Videos get a small type label; playback lives in the result view. Top-anchored on purpose:
            // Bootstrap's ".btn .badge" sets top: -1px, which would stretch a bottom-anchored badge.
            if (thumbnail && generation.type === 'video') {
                $('<span>').addClass('badge text-bg-dark fw-normal position-absolute top-0 start-0 m-1').text(trans('Video')).appendTo(button);
            }
            $('<div>').addClass('col').append(button).appendTo(list);
        });
        AiMediaGenerator.markSelected();
    },

    markSelected: function () {
        const id = AiMediaGenerator.current ? String(AiMediaGenerator.current.id) : null;
        AiMediaGenerator.element.find('[data-ai-generation-id]').each(function () {
            const selected = $(this).attr('data-ai-generation-id') === id;
            $(this).toggleClass('border-primary border-2', selected).attr('aria-pressed', String(selected));
        });
    },

    // A spinner while working, otherwise an icon for the media type or the failure, with a short caption.
    tileState: function (generation) {
        const active = AiMediaGenerator.isActive(generation);
        const failed = ['failed', 'uncertain'].includes(generation.status);
        const cancelled = generation.status === 'cancelled';
        const state = $('<span>').addClass('d-flex flex-column align-items-center justify-content-center gap-1 small')
            .addClass(failed ? 'text-danger' : 'text-body-secondary');
        if (active) state.append(AiMediaGenerator.spinner('spinner-border-sm'));
        else {
            const icon = generation.status === 'ready' ? (generation.type === 'video' ? 'videocam-outline' : 'image-outline')
                : cancelled ? 'close-circle-outline' : 'alert-circle-outline';
            state.append(AiMediaGenerator.icon(icon).addClass('fs-4'));
        }
        // "Queued" until the request reaches the provider, so a waiting tile never claims work has started.
        const caption = generation.status === 'queued' ? trans('Queued') : active ? trans('Generating')
            : failed ? trans('Failed') : cancelled ? trans('Cancelled') : '';
        if (caption) $('<span>').text(caption).appendTo(state);
        return state;
    },

    icon: function (name) {
        return $('<ion-icon>').attr({name: name, 'aria-hidden': 'true'});
    },

    // Work in progress always shows a brand-coloured spinner; the status text beside it is what screen readers hear.
    spinner: function (size) {
        return $('<span>').addClass(('spinner-border text-primary ' + (size || '')).trim()).attr('aria-hidden', 'true');
    },

    // The preview takes the requested format; older results without one use a 16:9 frame.
    previewFrame: function (aspectRatio) {
        const shapes = {
            '1:1': ['ratio-1x1', 'col-9 col-sm-7 col-md-6'],
            '16:9': ['ratio-16x9', 'col-12 col-md-10'],
            '9:16': ['', 'col-7 col-sm-5 col-md-4']
        };
        const shape = shapes[aspectRatio] || shapes['16:9'];
        const frame = $('<div>').addClass(('ratio rounded-3 overflow-hidden bg-body-tertiary ' + shape[0]).trim());
        // Bootstrap ships no 9:16 class; its documented --bs-aspect-ratio variable sets the portrait shape.
        if (aspectRatio === '9:16') frame.attr('style', '--bs-aspect-ratio: 177.78%');
        $('<div>').addClass('row justify-content-center').append($('<div>').addClass(shape[1]).append(frame));
        return frame;
    },

    renderCurrent: function () {
        const generation = AiMediaGenerator.current;
        if (!generation) return;
        const active = AiMediaGenerator.isActive(generation);
        const result = AiMediaGenerator.element.find('.ai-media-result');
        const attachment = generation.attachment;
        const path = attachment && AiMediaGenerator.mediaUrl(attachment.path);
        const ready = generation.status === 'ready' && !!path;
        const message = generation.message || AiMediaGenerator.statusLabel(generation.status);
        result.find('.ai-media-current-prompt').text(generation.prompt || '').attr('title', generation.prompt || '');
        const key = [generation.id, generation.aspect_ratio, ready ? 'ready|' + path : generation.status + '|' + message].join('|');
        if (key !== AiMediaGenerator.previewKey) {
            result.find('video').each(function () { this.pause(); });
            AiMediaGenerator.previewKey = key;
            const frame = AiMediaGenerator.previewFrame(generation.aspect_ratio);
            result.find('.ai-media-current-preview').empty().append(frame.parent().parent());
            if (ready) {
                const media = attachment.type === 'video' ? $('<video controls playsinline preload="metadata">') : $('<img>').attr('alt', trans('Generated image'));
                media.addClass('w-100 h-100 object-fit-contain').attr('src', path).appendTo(frame);
            } else {
                // A soft, pulsing tint of the site's brand colour in the result's shape, rather than a grey block.
                if (active) frame.addClass('placeholder-glow').append($('<span>').addClass('placeholder bg-primary-subtle'));
                AiMediaGenerator.stageState(generation, message).appendTo(frame);
            }
        }
        const actions = result.find('.ai-media-current-actions').empty();
        AiMediaGenerator.actionButton('back', trans('Back'), 'btn-outline-secondary').appendTo(actions);
        if (generation.can_cancel) AiMediaGenerator.actionButton('cancel', trans('Cancel generation'), 'btn-outline-secondary').appendTo(actions);
        if (generation.can_retry) AiMediaGenerator.actionButton('retry', trans('Retry processing'), 'btn-outline-primary').appendTo(actions);
        if (ready) AiMediaGenerator.actionButton('use', trans('Use media'), 'btn-primary').appendTo(actions);
    },

    // Status sits inside the preview frame, so the result screen keeps one line of text below it.
    stageState: function (generation, message) {
        const active = AiMediaGenerator.isActive(generation);
        const failed = ['failed', 'uncertain'].includes(generation.status);
        // The indicator stands apart; the status and its hint read as one block.
        const state = $('<span>').addClass('d-flex flex-column align-items-center justify-content-center gap-3 text-center small p-3')
            .addClass(failed ? 'text-danger' : 'text-body-secondary');
        if (active) state.append(AiMediaGenerator.spinner());
        else state.append(AiMediaGenerator.icon(generation.status === 'cancelled' ? 'close-circle-outline' : 'alert-circle-outline').addClass('fs-3'));
        const text = $('<span>').addClass('d-flex flex-column gap-1').appendTo(state);
        $('<span>').addClass('fw-semibold').toggleClass('text-body', active).text(message).appendTo(text);
        if (active) {
            const hint = AiMediaGenerator.config && AiMediaGenerator.config.keeps_going_when_closed
                ? 'Generation keeps going if you close this window.' : 'Keep this window open until your media is ready.';
            $('<span>').text(trans(hint)).appendTo(text);
        }
        return state;
    },

    actionButton: function (action, label, style) {
        return $('<button type="button">').addClass('btn creator-submit-button mb-0 ' + style).attr('data-ai-media-action', action).text(label);
    },

    action: function (action) {
        if (!['cancel', 'retry'].includes(action) || AiMediaGenerator.busy || !AiMediaGenerator.current) return;
        const generation = AiMediaGenerator.current;
        if ((action === 'cancel' && !generation.can_cancel) || (action === 'retry' && !generation.can_retry)) return;
        const session = AiMediaGenerator.session;
        AiMediaGenerator.busy = true;
        AiMediaGenerator.element.find('[data-ai-media-action]').prop('disabled', true);
        return AiMediaGenerator.request('POST', generation[action + '_url']).then(function (response) {
            if (!AiMediaGenerator.isCurrent(session)) return;
            AiMediaGenerator.settings.remaining = response.remaining || AiMediaGenerator.settings.remaining;
            AiMediaGenerator.rememberGeneration(response.generation);
            if (AiMediaGenerator.current && AiMediaGenerator.current.id === generation.id) AiMediaGenerator.selectGeneration(response.generation);
            AiMediaGenerator.renderHistory();
        }).catch(function (error) { if (AiMediaGenerator.isCurrent(session)) AiMediaGenerator.error(error); })
            .finally(function () {
                if (!AiMediaGenerator.isCurrent(session)) return;
                AiMediaGenerator.busy = false;
                AiMediaGenerator.renderCurrent();
                AiMediaGenerator.updateControls();
            });
    },

    use: function () {
        const generation = AiMediaGenerator.current;
        if (!generation || generation.status !== 'ready' || !generation.attachment) return false;
        if (!AiMediaGenerator.contextMatches()) return AiMediaGenerator.staleContext();
        if (AiMediaGenerator.context.area === 'story' && typeof StoryCreator !== 'undefined' && StoryCreator.mode !== 'media') return false;
        if (AiMediaGenerator.context.area === 'message' && typeof messenger !== 'undefined' && messenger.getGifSelection()) {
            AiMediaGenerator.message(trans('Remove the selected GIF before adding media.'), 'warning');
            return false;
        }
        if (!FileUpload.applySavedAttachment(generation.attachment)) return false;
        bootstrap.Modal.getOrCreateInstance(AiMediaGenerator.element[0]).hide();
        return true;
    },

    staleContext: function () {
        AiMediaGenerator.message(trans('The draft or conversation changed. Reopen generated media from the current composer.'), 'warning');
        return false;
    },

    loadReferences: function () {
        const session = AiMediaGenerator.session;
        AiMediaGenerator.showReferences(true);
        AiMediaGenerator.element.find('.ai-media-references-message').text(trans('Loading…'));
        return AiMediaGenerator.request('GET', AiMediaGenerator.config.references_url, {area: AiMediaGenerator.context.area}).then(function (response) {
            if (!AiMediaGenerator.isCurrent(session)) return;
            AiMediaGenerator.references = {};
            // The first column is the static Upload tile the reference uploader is bound to.
            const list = AiMediaGenerator.element.find('.ai-media-references-list');
            list.find('.ai-media-reference-item').remove();
            (response.attachments || []).forEach(function (attachment) {
                const path = AiMediaGenerator.mediaUrl(attachment.thumbnail || attachment.path);
                if (!path) return;
                const id = attachment.attachmentID || attachment.id;
                AiMediaGenerator.references[id] = attachment;
                const column = $('<div>').addClass('col ai-media-reference-item').appendTo(list);
                const button = $('<button type="button">').addClass('btn p-0 m-0 border rounded overflow-hidden w-100').attr('data-ai-reference-id', id).attr('aria-label', trans('Use reference image')).appendTo(column);
                const ratio = $('<span>').addClass('ratio ratio-1x1 d-block').appendTo(button);
                $('<img>').addClass('w-100 h-100 object-fit-cover').attr('src', path).attr('alt', '').appendTo(ratio);
            });
            AiMediaGenerator.element.find('.ai-media-references-message').text(Object.keys(AiMediaGenerator.references).length ? '' : trans('No eligible images. Upload a reference image to get started.'));
        }).catch(function (error) { if (AiMediaGenerator.isCurrent(session)) AiMediaGenerator.error(error); });
    },

    selectReference: function (attachment) {
        if (attachment && (attachment.type !== 'image' || attachment.transcoding_status !== 'completed')) return;
        AiMediaGenerator.reference = attachment || null;
        AiMediaGenerator.requestKey = null;
        AiMediaGenerator.element.find('.ai-media-reference-selected').toggleClass('d-none', !attachment);
        const preview = AiMediaGenerator.element.find('.ai-media-reference-preview');
        if (attachment) preview.attr('src', AiMediaGenerator.mediaUrl(attachment.thumbnail || attachment.path));
        else preview.removeAttr('src');
        AiMediaGenerator.showReferences(false);
    },

    // The photo button opens and closes the picker, and looks pressed while it is open.
    showReferences: function (open) {
        AiMediaGenerator.element.find('.ai-media-references').toggleClass('d-none', !open);
        AiMediaGenerator.element.find('.ai-media-reference-choose').toggleClass('active', open).attr('aria-expanded', String(open));
    },

    initReferenceUpload: function () {
        if (typeof FileUpload === 'undefined' || !FileUpload.createDropzone) return;
        const upload = FileUpload.createDropzone('.ai-media-reference-upload', AiMediaGenerator.config.reference_upload_url.replace(app.baseUrl, ''),
            !!mediaSettings.use_chunked_uploads, {
                clickable: '.ai-media-reference-upload-button', acceptedFiles: '.jpg,.jpeg,.png,.webp',
                maxFilesize: AiMediaGenerator.config.max_reference_size / 1000000,
                maxFiles: 1, parallelUploads: 1, previewsContainer: false, addRemoveLinks: false, createImageThumbnails: false
            });
        AiMediaGenerator.referenceUpload = upload;
        upload.on('addedfile', function (file) {
            file.aiMediaSession = AiMediaGenerator.session;
            AiMediaGenerator.uploading = true;
            AiMediaGenerator.updateControls();
        });
        upload.on('success', function (file, response) {
            if (!AiMediaGenerator.isCurrent(file.aiMediaSession)) return;
            if (response && response.success && response.type === 'image') AiMediaGenerator.selectReference(response);
            else AiMediaGenerator.message(trans('Unable to upload the reference image.'), 'danger');
        });
        upload.on('error', function (file, error) {
            if (AiMediaGenerator.isCurrent(file.aiMediaSession)) AiMediaGenerator.message(typeof error === 'string' ? error : trans('Unable to upload the reference image.'), 'danger');
        });
        upload.on('complete', function (file) {
            upload.removeFile(file);
            if (!AiMediaGenerator.isCurrent(file.aiMediaSession)) return;
            AiMediaGenerator.uploading = false;
            AiMediaGenerator.updateControls();
        });
    },

    statusLabel: function (status) {
        const labels = {
            queued: 'Queued', submitting: 'Starting generation', generating: 'Generating media', importing: 'Saving media',
            processing: 'Processing media', ready: 'Ready', failed: 'Generation failed', cancelled: 'Cancelled', uncertain: 'Generation needs attention'
        };
        return trans(labels[status] || 'Checking generation');
    },

    message: function (text, type) {
        AiMediaGenerator.element.find('.ai-media-message').removeClass('d-none alert-info alert-warning alert-danger alert-success')
            .addClass('alert-' + type).text(text);
    },

    error: function (error) {
        const response = error && error.responseJSON;
        const errors = response && response.errors ? Object.values(response.errors).flat() : [];
        AiMediaGenerator.message(errors[0] || (response && response.message) || trans('Unable to load generated media. Please try again.'), 'danger');
    }
};

// Bound when this file loads, before page scripts bind theirs on DOM ready, so it runs first and can keep the
// dialog's own steps from them.
$(window).on('popstate.aiMedia', AiMediaGenerator.onHistory);
$(AiMediaGenerator.init);
