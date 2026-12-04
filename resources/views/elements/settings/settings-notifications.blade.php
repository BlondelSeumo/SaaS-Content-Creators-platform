@if(getSetting('profiles.push_notifications_enabled') || getSetting('profiles.enable_toast_notification_setting'))
    <section class="settings-panel p-3 border rounded-3 bg-body-tertiary mb-3" aria-labelledby="notifications-alerts-heading">
        @include('elements.settings.section-heading', ['id' => 'notifications-alerts-heading', 'title' => __('Alerts'), 'description' => __('How you are notified while browsing or away.'), 'classes' => 'mb-0'])
        <div class="list-group list-group-flush">
            @if(getSetting('profiles.push_notifications_enabled'))
                @include('elements.settings.toggle-row', [
                    'id' => 'notification_push_enabled',
                    'rowId' => 'push-notifications-box',
                    'label' => __('Push notifications'),
                    'description' => __('Get push notifications to find out what’s going on when you’re not online.'),
                    'hint' => __('Push notifications are not supported on this browser/device.'),
                    'hintId' => 'push-notifications-unsupported',
                ])
            @endif
            @if(getSetting('profiles.enable_toast_notification_setting'))
                @include('elements.settings.toggle-row', [
                    'id' => 'notification_toast_enabled',
                    'name' => 'notification_toast_enabled',
                    'inputClasses' => 'notification-checkbox',
                    'label' => __('Toast notifications'),
                    'description' => __('Show in-app toast notifications while you are browsing the site.'),
                    'checked' => ($notificationSettings['notification_toast_enabled'] ?? null) === 'true',
                ])
            @endif
        </div>
    </section>
@endif

<section class="settings-panel p-3 border rounded-3 bg-body-tertiary" aria-labelledby="notifications-email-heading">
    @include('elements.settings.section-heading', ['id' => 'notifications-email-heading', 'title' => __('Email notifications'), 'description' => __('Choose which events can send you an email.'), 'classes' => 'mb-0'])
    <div class="list-group list-group-flush">
        @foreach($notificationEmailOptions as $notificationKey => $notificationOption)
            @include('elements.settings.toggle-row', [
                'id' => $notificationKey,
                'name' => $notificationKey,
                'inputClasses' => 'notification-checkbox',
                'label' => $notificationOption['label'],
                'description' => $notificationOption['description'],
                'checked' => ($notificationSettings[$notificationKey] ?? null) == 'true',
            ])
        @endforeach
    </div>
</section>
