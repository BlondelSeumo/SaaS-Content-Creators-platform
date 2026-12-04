<div class="settings-payments-page settings-ledger-page d-flex flex-column gap-4">
    <div class="settings-stats row g-0 row-cols-2 row-cols-sm-4 border rounded-3">
        @include('elements.settings.stat-tile', ['statIcon' => 'list-outline', 'statLabel' => __('Total'), 'statValue' => \App\Providers\SettingsServiceProvider::formatCount((int) $paymentSummary['total_entries'])])
        @include('elements.settings.stat-tile', ['statIcon' => 'download-outline', 'statLabel' => __('Received'), 'statValue' => \App\Providers\SettingsServiceProvider::getWebsiteFormattedAmount(number_format((float) $paymentSummary['received_amount'], 2, '.', ','))])
        @include('elements.settings.stat-tile', ['statIcon' => 'send-outline', 'statLabel' => __('Sent'), 'statValue' => \App\Providers\SettingsServiceProvider::getWebsiteFormattedAmount(number_format((float) $paymentSummary['sent_amount'], 2, '.', ','))])
        @include('elements.settings.stat-tile', ['statIcon' => 'wallet-outline', 'statLabel' => __('Withdrawals'), 'statValue' => \App\Providers\SettingsServiceProvider::getWebsiteFormattedAmount(number_format((float) $paymentSummary['withdrawal_amount'], 2, '.', ','))])
    </div>

    <div class="settings-ledger-toolbar d-flex align-items-center justify-content-between flex-wrap gap-2">
        @include('elements.settings.segmented-tabs', ['tabs' => $paymentDirectionTabs, 'tabsLabel' => __('Direction')])
        @include('elements.settings.payments-filters')
    </div>

    @if($payments->count())
        <div class="settings-ledger settings-payments-ledger border rounded-3 overflow-hidden">
            <div class="settings-ledger-head settings-payments-grid d-grid align-items-center gap-3 ps-2 ps-sm-3 pe-2 py-2 small fw-semibold text-body-tertiary bg-body-tertiary">
                <div>{{ __('Payment') }}</div>
                <div class="d-none d-md-block">{{ __('Date') }}</div>
                <div class="d-none d-md-block">{{ __('Status') }}</div>
                <div class="text-end">{{ __('Amount') }}</div>
                <div></div>
            </div>

            @foreach($paymentRows as $paymentPresentation)
                <div class="settings-ledger-row settings-payments-grid d-grid align-items-center gap-3 ps-2 ps-sm-3 pe-2 py-3 border-top">
                    <div class="d-flex align-items-center gap-3">
                        <div class="settings-ledger-icon is-{{ $paymentPresentation['direction'] }} d-inline-flex align-items-center justify-content-center flex-shrink-0 p-2 rounded-3 bg-{{ $paymentPresentation['iconTone'] }}-subtle text-{{ $paymentPresentation['iconTone'] }}-emphasis" aria-hidden="true">
                            @include('elements.icon',['icon'=>$paymentPresentation['icon'],'variant'=>'small','centered'=>false])
                        </div>
                        <div class="d-flex flex-column overflow-hidden small lh-sm">
                            @if($paymentPresentation['typePresentation']['url'])
                                <a href="{{ $paymentPresentation['typePresentation']['url'] }}" class="settings-ledger-link fw-semibold text-body-emphasis text-decoration-none text-truncate">{{ $paymentPresentation['typePresentation']['label'] }}</a>
                            @elseif($paymentPresentation['typePresentation']['tooltip'])
                                <span class="fw-semibold text-body-emphasis text-truncate" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ $paymentPresentation['typePresentation']['tooltip'] }}">{{ $paymentPresentation['typePresentation']['label'] }}</span>
                            @else
                                <span class="fw-semibold text-body-emphasis text-truncate">{{ $paymentPresentation['typePresentation']['label'] }}</span>
                            @endif
                            <div class="settings-ledger-meta small text-body-secondary text-truncate">
                                @if($paymentPresentation['counterpartyName'])
                                    <span>{{ $paymentPresentation['counterpartyPrefix'] }}</span>
                                    @if($paymentPresentation['counterpartyUrl'])
                                        <a href="{{ $paymentPresentation['counterpartyUrl'] }}" class="settings-ledger-link text-body-tertiary text-decoration-none">{{ $paymentPresentation['counterpartyName'] }}</a>
                                    @else
                                        <span>{{ $paymentPresentation['counterpartyName'] }}</span>
                                    @endif
                                @endif
                                @if($paymentPresentation['typePresentation']['meta'])
                                    <span class="settings-ledger-meta-part">{{ $paymentPresentation['typePresentation']['meta'] }}</span>
                                @endif
                                <span class="settings-ledger-meta-part d-md-none">{{ $paymentPresentation['createdDateLabel'] }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="d-none d-md-block small text-body-secondary text-nowrap">{{ $paymentPresentation['createdDateLabel'] }}</div>

                    <div class="d-none d-md-block">
                        @include('elements.settings.status-pill', ['state' => $paymentPresentation['statusClass'], 'label' => $paymentStatusOptions[$paymentPresentation['status']] ?? ucfirst(__($paymentPresentation['status']))])
                    </div>

                    <div class="d-flex flex-column align-items-end gap-1">
                        <div @class(['small fw-bold text-nowrap', 'text-success-emphasis' => $paymentPresentation['amountTone'] === 'positive', 'text-body-secondary' => $paymentPresentation['amountTone'] === 'muted', 'text-body-emphasis' => $paymentPresentation['amountTone'] === 'default'])>{{ $paymentPresentation['signedAmount'] }}</div>
                        @include('elements.settings.status-pill', ['state' => $paymentPresentation['statusClass'], 'label' => $paymentStatusOptions[$paymentPresentation['status']] ?? ucfirst(__($paymentPresentation['status'])), 'classes' => 'd-md-none'])
                    </div>

                    <div class="d-flex justify-content-end">
                        @if($paymentPresentation['canViewInvoice'])
                            <div class="dropdown dropstart">
                                <a class="btn dropdown-toggle ellipsis-dropdown-toggle m-0" data-bs-toggle="dropdown" href="#" role="button" aria-label="{{__('Payment actions')}}" aria-haspopup="true" aria-expanded="false">
                                    @include('elements.icon',['icon'=>'ellipsis-horizontal-outline','centered'=>false])
                                </a>
                                <div class="dropdown-menu">
                                    <a class="dropdown-item d-flex align-items-center" href="{{ $paymentPresentation['invoiceUrl'] }}">
                                        @include('elements.icon',['icon'=>'document-outline','centered'=>false,'classes'=>'me-2']) {{ __('View invoice') }}
                                    </a>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach

            <div class="settings-ledger-footer d-flex align-items-center justify-content-center justify-content-sm-between flex-wrap gap-2 py-2 ps-3 pe-2 border-top">
                <div class="small text-body-secondary">{{ __(':from–:to of :total', ['from' => \App\Providers\SettingsServiceProvider::formatCount((int) $payments->firstItem()), 'to' => \App\Providers\SettingsServiceProvider::formatCount((int) $payments->lastItem()), 'total' => \App\Providers\SettingsServiceProvider::formatCount((int) $payments->total())]) }}</div>
                {{ $payments->withQueryString()->links() }}
            </div>
        </div>
    @else
        @include('elements.empty-state', [
            'icon' => $hasActivePaymentFilters ? 'search-outline' : 'receipt-outline',
            'title' => $hasActivePaymentFilters ? __('No payments match these filters.') : __('No payments yet'),
            'copy' => $hasActivePaymentFilters ? __('Try changing or resetting your filters.') : __('Your purchases, earnings, and withdrawals will show up here.'),
            'primaryAction' => $hasActivePaymentFilters ? ['url' => route('my.settings', ['type' => 'payments']), 'label' => __('Reset'), 'style' => 'outline-secondary'] : null,
        ])
    @endif
</div>
