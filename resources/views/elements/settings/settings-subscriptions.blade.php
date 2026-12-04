<div class="settings-data-page settings-subscriptions-page settings-ledger-page d-flex flex-column gap-4">
    @if($subscribersCount)
        @include('elements.settings.segmented-tabs', ['tabs' => $subscriptionTabs, 'tabsLabel' => __('Subscription lists'), 'tabsFill' => true])
    @endif

    <div class="settings-stats row g-0 row-cols-2 row-cols-sm-4 border rounded-3">
        @include('elements.settings.stat-tile', ['statIcon' => 'people-outline', 'statLabel' => __('Total'), 'statValue' => \App\Providers\SettingsServiceProvider::formatCount((int) $subscriptionSummary['total_entries'])])
        @include('elements.settings.stat-tile', ['statIcon' => 'checkmark-circle-outline', 'statLabel' => __('Active'), 'statValue' => \App\Providers\SettingsServiceProvider::formatCount((int) $subscriptionSummary['active_entries'])])
        @include('elements.settings.stat-tile', ['statIcon' => 'time-outline', 'statLabel' => __('Ending soon'), 'statValue' => \App\Providers\SettingsServiceProvider::formatCount((int) $subscriptionSummary['ending_soon_entries'])])
        @include('elements.settings.stat-tile', ['statIcon' => 'cash-outline', 'statLabel' => $activeSubsTab == 'subscriptions' ? __('Active spend') : __('Active revenue'), 'statValue' => \App\Providers\SettingsServiceProvider::getWebsiteFormattedAmount(number_format((float) $subscriptionSummary['active_amount'], 2, '.', ','))])
    </div>

    @if($subscriptions->count())
        <div class="settings-ledger settings-subscriptions-ledger border rounded-3 overflow-hidden">
            <div class="settings-ledger-head settings-subscriptions-grid d-grid align-items-center gap-3 ps-2 ps-sm-3 pe-2 py-2 small fw-semibold text-body-tertiary bg-body-tertiary">
                <div>{{ $activeSubsTab == 'subscriptions' ? __('Creator') : __('Subscriber') }}</div>
                <div class="d-none d-md-block">{{ __('Status') }}</div>
                <div class="d-none d-md-block">{{ __('Next payment') }}</div>
                <div class="text-end">{{ __('Price') }}</div>
                <div></div>
            </div>

            @foreach($subscriptionPresentations as $subscriptionPresentation)
                <div class="settings-ledger-row settings-subscriptions-grid d-grid align-items-center gap-3 ps-2 ps-sm-3 pe-2 py-3 border-top">
                    <div class="d-flex align-items-center gap-3">
                        <img src="{{ $subscriptionPresentation['profileAvatar'] ?: asset('img/default-avatar.jpg') }}" data-fallback-src="{{ asset('img/default-avatar.jpg') }}" class="rounded-circle user-avatar object-fit-cover flex-shrink-0" width="36" height="36" alt="">
                        <div class="d-flex flex-column overflow-hidden small lh-sm">
                            @if($subscriptionPresentation['profileUrl'])
                                <a href="{{ $subscriptionPresentation['profileUrl'] }}" class="settings-ledger-link fw-semibold text-body-emphasis text-decoration-none text-truncate" title="{{ $subscriptionPresentation['profileName'] }}">{{ $subscriptionPresentation['profileName'] }}</a>
                            @else
                                <span class="fw-semibold text-body-emphasis text-truncate">{{ $subscriptionPresentation['profileName'] }}</span>
                            @endif
                            <div class="settings-ledger-meta small text-body-secondary text-truncate">
                                @if($subscriptionPresentation['profileHandle'])
                                    <span>{{ $subscriptionPresentation['profileHandle'] }}</span>
                                @endif
                                @if($subscriptionPresentation['providerLabel'])
                                    <span class="settings-ledger-meta-part">{{ $subscriptionPresentation['providerLabel'] }}</span>
                                @endif
                                @if($subscriptionPresentation['nextPaymentLabel'])
                                    <span class="settings-ledger-meta-part d-md-none">{{ $subscriptionPresentation['nextPaymentLabel'] }} {{ $subscriptionPresentation['nextPaymentDate'] }}</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="d-none d-md-block">
                        @include('elements.settings.status-pill', ['state' => $subscriptionPresentation['statusClass'], 'label' => $subscriptionPresentation['statusLabel']])
                    </div>

                    <div class="d-none d-md-block small">
                        @if($subscriptionPresentation['nextPaymentDate'])
                            <div class="text-nowrap">{{ $subscriptionPresentation['nextPaymentDate'] }}</div>
                        @endif
                        <div class="small text-body-secondary text-nowrap">{{ $subscriptionPresentation['nextPaymentLabel'] ?? '—' }}</div>
                    </div>

                    <div class="d-flex flex-column align-items-end gap-1">
                        <div class="small fw-bold text-body-emphasis text-nowrap">
                            {{ $subscriptionPresentation['priceLabel'] }}<span class="small text-body-secondary ms-1 fw-normal">{{ $subscriptionPresentation['periodLabel'] }}</span>
                        </div>
                        @include('elements.settings.status-pill', ['state' => $subscriptionPresentation['statusClass'], 'label' => $subscriptionPresentation['statusLabel'], 'classes' => 'd-md-none'])
                    </div>

                    <div class="d-flex justify-content-end">
                        @if($subscriptionPresentation['canCancel'])
                            <div class="dropdown dropstart">
                                <a class="btn dropdown-toggle ellipsis-dropdown-toggle m-0" data-bs-toggle="dropdown" href="#" role="button" aria-label="{{__('Subscription actions')}}" aria-haspopup="true" aria-expanded="false">
                                    @include('elements.icon',['icon'=>'ellipsis-horizontal-outline','centered'=>false])
                                </a>
                                <div class="dropdown-menu">
                                    @if($subscriptionPresentation['provider'] !== 'ccbill' || \App\Providers\SettingsServiceProvider::providedCCBillSubscriptionCancellingCredentials())
                                        <a class="dropdown-item d-flex align-items-center" href="javascript:void(0)" onclick="SubscriptionsSettings.confirmSubCancelation({{$subscriptionPresentation['id']}},{{$activeSubsTab == 'subscriptions' ? '"subscriptions"' : '"subscribers"'}})">
                                            @include('elements.icon',['icon'=>'trash-outline','centered'=>false,'classes'=>'me-2']) {{__('Cancel subscription')}}
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach

            <div class="settings-ledger-footer d-flex align-items-center justify-content-center justify-content-sm-between flex-wrap gap-2 py-2 ps-3 pe-2 border-top">
                <div class="small text-body-secondary">{{ __(':from–:to of :total', ['from' => \App\Providers\SettingsServiceProvider::formatCount((int) $subscriptions->firstItem()), 'to' => \App\Providers\SettingsServiceProvider::formatCount((int) $subscriptions->lastItem()), 'total' => \App\Providers\SettingsServiceProvider::formatCount((int) $subscriptions->total())]) }}</div>
                {{ $subscriptions->withQueryString()->links() }}
            </div>
        </div>
    @else
        @include('elements.empty-state', [
            'icon' => $activeSubsTab == 'subscriptions' ? 'people-outline' : 'person-add-outline',
            'title' => $activeSubsTab == 'subscriptions' ? __('No subscriptions yet') : __('No subscribers yet'),
            'copy' => $activeSubsTab == 'subscriptions' ? __('Creators you support will show up here.') : __('Members who subscribe to you will show up here.'),
            'primaryAction' => $activeSubsTab == 'subscriptions' ? [
                'url' => route('search.get', ['filter' => 'people']),
                'label' => __('Explore creators'),
                'icon' => 'people-outline',
                'style' => 'primary',
            ] : null,
        ])
    @endif
</div>

@include('elements.settings.transaction-cancel-dialog')
