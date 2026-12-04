<div class="settings-data-page settings-referrals-page settings-ledger-page d-flex flex-column gap-4">
    <div class="settings-referral-link py-3 px-3 rounded-3">
        <label class="settings-referral-link-title d-block m-0 fw-semibold" for="copy-input">{{ __('Your referral link') }}</label>
        <p class="settings-referral-link-copy lh-base">{{ $referralDescription }}</p>
        <div class="input-group">
            <input type="text" class="form-control"
                   value="{{ $referralLink }}"
                   placeholder="{{ $referralLink }}"
                   id="copy-input"
                   readonly
            >
            <button class="btn btn-primary mb-0 text-truncate" type="button" id="copy-button"
                    data-bs-toggle="tooltip" data-bs-placement="bottom"
                    title="{{ __('Copy to Clipboard') }}">
                {{ __('Copy') }}
            </button>
        </div>
    </div>

    <div class="settings-stats row g-0 row-cols-2 border rounded-3">
        @include('elements.settings.stat-tile', ['statIcon' => 'people-outline', 'statLabel' => __('Referrals'), 'statValue' => \App\Providers\SettingsServiceProvider::formatCount((int) $referralSummary['total_entries'])])
        @include('elements.settings.stat-tile', ['statIcon' => 'gift-outline', 'statLabel' => __('Total earned'), 'statValue' => \App\Providers\SettingsServiceProvider::getWebsiteFormattedAmount(number_format((float) $referralSummary['earned_amount'], 2, '.', ','))])
    </div>

    @if(count($referrals))
        <div class="settings-ledger settings-referrals-ledger border rounded-3 overflow-hidden">
            <div class="settings-ledger-head settings-referrals-grid d-grid align-items-center gap-3 ps-2 ps-sm-3 pe-3 py-2 small fw-semibold text-body-tertiary bg-body-tertiary">
                <div>{{ __('Referral') }}</div>
                <div class="d-none d-md-block">{{ __('Joined') }}</div>
                <div class="text-end">{{ __('Earned') }}</div>
            </div>

            @foreach($referralRows as $referralRow)
                <div class="settings-ledger-row settings-referrals-grid d-grid align-items-center gap-3 ps-2 ps-sm-3 pe-3 py-3 border-top">
                    <div class="d-flex align-items-center gap-3">
                        <img src="{{ $referralRow['avatar'] }}" data-fallback-src="{{ asset('img/default-avatar.jpg') }}" class="rounded-circle user-avatar object-fit-cover flex-shrink-0" width="36" height="36" alt="">
                        <div class="d-flex flex-column overflow-hidden small lh-sm">
                            @if($referralRow['profileUrl'])
                                <a href="{{ $referralRow['profileUrl'] }}" class="settings-ledger-link fw-semibold text-body-emphasis text-decoration-none text-truncate" title="{{ $referralRow['name'] }}">{{ $referralRow['name'] }}</a>
                            @else
                                <span class="fw-semibold text-body-emphasis text-truncate">{{ $referralRow['name'] }}</span>
                            @endif
                            <div class="settings-ledger-meta small text-body-secondary text-truncate">
                                @if($referralRow['handle'])
                                    <span class="settings-ledger-meta-part">{{ $referralRow['handle'] }}</span>
                                @endif
                                <span class="settings-ledger-meta-part d-md-none">{{ __('Joined') }} {{ $referralRow['joinedDate'] }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="d-none d-md-block small text-body-secondary text-nowrap">{{ $referralRow['joinedDate'] }}</div>

                    <div class="d-flex flex-column align-items-end gap-1">
                        <div @class(['small fw-bold text-nowrap', 'text-success-emphasis' => $referralRow['earnedTone'] === 'positive', 'text-body-secondary' => $referralRow['earnedTone'] !== 'positive'])>{{ $referralRow['earnedLabel'] }}</div>
                    </div>
                </div>
            @endforeach

            <div class="settings-ledger-footer d-flex align-items-center justify-content-center justify-content-sm-between flex-wrap gap-2 py-2 ps-3 pe-2 border-top">
                <div class="small text-body-secondary">{{ __(':from–:to of :total', ['from' => \App\Providers\SettingsServiceProvider::formatCount((int) $referrals->firstItem()), 'to' => \App\Providers\SettingsServiceProvider::formatCount((int) $referrals->lastItem()), 'total' => \App\Providers\SettingsServiceProvider::formatCount((int) $referrals->total())]) }}</div>
                {{ $referrals->onEachSide(1)->withQueryString()->links() }}
            </div>
        </div>
    @else
        @include('elements.empty-state', [
            'icon' => 'share-social-outline',
            'title' => __('No referrals yet'),
            'copy' => __('People who join using your referral link will appear here.'),
        ])
    @endif
</div>
