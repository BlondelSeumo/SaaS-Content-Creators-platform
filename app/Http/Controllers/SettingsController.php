<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddUserTaxesRequest;
use App\Services\TwoFactorAuthenticationService;
use App\Http\Requests\ProfileUploadRequest;
use App\Http\Requests\SaveUserPayoutAccountRequest;
use App\Http\Requests\UpdateUserFlagSettingsRequest;
use App\Http\Requests\UpdateUserProfileSettingsRequest;
use App\Http\Requests\UpdateUserRatesSettingsRequest;
use App\Http\Requests\UpdateUserSettingsRequest;
use App\Http\Requests\VerifyProfileAssetsRequest;
use App\Model\Attachment;
use App\Model\Country;
use App\Model\CreatorEnrollment;
use App\Model\ManualPaymentMethod;
use App\Model\ReferralCodeUsage;
use App\Model\Reward;
use App\Model\ReleaseForm;
use App\Model\Subscription;
use App\Model\Transaction;
use App\Model\User;
use App\Model\UserDevice;
use App\Model\UserGender;
use App\Model\UserDeletionRequest;
use App\Model\UserPayoutAccount;
use App\Model\UserSpotifyAccount;
use App\Model\UserTax;
use App\Model\UserVerify;
use Illuminate\Support\HtmlString;
use App\Providers\AiServiceProvider;
use App\Providers\AttachmentServiceProvider;
use App\Providers\AuthServiceProvider;
use App\Providers\EmailsServiceProvider;
use App\Providers\GenericHelperServiceProvider;
use App\Providers\PaymentsServiceProvider;
use App\Providers\ProfileMonetizationServiceProvider;
use App\Services\ManualPayments\ManualPaymentFields;
use App\Services\CreatorAccessService;
use App\Services\CreatorEnrollmentNotifications;
use App\Services\CreatorOfferService;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiSupportService;
use App\Services\Ai\Data\AiImageRequest;
use App\Services\Payments\CheckoutBilling;
use App\Services\Settings\PaymentHistory;
use App\Services\Settings\PaymentTransactionPresenter;
use App\Services\Settings\RatesSettingsPresenter;
use App\Services\Settings\ReferralPresenter;
use App\Services\Settings\ReleaseFormPresenter;
use App\Services\Settings\SubscriptionPresenter;
use App\Services\Settings\WalletPaymentMethodDefaults;
use App\Services\Settings\WalletSettingsPresenter;
use App\Services\Media\ProfileAssetService;
use App\Services\SpotifyService;
use App\Services\UserDeletionRequestService;
use App\Services\UserEmailChangeService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JavaScript;
use Jenssegers\Agent\Agent;
use Mews\Purifier\Facades\Purifier;
use Ramsey\Uuid\Uuid;

class SettingsController extends Controller
{
    //TODO: Refactor this; split into multiple smaller controllers

    /**
     * Available settings types.
     * Note*: The values are translated over on view side.
     * @var array
     */
    public $availableSettings = [
        'profile' => ['heading' => 'Update your bio, cover and avatar', 'icon' => 'person'],
        'account' => ['heading' => 'Manage your account settings', 'icon' => 'settings'],
        'wallet' => ['heading' => 'Your payments & wallet', 'icon' => 'wallet'],
        'rates' => ['heading' => 'Prices & Bundles', 'icon' => 'layers'],
        'payments' => ['heading' => 'Your payments & wallet', 'icon' => 'card'],
        'subscriptions' => ['heading' => 'Your active subscriptions', 'icon' => 'people'],
        'referrals' => ['heading' => 'Invite other people to earn more', 'icon' => 'person-add'],
        'notifications' => ['heading' => 'Your email notifications settings', 'icon' => 'notifications'],
        'privacy' => ['heading' => 'Your privacy and safety matters', 'icon' => 'shield'],
        'creator' => ['heading' => 'Apply for creator access and check your application', 'icon' => 'create'],
        'verify' => ['heading' => 'Verify your identity', 'icon' => 'checkmark'],
        'release-forms' => ['heading' => 'Manage release forms for people featured in your content', 'icon' => 'document-text'],
        'tax-information' => ['heading' => 'Complete your tax details to receive payouts', 'icon' => 'cash'],
    ];

    public function __construct()
    {
        if (!GenericHelperServiceProvider::areIdentityChecksEnabled()) {
            unset($this->availableSettings['verify']);
        }

        if(!getSetting('compliance.enable_release_forms', false)) {
            unset($this->availableSettings['release-forms']);
        }

        if(!getSetting('compliance.tax_info_dac7_enabled')) {
            unset($this->availableSettings['tax-information']);
        }

    }

    /**
     * Check if active route is a valid one, based on setting types.
     *
     * @param $route
     * @return bool
     */
    public function checkIfValidRoute($route)
    {
        if ($route) {
            if (!isset($this->availableSettings[$route])) {
                abort(404);
            }
        }

        return true;
    }

    /**
     * Renders the main settings page.
     *
     * @param Request $request
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function index(Request $request)
    {
        $this->checkReferralAccess();
        $user = Auth::user();

        $this->filterAvailableSettingsForUser($user);

        if($request->route('type') === 'rates' && !isset($this->availableSettings['rates'])) {
            return redirect()->route('my.settings', ['type' => 'profile']);
        }

        if($request->route('type') === 'subscriptions' && !isset($this->availableSettings['subscriptions'])) {
            return redirect()->route('my.settings', ['type' => 'profile']);
        }

        if($request->route('type') === 'creator' && !isset($this->availableSettings['creator'])) {
            return redirect()->route('my.settings', ['type' => 'profile']);
        }

        $this->checkIfValidRoute($request->route('type'));
        $userID = $user->id;
        $data = [];
        switch ($request->route('type')) {
            case 'wallet':
                JavaScript::put([
                    'stripeConfig' => [
                        'stripePublicID' => getSetting('payments.stripe_public_key'),
                    ],
                ]);
                $activeWalletTab = $request->get('active');
                $data['activeTab'] = $activeWalletTab != null ? $activeWalletTab : 'deposit';
                $data['walletCanWithdraw'] = \App\Providers\SettingsServiceProvider::allowWithdrawals($user);
                $data['walletTabs'] = collect([
                    'deposit' => ['label' => __('Deposit'), 'icon' => 'wallet-outline'],
                    'withdraw' => ['label' => __('Withdraw'), 'icon' => 'card-outline'],
                ])->map(fn (array $tab, string $key) => $tab + [
                    'url' => route('my.settings', ['type' => 'wallet', 'active' => $key]),
                    'active' => $data['activeTab'] === $key,
                ])->values()->all();
                $walletMethodDefaults = app(WalletPaymentMethodDefaults::class);
                $data['lastWithdrawalMethod'] = $walletMethodDefaults->lastWithdrawalMethod((int) $userID);
                $data['lastDepositMethod'] = $walletMethodDefaults->lastDepositMethod((int) $userID);
                $data['manualWithdrawalMethods'] = ManualPaymentMethod::enabledFor(ManualPaymentMethod::WITHDRAWAL);
                $data['countries'] = Country::query()->where('name', '!=', 'All')->get();
                $data['payoutAccounts'] = UserPayoutAccount::query()
                    ->where('user_id', $userID)
                    ->with('manualMethod')
                    ->orderByDesc('is_default')
                    ->latest('id')
                    ->get();
                $data['editingPayoutAccount'] = null;

                if ($request->get('editPayoutAccount')) {
                    $data['editingPayoutAccount'] = $data['payoutAccounts']
                        ->firstWhere('id', (int) $request->get('editPayoutAccount'));
                }
                $walletPresenter = app(WalletSettingsPresenter::class);
                $data += $walletPresenter->deposit($data['lastDepositMethod'], $request->session()->get('errors'));
                if (CheckoutBilling::collectsDetails()) {
                    $data += $walletPresenter->billing($user, $data['countries'], $request->session()->get('errors'));
                }
                $data += $walletPresenter->withdrawal($data['payoutAccounts'], $data['lastWithdrawalMethod']);
                $data += $walletPresenter->stripeConnect($user);
                $data += $walletPresenter->payoutAccountDialog($data['editingPayoutAccount'], $data['manualWithdrawalMethods'], $request->session()->get('errors'));
                break;
            case 'subscriptions':

                // Default tab - active subs
                $activeSubsTab = 'subscriptions';
                if($request->get('active')){
                    $activeSubsTab = $request->get('active');
                }

                // Get either active (own) subs or subs paid for
                if($activeSubsTab == 'subscriptions'){
                    $subscriptionsQuery = Subscription::with(['creator', 'subscriber'])->where('sender_user_id', $userID);
                }
                else{
                    $subscriptionsQuery = Subscription::with(['creator', 'subscriber'])->where('recipient_user_id', $userID);
                }
                $subscriptionSummary = $this->getSubscriptionSummary(clone $subscriptionsQuery);
                $subscriptions = $subscriptionsQuery->orderBy('id', 'desc')->paginate(10)->withQueryString();
                $subscribersCount = Subscription::with(['creator'])->where('recipient_user_id', $userID)->orderBy('id', 'desc')->count();
                $subscriptionPresenter = app(SubscriptionPresenter::class);

                $data['subscriptions'] = $subscriptions;
                $data['subscriptionPresentations'] = $subscriptions->getCollection()
                    ->mapWithKeys(function (Subscription $subscription) use ($subscriptionPresenter, $activeSubsTab, $userID) {
                        return [$subscription->id => $subscriptionPresenter->present($subscription, $activeSubsTab, $userID)];
                    })
                    ->all();
                $data['subscriptionSummary'] = $subscriptionSummary;
                $data['subscribersCount'] = $subscribersCount;
                $subscriptionTabCounts = [
                    'subscriptions' => $activeSubsTab === 'subscriptions'
                        ? (int) $subscriptionSummary['total_entries']
                        : Subscription::query()->where('sender_user_id', $userID)->count(),
                    'subscribers' => $subscribersCount,
                ];
                $data['subscriptionTabs'] = collect([
                    'subscriptions' => ['label' => __('My subscriptions'), 'icon' => 'people-outline'],
                    'subscribers' => ['label' => __('Subscribers'), 'icon' => 'logo-usd'],
                ])->map(fn (array $tab, string $key) => $tab + [
                    'url' => route('my.settings', ['type' => 'subscriptions', 'active' => $key]),
                    'active' => $activeSubsTab === $key,
                    'count' => \App\Providers\SettingsServiceProvider::formatCount((int) $subscriptionTabCounts[$key]),
                ])->values()->all();
                $data['activeSubsTab'] = $activeSubsTab;

                break;
            case 'subscribers':
                $subscribers = Subscription::with(['creator'])->where('recipient_user_id', $userID)->orderBy('id', 'desc')->paginate(2);
                $data['subscribers'] = $subscribers;
                break;
            case 'notifications':
                // Email events the user can opt into, as a short title and helper; optional ones follow their site features.
                $data['notificationEmailOptions'] = array_filter([
                    'notification_email_new_post_created' => getSetting('profiles.enable_new_post_notification_setting')
                        ? ['label' => __('New posts'), 'description' => __('A creator you follow publishes new content.')] : null,
                    'notification_email_new_sub' => ['label' => __('New subscribers'), 'description' => __('Someone subscribes to your profile.')],
                    'notification_email_new_tip' => ['label' => __('Tips'), 'description' => __('Someone sends you a tip.')],
                    'notification_email_new_ppv_unlock' => ['label' => __('PPV unlocks'), 'description' => __('Someone unlocks your pay-per-view content.')],
                    'notification_email_new_message' => ['label' => __('Messages'), 'description' => __('You receive a new direct message.')],
                    'notification_email_new_comment' => ['label' => __('Comments and replies'), 'description' => __('Someone comments on or replies to your content.')],
                    'notification_email_expiring_subs' => ['label' => __('Expiring subscriptions'), 'description' => __('One of your subscriptions is about to end.')],
                    'notification_email_creator_went_live' => getSetting('streams.streaming_driver') !== 'none'
                        ? ['label' => __('Live streams'), 'description' => __('A creator you follow goes live.')] : null,
                ]);
                $data['notificationSettings'] = is_array($user->settings) ? $user->settings : [];
                break;
            case 'privacy':
                $devices = UserDevice::where('user_id', $userID)->orderBy('created_at', 'desc')->get()->map(function ($item) {
                    $agent = new Agent();
                    $agent->setUserAgent($item->agent);
                    $deviceType = 'Desktop';
                    if($agent->isPhone()){
                        $deviceType = 'Mobile';
                    }
                    if($agent->isTablet()){
                        $deviceType = 'Tablet';
                    }
                    $item->setAttribute('device_type', $deviceType);
                    $item->setAttribute('browser', $agent->browser());
                    $item->setAttribute('device', $agent->device());
                    $item->setAttribute('platform', $agent->platform());
                    return $item;
                });
                $data['devices'] = $devices;
                $data['verifiedDevicesCount'] = UserDevice::where('user_id', $userID)->where('verified_at', '<>', null)->count();
                $data['unverifiedDevicesCount'] = UserDevice::where('user_id', $userID)->where('verified_at', null)->count();
                $data['countries'] = Country::all();
                $data['canSwitchTwoFactor'] = app(TwoFactorAuthenticationService::class)->usersCanSwitch();
                $data['showCommentsSetting'] = app(CreatorAccessService::class)->canPublish($user);
                JavaScript::put([
                    'userGeoBlocking' => [
                        'countries' => isset(Auth::user()->settings['geoblocked_countries']) ? json_decode(Auth::user()->settings['geoblocked_countries']) : [],
                        'enabled' => getSetting('security.allow_geo_blocking'),
                    ],
                ]);
                break;
            case 'payments':
                $paymentHistory = app(PaymentHistory::class);
                $hasCommissions = $paymentHistory->hasCommissions((int) $userID);
                $paymentStatusOptions = $this->getPaymentStatusOptions();
                $paymentTypeOptions = $this->getPaymentTypeOptions();
                if ($hasCommissions) {
                    $paymentStatusOptions[PaymentHistory::REVERSED_STATUS] = __('Reversed');
                    $paymentTypeOptions[PaymentHistory::COMMISSION_TYPE] = __('Referral commission');
                }
                $paymentDirectionOptions = $this->getPaymentDirectionOptions();
                $paymentSortOptions = $this->getPaymentSortOptions();

                $paymentFilters = [
                    'status' => $this->normalizeSelectableFilter($request->query('status'), array_keys($paymentStatusOptions)),
                    'type' => $this->normalizeSelectableFilter($request->query('transactionType'), array_keys($paymentTypeOptions)),
                    'direction' => $this->normalizeSelectableFilter($request->query('direction'), array_keys($paymentDirectionOptions)),
                    'sort' => $this->normalizeSelectableFilter($request->query('sort'), array_keys($paymentSortOptions), 'newest'),
                ];

                $paymentsQuery = Transaction::query()
                    ->with(['receiver', 'sender', 'post', 'stream', 'invoice', 'paymentRequest'])
                    ->where(function ($query) use ($userID) {
                        $query->where('sender_user_id', $userID)
                            ->orWhere('recipient_user_id', $userID);
                    });

                $this->applyPaymentFilters($paymentsQuery, $paymentFilters, $userID);
                $paymentSummary = $this->getPaymentSummary(clone $paymentsQuery, $userID);

                if ($hasCommissions) {
                    $commissionsQuery = $paymentHistory->commissions((int) $userID, $paymentFilters);
                    $paymentSummary['total_entries'] += (clone $commissionsQuery)->count();
                    $paymentSummary['received_amount'] += (float) (clone $commissionsQuery)->sum('amount');
                    $payments = $paymentHistory->paginate($paymentsQuery, $commissionsQuery, $paymentFilters['sort']);
                } else {
                    $this->applyPaymentSorting($paymentsQuery, $paymentFilters['sort']);
                    $payments = $paymentsQuery->paginate(10);
                }
                $payments->withQueryString();
                $paymentPresenter = app(PaymentTransactionPresenter::class);

                $data['payments'] = $payments;
                $data['paymentRows'] = $payments->getCollection()
                    ->map(fn ($entry) => $entry instanceof Reward
                        ? $paymentPresenter->presentCommission($entry, (int) $userID)
                        : $paymentPresenter->present($entry, $userID))
                    ->all();
                $data['paymentDirectionTabs'] = collect(['all' => __('All')] + $paymentDirectionOptions)
                    ->map(fn (string $label, string $direction) => [
                        'label' => $label,
                        'url' => route('my.settings', array_filter(
                            array_merge($request->except(['page', 'direction']), ['type' => 'payments', 'direction' => $direction === 'all' ? null : $direction]),
                            fn ($value) => $value !== null && $value !== ''
                        )),
                        'active' => $paymentFilters['direction'] === $direction,
                    ])
                    ->values()
                    ->all();
                $data['paymentFilters'] = $paymentFilters;
                $data['paymentStatusOptions'] = $paymentStatusOptions;
                $data['paymentTypeOptions'] = $paymentTypeOptions;
                $data['paymentDirectionOptions'] = $paymentDirectionOptions;
                $data['paymentSortOptions'] = $paymentSortOptions;
                $activePaymentFilterCount = collect($paymentFilters)
                    ->filter(function ($value, $key) {
                        if ($key === 'sort') {
                            return $value !== 'newest';
                        }

                        return $value !== 'all';
                    })
                    ->count();

                $data['paymentSummary'] = $paymentSummary;
                $data['activePaymentFilterCount'] = $activePaymentFilterCount;
                $data['hasActivePaymentFilters'] = $activePaymentFilterCount > 0;
                break;
            case 'account':
                $emailChangeService = app(UserEmailChangeService::class);
                $deletionRequestService = app(UserDeletionRequestService::class);
                $data['emailChangeEnabled'] = $emailChangeService->enabled();
                $data['pendingEmailChange'] = $emailChangeService->pendingChangeForUser($user);
                $data['accountDeletionEnabled'] = $deletionRequestService->enabled();
                $data['accountDeletionRequest'] = $deletionRequestService->activeRequestForUser($user);
                $data['accountDeletionBlockingReasons'] = $deletionRequestService->blockingReasons($user);
                $data['accountDeletionUsersMayCancel'] = $deletionRequestService->usersMayCancel();
                $data['accountDeletionMode'] = $deletionRequestService->mode();
                $data['accountDeletionCooldownDays'] = $deletionRequestService->cooldownDays();
                $data += $this->accountDeletionPresentation($data['accountDeletionRequest'], $data['accountDeletionMode']);
                $data['timezoneOptions'] = GenericHelperServiceProvider::timezoneOptions();
                $data['siteTimezone'] = (string) config('app.timezone', 'UTC');
                // Empty while the account follows the site timezone.
                $data['userTimezone'] = GenericHelperServiceProvider::userTimezone($user) === ($user->settings['timezone'] ?? null) ? $user->settings['timezone'] : '';
                break;
            case null:
            case 'profile':
                JavaScript::put([
                    'bioConfig' => [
                        'allow_profile_bio_markdown' => getSetting('profiles.allow_profile_bio_markdown'),
                        'allow_profile_bio_markdown_links' => getSetting('profiles.allow_hyperlinks'),
                    ],
                ]);
                $data['genders'] = UserGender::all();
                // AI preferences and Social links panels open on load when they hold a validation error.
                $profileErrors = $request->session()->get('errors')?->getBag('default');
                $profileErrorKeys = $profileErrors ? $profileErrors->keys() : [];
                $data['profileAiPanelOpen'] = collect($profileErrorKeys)->contains(fn ($key) => $key === 'ai' || str_starts_with($key, 'ai.'));
                $data['profileSocialPanelOpen'] = collect($profileErrorKeys)->contains(fn ($key) => $key === 'social_links' || str_starts_with($key, 'social_links.'));
                $data['minBirthDate'] = Carbon::now()->subYears(18)->format('Y-m-d');
                $data['countries'] = Country::query()->where('name', '!=', 'All')->get();
                if(getSetting('profiles.social_links_enabled')){
                    $data['profileSocialForm'] = GenericHelperServiceProvider::getProfileSocialFormData();
                }
                // Spotify
                if(getSetting('profiles.spotify_enabled')) {
                    $data['spotifyAccount'] = UserSpotifyAccount::where('user_id', $userID)->first();
                    $data['spotifyAnthem'] = null;
                    if ($data['spotifyAccount'] && $data['spotifyAccount']->anthem_track_id) {
                        try {
                            $spotify = app(SpotifyService::class);
                            $track = $spotify->apiGet($data['spotifyAccount'], '/tracks/'.$data['spotifyAccount']->anthem_track_id);

                            $data['spotifyAnthem'] = [
                                'id' => $track['id'] ?? null,
                                'name' => $track['name'] ?? null,
                                'artist' => data_get($track, 'artists.0.name'),
                                'image' => data_get($track, 'album.images.0.url'),
                                'url' => data_get($track, 'external_urls.spotify'),
                            ];
                        } catch (\Exception $e) {
                            // silently ignore (token expired etc.) - user can re-connect/refresh
                            $data['spotifyAnthem'] = null;
                        }
                    }
                }

                break;
            case 'referrals':
                if(getSetting('payments.referrals_enabled')) {
                    if(empty($user->referral_code)){
                        $user->referral_code = AuthServiceProvider::generateReferralCode(8);
                        $user->save();
                    }
                    $data['referrals'] = ReferralCodeUsage::with(['usedBy'])->where('referral_code', $user->referral_code)->orderBy('id', 'desc')->paginate(6);
                    $data['referralDescription'] = getSetting('payments.referrals_commission_model', 'earnings') === 'spending'
                        ? __('Copy your referral link and invite other people to earn a commission on their spending.')
                        : __('Copy your referral link and invite other people to get a fee from their earnings.');
                    $data['referralLink'] = match (getSetting('payments.referrals_default_link_page')) {
                        'home' => route('home', ['ref' => $user->referral_code]),
                        'register' => route('register', ['ref' => $user->referral_code]),
                        default => route('profile', ['ref' => $user->referral_code, 'username' => $user->username]),
                    };
                    $data['referralEarnings'] = Reward::query()
                        ->where('to_user_id', $user->id)
                        ->whereIn('from_user_id', $data['referrals']->pluck('used_by'))
                        ->whereIn('reward_type', [Reward::FEE_PERCENTAGE_REWARD_TYPE, Reward::SPENDING_PERCENTAGE_REWARD_TYPE])
                        ->select('from_user_id')
                        ->selectRaw('SUM(amount - COALESCE(reversed_amount, 0)) as earned_amount')
                        ->groupBy('from_user_id')
                        ->pluck('earned_amount', 'from_user_id')
                        ->all();
                    $referralPresenter = app(ReferralPresenter::class);
                    $data['referralRows'] = $data['referrals']->getCollection()
                        ->map(fn (ReferralCodeUsage $referral) => $referralPresenter->present($referral, $data['referralEarnings']))
                        ->all();
                    $data['referralSummary'] = [
                        'total_entries' => $data['referrals']->total(),
                        'earned_amount' => (float) Reward::query()
                            ->where('to_user_id', $user->id)
                            ->whereIn('reward_type', [Reward::FEE_PERCENTAGE_REWARD_TYPE, Reward::SPENDING_PERCENTAGE_REWARD_TYPE])
                            ->sum(DB::raw('amount - COALESCE(reversed_amount, 0)')),
                    ];
                }
                break;
            case 'rates':
                // A running offer stays visible (so it can be ended) even when an admin turns offers off.
                $data = app(RatesSettingsPresenter::class)->present($user, $user->offer, !getSetting('profiles.disable_profile_offers'));
                $profileMode = ProfileMonetizationServiceProvider::mode();
                $data['ratesCanManage'] = ProfileMonetizationServiceProvider::shouldShowRatesForUser($user);
                $data['ratesHasPaidProfile'] = ProfileMonetizationServiceProvider::userHasPaidProfile($user);
                $data['ratesProfileTypeLocked'] = $profileMode !== ProfileMonetizationServiceProvider::MODE_MIXED;
                // Shown under the Paid profile switch: why it is locked, or what Open profile does to it.
                $data['ratesProfileTypeNote'] = match (true) {
                    $data['ratesProfileTypeLocked'] => __('Profile type changes are disabled because this site is set to :mode.', [
                        'mode' => ProfileMonetizationServiceProvider::isFreeOnly() ? __('free profiles only') : __('paid profiles only'),
                    ]),
                    ProfileMonetizationServiceProvider::userHasOpenProfile($user) => __("Your profile is set to 'Open profile', meaning your profile will be treated as free one").'.',
                    default => null,
                };
                break;
            case 'creator':
                $data = $this->creatorOnboardingData($user);
                break;
            case 'verify':
                $request->session()->forget('verifyAssets');
                $data = $this->verificationSettingsData($user);
                break;
            case 'release-forms':
                $request->session()->forget('releaseFormAssets');
                $data['releaseForms'] = ReleaseForm::query()
                    ->where('user_id', $userID)
                    ->orderByDesc('id')
                    ->get();
                $releaseFormPresenter = app(ReleaseFormPresenter::class);
                $data['releaseFormRows'] = $data['releaseForms']
                    ->map(fn (ReleaseForm $releaseForm) => $releaseFormPresenter->present($releaseForm))
                    ->all();
                break;
            case 'tax-information':
                $data['countries'] = Country::query()->where('name', '!=', 'All')->get();
                $data['userTax'] = UserTax::query()->where('user_id', $userID)->orderBy('id', 'desc')->first();
                break;
        }

        return $this->renderSettingView($request->route('type'), $data);
    }

    /**
     * Status copy for the account deletion section, using the request's own mode once it exists.
     */
    protected function accountDeletionPresentation(?UserDeletionRequest $request, string $mode): array
    {
        $reviewModes = [UserDeletionRequest::MODE_MANUAL_REVIEW, UserDeletionRequest::MODE_MANUAL_REVIEW_WITH_COOLDOWN];
        $data = [
            'accountDeletionRequiresAdminReview' => in_array($mode, $reviewModes, true),
            'accountDeletionReviewText' => $mode === UserDeletionRequest::MODE_MANUAL_REVIEW
                ? __('An admin reviews this before deletion.')
                : __('Admin review and cooldown apply before deletion.'),
        ];
        if (!$request) {
            return $data;
        }

        [$title, $text] = match (true) {
            $request->status === UserDeletionRequest::STATUS_BLOCKED => [__('Deletion request needs attention'), __('Please review the pending account items before deletion can continue.')],
            $request->status === UserDeletionRequest::STATUS_APPROVED => [__('Deletion request approved'), __('Deletion can run after the cooldown period.')],
            in_array($request->mode, $reviewModes, true) => [__('Deletion request pending review'), __('An admin will review it before anything changes.')],
            default => [__('Deletion request scheduled'), __('Deletion can run after the cooldown period.')],
        };

        return $data + [
            'accountDeletionStatusLabel' => UserDeletionRequest::statusLabels()[$request->status]
                ?? __(ucfirst(str_replace(['-', '_'], ' ', $request->status))),
            'accountDeletionStatusState' => match ($request->status) {
                UserDeletionRequest::STATUS_APPROVED => 'success',
                UserDeletionRequest::STATUS_BLOCKED => 'danger',
                default => 'info',
            },
            'accountDeletionNoticeTitle' => $title,
            'accountDeletionNoticeText' => $text,
        ];
    }

    protected function creatorOnboardingData(User $user): array
    {
        $creatorAccess = app(CreatorAccessService::class);
        $creatorEnrollment = $user->creatorEnrollment;
        $verification = $this->verificationSettingsData($user);
        $creatorIdentityComplete = $verification['verificationComplete'];
        $requiresIdentity = $creatorAccess->requiresIdentityVerification();
        $canPublish = $creatorAccess->canPublish($user);
        $acceptsApplications = $creatorAccess->acceptsApplications();
        $applicationStatus = $creatorEnrollment?->status;
        $documentStatus = $verification['verificationDocumentStatus'];
        $accountComplete = $verification['verificationEmailComplete'] && $verification['verificationBirthdateComplete'];
        $verificationUrl = route('my.settings', ['type' => 'verify']);
        $identityActionLabel = $documentStatus === 'pending'
            ? __('View verification') : __('Complete verification');
        $applicationInstructions = getSetting('profiles.creator_application_instructions', '');
        $applicationInstructions = is_string($applicationInstructions)
            ? (string) Purifier::clean($applicationInstructions, [
                'HTML.Allowed' => 'b,strong,blockquote,code,pre,i,em,u,ul,ol,li,p,br,span,a[href|title|target|rel],s,strike',
            ])
            : '';
        $applicationInstructionsText = html_entity_decode(strip_tags($applicationInstructions), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $applicationMessage = session()->getOldInput('application_message', $creatorEnrollment->application_message ?? '');

        if ($user->isBanned()) {
            $summaryHeading = __('Publishing unavailable');
            $summaryBody = $creatorAccess->restrictionMessage($user);
        } elseif ($applicationStatus === CreatorEnrollment::REVOKED_STATUS) {
            $summaryHeading = __('Creator access removed');
            $summaryBody = __('An administrator must restore your creator access.');
        } elseif (!$acceptsApplications && in_array($applicationStatus, [null, CreatorEnrollment::REJECTED_STATUS], true)) {
            $summaryHeading = __('Creator applications are closed');
            $summaryBody = __('New applications are not being accepted right now.');
        } elseif ($applicationStatus === CreatorEnrollment::REJECTED_STATUS) {
            $summaryHeading = __('Review your application');
            $summaryBody = __('Update your application before applying again.');
        } elseif ($canPublish || !$creatorEnrollment) {
            $summaryHeading = null;
            $summaryBody = null;
        } elseif ($requiresIdentity && !$creatorIdentityComplete && !$accountComplete) {
            $summaryHeading = null;
            $summaryBody = null;
            if ($documentStatus !== 'pending') {
                $identityActionLabel = __('Complete account details');
            }
        } elseif ($requiresIdentity && !$creatorIdentityComplete && $documentStatus !== 'pending') {
            $summaryHeading = __('Complete identity verification');
            $summaryBody = $applicationStatus === CreatorEnrollment::PENDING_STATUS
                ? __('Your creator application is awaiting review. Complete identity verification while you wait.')
                : __('Your creator access is approved. Complete identity verification before publishing.');
        } elseif ($applicationStatus === CreatorEnrollment::PENDING_STATUS) {
            $summaryHeading = __('Your application is under review');
            $summaryBody = $requiresIdentity && !$creatorIdentityComplete
                ? __('Your creator application and ID documents are awaiting review. We will notify you when the reviews are complete.')
                : __('We will notify you when your creator application has been reviewed.');
        } else {
            $summaryHeading = __('Your ID documents are under review');
            $summaryBody = __('Your creator access is approved. Publishing becomes available when identity verification is complete.');
        }

        return [
            'creatorEnrollment' => $creatorEnrollment,
            'creatorAcceptsApplications' => $acceptsApplications,
            'creatorAgreement' => $creatorAccess->requiresApplication()
                ? GenericHelperServiceProvider::getModelAgreementPage()
                : null,
            'creatorSummaryHeading' => $summaryHeading,
            'creatorSummaryBody' => $summaryBody,
            'creatorApplicationStatus' => match ($applicationStatus) {
                CreatorEnrollment::APPROVED_STATUS => __('Approved'),
                CreatorEnrollment::PENDING_STATUS => __('Awaiting admin review'),
                CreatorEnrollment::REJECTED_STATUS => __('Rejected'),
                CreatorEnrollment::REVOKED_STATUS => __('Access removed'),
                default => __('Not submitted'),
            },
            'creatorApplicationStatusState' => match ($applicationStatus) {
                CreatorEnrollment::APPROVED_STATUS => 'success',
                CreatorEnrollment::PENDING_STATUS => 'info',
                CreatorEnrollment::REJECTED_STATUS, CreatorEnrollment::REVOKED_STATUS => 'danger',
                default => 'secondary',
            },
            'creatorApplicationCopy' => match ($applicationStatus) {
                CreatorEnrollment::APPROVED_STATUS => __('Your creator access is approved.'),
                CreatorEnrollment::PENDING_STATUS => __('Your application has been submitted.'),
                CreatorEnrollment::REJECTED_STATUS => $acceptsApplications
                    ? __('You can update your application and apply again.') : __('Creator applications are currently closed.'),
                CreatorEnrollment::REVOKED_STATUS => __('An administrator must restore your creator access.'),
                default => $creatorAccess->activatesInstantly()
                    ? __('Activated when you apply.')
                    : __('Reviewed by an administrator.'),
            },
            'creatorApplicationIcon' => match ($applicationStatus) {
                CreatorEnrollment::APPROVED_STATUS => 'checkmark-circle-outline',
                CreatorEnrollment::PENDING_STATUS => 'time-outline',
                CreatorEnrollment::REJECTED_STATUS, CreatorEnrollment::REVOKED_STATUS => 'alert-circle-outline',
                default => 'document-text-outline',
            },
            'creatorApplicationInstructions' => preg_match('/[^\s\p{Z}]/u', $applicationInstructionsText) === 1
                ? new HtmlString($applicationInstructions)
                : null,
            'creatorApplicationMessage' => is_string($applicationMessage) ? $applicationMessage : '',
            'creatorApplicationRequiresMessage' => $creatorAccess->requiresApplicationMessage(),
            'creatorRequiresIdentity' => $requiresIdentity,
            'creatorIdentityComplete' => $creatorIdentityComplete,
            'creatorIdentityStatus' => match (true) {
                $creatorIdentityComplete => __('Complete'),
                !$accountComplete && in_array($documentStatus, ['pending', 'verified'], true) => __('Account details needed'),
                $documentStatus === 'pending' => __('Awaiting ID review'),
                $documentStatus === 'verified' => __('Account details needed'),
                $documentStatus === 'rejected' => __('Verification rejected'),
                default => __('Verification required'),
            },
            'creatorIdentityStatusState' => match (true) {
                $creatorIdentityComplete => 'success',
                $documentStatus === 'pending' && $accountComplete => 'info',
                $documentStatus === 'rejected' => 'danger',
                default => 'warning',
            },
            'creatorIdentityCopy' => $verification['verificationSummaryBody'],
            'creatorIdentityIcon' => match (true) {
                $creatorIdentityComplete => 'checkmark-circle-outline',
                $documentStatus === 'pending' => 'time-outline',
                $documentStatus === 'rejected' => 'alert-circle-outline',
                default => 'shield-outline',
            },
            'creatorIdentityActionUrl' => $requiresIdentity && !$creatorIdentityComplete ? $verificationUrl : null,
            'creatorIdentityActionLabel' => $requiresIdentity && !$creatorIdentityComplete ? $identityActionLabel : null,
            'creatorCanPublish' => $canPublish,
            'creatorPublishingStatus' => $creatorAccess->publishingStatus($user),
        ];
    }

    protected function verificationSettingsData(User $user): array
    {
        $emailComplete = (bool) $user->email_verified_at;
        $birthdateComplete = (bool) $user->birthdate;
        $documentStatus = match ($user->verification?->status) {
            UserVerify::REQUESTED_STATUS => 'pending',
            UserVerify::APPROVED_STATUS => 'verified',
            UserVerify::REJECTED_STATUS => 'rejected',
            default => 'not_started',
        };
        $complete = GenericHelperServiceProvider::isUserVerified($user);
        $accountDetailsCopy = match (true) {
            !$emailComplete && !$birthdateComplete => __('Confirm your email address and set your birthdate.'),
            !$emailComplete => __('Confirm your email address.'),
            !$birthdateComplete => __('Set your birthdate.'),
            default => '',
        };
        $instructions = getSetting('compliance.id_verify_custom_message_box', '');
        $instructions = $documentStatus !== 'verified' && is_string($instructions)
            ? (string) Purifier::clean($instructions, [
                'HTML.Allowed' => 'b,strong,blockquote,code,pre,i,em,u,ul,ol,li,p,br,span,a[href|title|target|rel],s,strike',
            ])
            : '';
        $instructionsText = html_entity_decode(strip_tags($instructions), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return [
            'verificationEmailComplete' => $emailComplete,
            'verificationBirthdateComplete' => $birthdateComplete,
            'verificationDocumentStatus' => $documentStatus,
            'verificationComplete' => $complete,
            'verificationCanSubmit' => !in_array($documentStatus, ['verified', 'pending'], true),
            'verificationInstructions' => preg_match('/[^\s\p{Z}]/u', $instructionsText) === 1
                ? new HtmlString($instructions)
                : null,
            'verificationRejectionReason' => $documentStatus === 'rejected' ? (string) ($user->verification->rejectionReason ?? '') : '',
            'verificationEmailActionUrl' => route('my.settings', ['type' => 'account']),
            'verificationBirthdateActionUrl' => route('my.settings', ['type' => 'profile']).'#birthdate',
            'verificationSummaryBody' => match (true) {
                $complete => __('Your identity verification is complete.'),
                $documentStatus === 'pending' => trim(__('Your ID documents are under review.').' '.$accountDetailsCopy),
                $documentStatus === 'verified' => $accountDetailsCopy,
                $documentStatus === 'rejected' => trim(__('Review the verification decision and submit new ID documents.').' '.$accountDetailsCopy),
                !$emailComplete && !$birthdateComplete => __('Submit your ID, confirm your email and add your birthdate.'),
                default => trim(__('Submit your ID documents to complete verification.').' '.$accountDetailsCopy),
            },
        ];
    }

    public function applyForCreator(Request $request)
    {
        $user = $request->user();
        abort_unless($user instanceof User && !$user->isBanned(), 403);
        $access = app(CreatorAccessService::class);
        abort_unless($access->requiresApplication(), 404);

        $enrollment = $access->apply($user, $request->boolean('agreement_accepted'), $request->input('application_message'));
        if ($enrollment->wasRecentlyCreated || $enrollment->wasChanged('application_version')) {
            CreatorEnrollmentNotifications::submitted($enrollment);
        }

        return redirect()->route('my.settings', ['type' => 'creator']);
    }

    /**
     * Renders the selected setting type page.
     *
     * @param $route
     * @param array $data
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function renderSettingView($route, $data = [])
    {
        $currentTab = $route ? $route : 'profile';
        $currentSettingTab = $this->availableSettings[$currentTab];
        JavaScript::put(
            [
                'mediaSettings' => [
                    'allowed_file_extensions' => '.'.str_replace(',', ',.', AttachmentServiceProvider::filterExtensions('imagesOnly')),
                    'max_file_upload_size' => (int) getSetting('media.max_file_upload_size'),
                    'manual_payments_file_extensions' => '.'.str_replace(',', ',.', AttachmentServiceProvider::filterExtensions('manualPayments')),
                    'release_forms_file_extensions' => '.'.str_replace(',', ',.', AttachmentServiceProvider::filterExtensions('manualPayments')),
                    'manual_payments_excel_icon' => asset('/img/excel-preview.svg'),
                    'manual_payments_pdf_icon' => asset('/img/pdf-preview.svg'),
                    'initUploader' => (!Auth::user()->verification || (Auth::user()->verification->status !== 'verified' && Auth::user()->verification->status !== 'pending')),
                ],
            ]
        );

        return view('pages.settings', array_merge(
            $data,
            [
                'availableSettings' => $this->availableSettings,
                'currentSettingTab' => $currentSettingTab,
                'activeSettingsTab' => $currentTab,
                'additionalAssets'   => $this->getAdditionalRouteAssets($route),
            ]
        ));
    }

    protected function filterAvailableSettingsForUser(?User $user): void
    {
        if ($user && $user->isBanned()) {
            $this->availableSettings = array_intersect_key($this->availableSettings, array_flip(['account', 'subscriptions', 'payments']));

            return;
        }

        $creatorAccess = app(CreatorAccessService::class);
        if (!$creatorAccess->enforced() || !$creatorAccess->canAccessOnboarding($user)) {
            unset($this->availableSettings['creator']);
        }

        if(!ProfileMonetizationServiceProvider::shouldShowRatesForUser($user)) {
            unset($this->availableSettings['rates']);
        }

        if(!ProfileMonetizationServiceProvider::shouldShowSubscriptionsForUser($user)) {
            unset($this->availableSettings['subscriptions']);
        }

        if(!$this->canUseReleaseForms($user)) {
            unset($this->availableSettings['release-forms']);
        }
    }

    protected function canUseReleaseForms(?User $user): bool
    {
        if (!getSetting('compliance.enable_release_forms', false)) {
            return false;
        }

        if (!getSetting('compliance.release_forms_verified_users_only', false)) {
            return true;
        }

        return $user
            && $user->verification
            && $user->verification->status === UserVerify::APPROVED_STATUS;
    }

    protected function getSubscriptionSummary($query): array
    {
        return [
            'total_entries' => (clone $query)->count(),
            'active_entries' => (clone $query)->where('status', Subscription::ACTIVE_STATUS)->count(),
            'ending_soon_entries' => (clone $query)
                ->where('status', Subscription::ACTIVE_STATUS)
                ->whereNotNull('expires_at')
                ->whereBetween('expires_at', [now(), now()->addDays(7)])
                ->count(),
            'active_amount' => (clone $query)
                ->where('status', Subscription::ACTIVE_STATUS)
                ->sum('amount'),
        ];
    }

    protected function getPaymentStatusOptions(): array
    {
        return [
            Transaction::APPROVED_STATUS => __('Approved'),
            Transaction::PENDING_STATUS => __('Pending'),
            Transaction::INITIATED_STATUS => __('Initiated'),
            Transaction::CANCELED_STATUS => __('Canceled'),
            Transaction::REFUNDED_STATUS => __('Refunded'),
            Transaction::PARTIALLY_PAID_STATUS => __('Partially paid'),
            Transaction::DECLINED_STATUS => __('Declined'),
        ];
    }

    protected function getPaymentTypeOptions(): array
    {
        return [
            Transaction::WITHDRAWAL_TYPE => __('Withdrawal'),
            Transaction::DEPOSIT_TYPE => __('Deposit'),
            Transaction::TIP_TYPE => __('Tip'),
            Transaction::CHAT_TIP_TYPE => __('Chat tip'),
            Transaction::POST_UNLOCK => __('Post unlock'),
            Transaction::MESSAGE_UNLOCK => __('Message unlock'),
            Transaction::STREAM_ACCESS => __('Stream access'),
            Transaction::ONE_MONTH_SUBSCRIPTION => __('One-month subscription'),
            Transaction::THREE_MONTHS_SUBSCRIPTION => __('Three-month subscription'),
            Transaction::SIX_MONTHS_SUBSCRIPTION => __('Six-month subscription'),
            Transaction::YEARLY_SUBSCRIPTION => __('Yearly subscription'),
            Transaction::SUBSCRIPTION_RENEWAL => __('Subscription renewal'),
        ];
    }

    protected function getPaymentDirectionOptions(): array
    {
        return [
            'incoming' => __('Incoming'),
            'outgoing' => __('Outgoing'),
            'withdrawals' => __('Withdrawals'),
        ];
    }

    protected function getPaymentSortOptions(): array
    {
        return [
            'newest' => __('Newest first'),
            'oldest' => __('Oldest first'),
            'amount_desc' => __('Highest amount'),
            'amount_asc' => __('Lowest amount'),
        ];
    }

    protected function normalizeSelectableFilter(?string $value, array $allowedValues, string $default = 'all'): string
    {
        if (!$value || !in_array($value, $allowedValues, true)) {
            return $default;
        }

        return $value;
    }

    protected function applyPaymentFilters($query, array $filters, int $userID): void
    {
        if (($filters['status'] ?? 'all') !== 'all') {
            $query->where('status', $filters['status']);
        }

        if (($filters['type'] ?? 'all') !== 'all') {
            $query->where('type', $filters['type']);
        }

        if (($filters['direction'] ?? 'all') === 'incoming') {
            $query->where('recipient_user_id', $userID)
                ->where(function ($directionQuery) use ($userID) {
                    $directionQuery->whereNull('sender_user_id')
                        ->orWhere('sender_user_id', '!=', $userID);
                });
        }

        if (($filters['direction'] ?? 'all') === 'outgoing') {
            $query->where('sender_user_id', $userID)
                ->where(function ($directionQuery) use ($userID) {
                    $directionQuery->whereNull('recipient_user_id')
                        ->orWhere('recipient_user_id', '!=', $userID);
                });
        }

        if (($filters['direction'] ?? 'all') === 'withdrawals') {
            $query->where('type', Transaction::WITHDRAWAL_TYPE);
        }
    }

    protected function applyPaymentSorting($query, string $sort): void
    {
        match ($sort) {
            'oldest' => $query->orderBy('id', 'asc'),
            'amount_desc' => $query->orderBy('amount', 'desc')->orderBy('id', 'desc'),
            'amount_asc' => $query->orderBy('amount', 'asc')->orderBy('id', 'desc'),
            default => $query->orderBy('id', 'desc'),
        };
    }

    protected function getPaymentSummary($query, int $userID): array
    {
        return [
            'total_entries' => (clone $query)->count(),
            'received_amount' => $this->getReceivedPaymentAmount($query, $userID),
            'sent_amount' => (clone $query)
                ->where('sender_user_id', $userID)
                ->where(function ($directionQuery) use ($userID) {
                    $directionQuery->whereNull('recipient_user_id')
                        ->orWhere('recipient_user_id', '!=', $userID);
                })
                ->sum('amount'),
            'withdrawal_amount' => (clone $query)
                ->where('type', Transaction::WITHDRAWAL_TYPE)
                ->sum('amount'),
        ];
    }

    protected function getReceivedPaymentAmount($query, int $userID): float
    {
        $totalCents = 0;
        $payments = (clone $query)
            ->withoutEagerLoads()
            ->reorder()
            ->where('recipient_user_id', $userID)
            ->where(function ($directionQuery) use ($userID) {
                $directionQuery->whereNull('sender_user_id')
                    ->orWhere('sender_user_id', '!=', $userID);
            })
            ->select(['id', 'amount', 'taxes'])
            ->lazyById();

        foreach ($payments as $payment) {
            $totalCents += (int) round(PaymentsServiceProvider::getTransactionAmountWithTaxesDeducted($payment) * 100);
        }

        return $totalCents / 100;
    }

    /**
     * Custom method for saving profile settings.
     *
     * @param UpdateUserProfileSettingsRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function saveProfile(UpdateUserProfileSettingsRequest $request)
    {
        $validator = $this->validateUsername($request->get('username'));
        if($validator->fails()){
            return back()->withErrors($validator);
        }

        $user = Auth::user();

        // Ensure settings is an array
        $settings = is_array($user->settings)
            ? $user->settings
            : (array) json_decode($user->settings ?? '[]', true);

        // Build & save connections
        $socialLinks = $request->input('social_links', []);
        if (!is_array($socialLinks)) {
            $socialLinks = [];
        }

        $ai = (array) $request->input('ai', []);

        $traits = $ai['traits'] ?? [];
        if (!is_array($traits)) $traits = [];

        // normalize
        $traits = array_map(static function ($v) {
            $v = trim((string) $v);
            $v = preg_replace('/\s+/', ' ', $v);             // collapse whitespace
            $v = preg_replace('/[^a-zA-Z0-9 _\-]/', '', $v); // strip weird chars (important)
            $v = trim($v);
            return mb_substr($v, 0, 24);
        }, $traits);

        // remove empties, unique, cap 5
        $traits = array_values(array_unique(array_filter($traits, static fn ($v) => $v !== '')));
        $traits = array_slice($traits, 0, 5);

        $settings['ai'] = array_merge(
            [
                'tone' => 'neutral',
                'length' => 'short',
                'share_profile' => false,
                'traits' => [],
            ],
            array_filter([
                'tone' => $ai['tone'] ?? null,
                'length' => $ai['length'] ?? null,
                'share_profile' => (bool) ($ai['share_profile'] ?? false),
                'traits' => $traits,
            ], static fn ($v) => $v !== null)
        );

        $settings['connections'] = $this->buildConnectionsFromSocialLinks($socialLinks);

        // Save profile fields
        $user->update([
            'name' => $request->get('name'),
            'username' => $request->get('username'),
            'bio' => $request->get('bio'),
            'location' => $request->get('location'),
            'website' => $request->get('website'),
            'birthdate' => $request->get('birthdate'),
            'gender_id' => $request->get('gender'),
            'gender_pronoun' => $request->get('pronoun'),
            'country_id' => $request->get('country'),
            'settings' => $settings,
        ]);

        return back()->with('success', __('Settings saved'));
    }

    private function validateUsername($username) {
        $routes = [];

        // You need to iterate over the RouteCollection you receive here
        // to be able to get the paths and add them to the routes list
        foreach (Route::getRoutes()->getRoutes() as $route)
        {
            $routes[] = $route->uri;
        }

        $validator = \Illuminate\Support\Facades\Validator::make(
            ['username' => $username],
            ['username' => 'not_in:'.implode(',', $routes)],
            ['username.*' => __('The selected username is invalid.')]
        );

        return $validator;
    }

    /**
     * Saves the regular subscription prices: the monthly price and each bundle as a
     * percentage off it. While an offer runs, the offer stays the same percentage off them.
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function saveRates(Request $request, CreatorOfferService $offers)
    {
        $user = Auth::user();
        if (!ProfileMonetizationServiceProvider::shouldShowRatesForUser($user)) {
            return back()->withErrors([
                'profile_access_price' => __('Subscription rates cannot be changed while free profiles only mode is enabled.'),
            ]);
        }

        $request->validate(UpdateUserRatesSettingsRequest::getRules());
        $offer = $user->offer;
        $bundleChoices = [];
        foreach (CreatorOfferService::BUNDLE_MONTHS as $months) {
            $bundleChoices[$months] = $request->input('bundle_discount_'.$months);
        }
        $prices = $offers->pricesFromForm($user, $offer, (float) $request->input('profile_access_price'), $bundleChoices);
        $errors = [];
        foreach ($offers->priceErrors($prices, $offer ? $offers->offerPercent($user, $offer) : 0) as $months => $message) {
            $errors[$months === 1 ? 'profile_access_price' : 'bundle_discount_'.$months] = $message;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $offers->saveRegularPrices($user, $prices);

        return back()->with('success', __('Settings saved.'));
    }

    /**
     * Starts a limited-time offer: one percentage off every price for a set number of days.
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function startRatesOffer(Request $request, CreatorOfferService $offers)
    {
        $user = Auth::user();
        if (!ProfileMonetizationServiceProvider::shouldShowRatesForUser($user)
            || !ProfileMonetizationServiceProvider::userHasPaidProfile($user)
            || getSetting('profiles.disable_profile_offers')) {
            return back()->withErrors(['offer_discount' => __('Offers are not available for your profile.')]);
        }

        $request->validate([
            'offer_discount' => ['required', Rule::in(CreatorOfferService::OFFER_DISCOUNTS)],
            'offer_days' => ['required', Rule::in(CreatorOfferService::OFFER_DAYS)],
        ]);
        $offer = $offers->start($user, (int) $request->input('offer_discount'), (int) $request->input('offer_days'));

        return back()->with('success', __('Your offer is running until :date.', ['date' => GenericHelperServiceProvider::userDate($offer->expires_at)->translatedFormat('D, M j')]));
    }

    /**
     * Ends the running offer now and brings the regular prices back.
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function endRatesOffer(CreatorOfferService $offers)
    {
        $offers->end(Auth::user());

        return back()->with('success', __('Your offer has ended and your regular prices are back.'));
    }

    /**
     * Saves one user flag at the time
     * Used for on the fly custom BS switches used on privacy & notifications settings
     * !Must whitelist all allowed keys to be updated!
     *
     * @param UpdateUserFlagSettingsRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateFlagSettings(UpdateUserFlagSettingsRequest $request)
    {
        $user = Auth::user();
        $key = $request->get('key');
        $value = filter_var($request->get('value'), FILTER_VALIDATE_BOOLEAN);
        if (!in_array($key, ['public_profile', 'paid-profile', 'enable_2fa', 'enable_geoblocking', 'open_profile', User::ALLOW_COMMENTS, User::ALLOW_MESSAGES])) {
            return response()->json(['success' => false, 'message' => __('Settings not saved')]);
        }
        if($key === 'paid-profile'){
            $key = 'paid_profile';
        }

        // Interaction choices live in the settings JSON next to the notification preferences.
        if (in_array($key, [User::ALLOW_COMMENTS, User::ALLOW_MESSAGES], true)) {
            $settings = is_array($user->settings) ? $user->settings : [];
            $settings[$key] = $value ? 'true' : 'false';
            $user->forceFill(['settings' => $settings])->save();

            return response()->json(['success' => true, 'message' => __('Settings saved')]);
        }

        if ($key === 'paid_profile' && !ProfileMonetizationServiceProvider::canSetPaidProfile($value)) {
            return response()->json(['success' => false, 'message' => __('This profile type is disabled by the current site settings.')]);
        }

        if ($key === 'open_profile' && $value && !ProfileMonetizationServiceProvider::openProfilesAllowed()) {
            return response()->json(['success' => false, 'message' => __('Open profiles are disabled by the current site settings.')]);
        }

        if($key == 'enable_2fa'){
            if (!app(TwoFactorAuthenticationService::class)->usersCanSwitch()) {
                return response()->json(['success' => false, 'message' => __('Settings not saved')]);
            }
            if($value){
                $userDevices = UserDevice::where('user_id', $user->id)->get();
                if(count($userDevices) == 0){
                    AuthServiceProvider::addNewUserDevice($user->id, true);
                }
            }
        }

        $data = [
            $key => $value,
        ];

        $user->update($data);

        return response()->json(['success' => true, 'message' => __('Settings saved')]);
    }

    /**
     * Custom method for saving account (password) settings.
     *
     * @param UpdateUserSettingsRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function saveAccount(UpdateUserSettingsRequest $request)
    {
        Auth::user()->update(['password'=>Hash::make($request->input('confirm_password'))]);

        return back()->with('success', __('Settings saved.'));
    }

    /**
     * Method used for injecting additional assets into any desired setting type page.
     *
     * @param $settingRoute
     * @return array
     */
    public function getAdditionalRouteAssets($settingRoute)
    {
        $additionalAssets = ['js' => [], 'css' => []];
        switch ($settingRoute) {
            case 'payments':
                $additionalAssets['js'][] = '/js/pages/settings/payments.js';
                break;
            case 'account':
                // Searchable timezone list.
                $additionalAssets['js'][] = '/libs/@selectize/selectize/dist/js/selectize.min.js';
                $additionalAssets['css'][] = '/libs/@selectize/selectize/dist/css/selectize.css';
                $additionalAssets['css'][] = '/libs/@selectize/selectize/dist/css/selectize.bootstrap5.css';
                $additionalAssets['js'][] = '/js/pages/settings/account.js';
                break;
            case 'wallet':
                $additionalAssets['js'][] = '/libs/@selectize/selectize/dist/js/selectize.min.js';
                $additionalAssets['css'][] = '/libs/@selectize/selectize/dist/css/selectize.css';
                $additionalAssets['css'][] = '/libs/@selectize/selectize/dist/css/selectize.bootstrap5.css';
                $additionalAssets['css'][] = '/css/pages/settings/deposit.css';
                $additionalAssets['js'][] = '/js/pages/settings/manual-payment-uploads.js';
                $additionalAssets['js'][] = '/js/pages/settings/deposit.js';
                $additionalAssets['js'][] = '/js/pages/settings/withdrawal.js';
                if (\App\Services\Payments\VizzionPayPayments::isAvailable(true)) {
                    // The Pix step opens in a dialog on the Deposit tab.
                    $additionalAssets['css'][] = '/css/pages/payments/vizzionpay.css';
                    $additionalAssets['js'][] = '/libs/easyqrcodejs/dist/easy.qrcode.min.js';
                    $additionalAssets['js'][] = '/js/pages/payments/vizzionpay.js';
                }
                break;
            case 'profile':
            case null:
                $additionalAssets['css'][] = '/libs/dropzone/dist/dropzone.css';
                $additionalAssets['js'][] = '/libs/dropzone/dist/dropzone.js';
                $additionalAssets['js'][] = '/js/pages/settings/profile.js';
                if(getSetting('ai.images_enabled')){
                    $additionalAssets['js'][] = '/js/pages/settings/ai-profile-asset.js';
                }
                if(getSetting('profiles.spotify_enabled')){
                    $additionalAssets['js'][] = '/js/pages/settings/spotify.js';
                }
                $additionalAssets['js'][] = '/libs/@selectize/selectize/dist/js/selectize.min.js';
                $additionalAssets['css'][] = '/libs/@selectize/selectize/dist/css/selectize.css';
                $additionalAssets['css'][] = '/libs/@selectize/selectize/dist/css/selectize.bootstrap5.css';
                break;
            case 'privacy':
                $additionalAssets['js'][] = '/js/pages/settings/privacy.js';
                $additionalAssets['js'][] = '/js/pages/settings/notifications.js';
                $additionalAssets['js'][] = '/libs/@selectize/selectize/dist/js/selectize.min.js';
                $additionalAssets['css'][] = '/libs/@selectize/selectize/dist/css/selectize.css';
                $additionalAssets['css'][] = '/libs/@selectize/selectize/dist/css/selectize.bootstrap5.css';
                break;
            case 'notifications':
                $additionalAssets['js'][] = '/js/pages/settings/notifications.js';
                break;
            case 'subscriptions':
                $additionalAssets['js'][] = '/js/pages/settings/subscriptions.js';
                break;
            case 'verify':
                $additionalAssets['css'][] = '/libs/dropzone/dist/dropzone.css';
                $additionalAssets['js'][] = '/libs/dropzone/dist/dropzone.js';
                $additionalAssets['js'][] = '/js/pages/settings/verify.js';
                $additionalAssets['js'][] = '/js/FileUpload.js';
                break;
            case 'release-forms':
                $additionalAssets['css'][] = '/libs/dropzone/dist/dropzone.css';
                $additionalAssets['js'][] = '/libs/dropzone/dist/dropzone.js';
                $additionalAssets['js'][] = '/js/pages/settings/release-forms.js';
                $additionalAssets['js'][] = '/js/FileUpload.js';
                break;
            case 'rates':
                $additionalAssets['js'][] = '/js/pages/settings/rates.js';
                break;
            case 'referrals':
                $additionalAssets['js'][] = '/js/pages/settings/referrals.js';
                $additionalAssets['css'][] = '/css/pages/referrals.css';
                break;
        }

        return $additionalAssets;
    }

    /**
     * Method used for uploading and saving the profile assets ( avatar & cover ).
     *
     * @param ProfileUploadRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function uploadProfileAsset(ProfileUploadRequest $request)
    {
        $file = $request->file('file');
        $type = $request->route('uploadType');
        abort_unless(in_array($type, ['avatar', 'cover'], true), 404);

        try {
            $directory = 'users/'.$type;
            $diskName = (string) config('filesystems.defaultFilesystemDriver');
            $fileId = Uuid::uuid4()->getHex();
            $filePath = $directory.'/'.$fileId.'.jpg';

            $contents = app(ProfileAssetService::class)->encode($type, $file);
            app(ProfileAssetService::class)->replace(Auth::user(), $type, $diskName, $filePath, $contents);
        } catch (\Exception $exception) {
            return response()->json(['success' => false, 'errors' => ['file'=>$exception->getMessage()]]);
        }

        $assetPath = GenericHelperServiceProvider::getStorageAvatarPath($filePath);
        if($type == 'cover'){
            $assetPath = GenericHelperServiceProvider::getStorageCoverPath($filePath);
        }
        return response()->json(['success' => true, 'assetSrc' => $assetPath]);
    }

    /**
     * Method used for deleting profile asset from db & storage disk.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function removeProfileAsset(Request $request)
    {
        $type = $request->route('assetType');
        abort_unless(in_array($type, ['avatar', 'cover'], true), 404);
        $user = app(ProfileAssetService::class)->remove(Auth::user(), $type);

        return response()->json(['success' => true, 'message' => ucfirst($type).' '.__("removed successfully").'.', 'data' => [
            'avatar' => $user->avatar,
            'cover' => $user->cover,
        ]]);
    }

    /**
     * General method for saving user fields, they must be valid and fillable fields.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateUserSettings(Request $request)
    {
        try {
            $validated = $request->validate([
                'key'   => ['required', Rule::in([
                    'notification_email_new_post_created',
                    'notification_email_new_sub',
                    'notification_email_new_message',
                    'notification_email_expiring_subs',
                    'notification_email_renewals',
                    'notification_email_new_tip',
                    'notification_email_new_comment',
                    'geoblocked_countries',
                    'notification_email_new_ppv_unlock',
                    'notification_email_creator_went_live',
                    'notification_push_enabled',
                    'notification_toast_enabled',
                    'timezone',
                ])],
                'value' => ['nullable'],
            ]);
            // Empty returns the account to the site timezone.
            if ($validated['key'] === 'timezone') {
                $request->validate(['value' => ['nullable', 'timezone']]);
            }

            $user = $request->user();

            $settings = is_array($user->settings)
                ? $user->settings
                : (array) json_decode($user->settings ?? '[]', true);

            $value = $validated['value'];

            if ($validated['key'] === 'notification_push_enabled') {
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
            }

            $settings[$validated['key']] = $value;
            if ($validated['key'] === 'timezone' && !$value) {
                unset($settings['timezone']);
            }

            $user->forceFill([
                'settings' => $settings,
            ])->save();

            return response()->json([
                'success' => true,
                'message' => __('Settings saved'),
            ]);
        } catch (\Exception $exception) {
            return response()->json([
                'success' => false,
                'message' => __('Settings not saved'),
                'error'   => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Method used for uploading ID check files.
     *
     * @param VerifyProfileAssetsRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function verifyUpload(VerifyProfileAssetsRequest $request)
    {
        abort_unless(GenericHelperServiceProvider::areIdentityChecksEnabled(), 403, __('ID checks are disabled.'));

        $file = $request->file('file');
        try {
            $attachment = AttachmentServiceProvider::createAttachment($file, 'users/verifications');
            if ($request->session()->get('verifyAssets')) {
                $data = json_decode($request->session()->get('verifyAssets'));
                $data[] = $attachment->filename;
                session(['verifyAssets' => json_encode($data)]);
            } else {
                $data = [$attachment->filename];
                session(['verifyAssets' => json_encode($data)]);
            }
        } catch (\Exception $exception) {
            return response()->json(['success' => false, 'errors' => [$exception->getMessage()]], 500);
        }
        return response()->json([
            'success' => true,
            'attachmentID' => $attachment->id,
            'path' => Storage::url($attachment->filename),
            'type' => AttachmentServiceProvider::getAttachmentType($attachment->type),
            'thumbnail' => AttachmentServiceProvider::getThumbnailPathForAttachmentByResolution($attachment, 150, 150),
        ]);
    }

    /**
     * Delete ID checks assets.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function deleteVerifyAsset(Request $request)
    {
        try {
            // Get the asset source from the request
            $assetSrc = $request->get('assetSrc'); // This is the attachment ID

            // Retrieve the 'verifyAssets' session data
            $data = $request->session()->get('verifyAssets');

            if (is_string($data)) {
                $data = json_decode($data, true);
            }

            if (!is_array($data)) {
                return response()->json([
                    'success' => false,
                    'errors' => ['file' => 'Session data is invalid.'],
                ]);
            }

            // Initialize variables
            $foundPath = null;
            $newData = [];

            // Iterate over the session data to find the asset
            foreach ($data as $path) {
                // Use strpos to check if $assetSrc is part of $path
                if (strpos($path, $assetSrc) !== false) {
                    // Found the asset
                    $foundPath = $path;
                    // Skip adding it to newData to remove it
                    continue;
                }
                $newData[] = $path;
            }

            if ($foundPath === null) {
                // Asset not found
                return response()->json([
                    'success' => false,
                    'errors' => ['file' => 'Asset not found in session data.'],
                ]);
            }

            // Update the session data
            $request->session()->put('verifyAssets', json_encode($newData));

            // Delete the Attachment record using the ID
            $file = Attachment::where('user_id', Auth::id())
                ->where('id', $assetSrc)
                ->first();

            if ($file) {
                $file->delete();
            }

            return response()->json(['success' => true]);
        } catch (\Exception $exception) {
            return response()->json([
                'success' => false,
                'errors' => ['file' => $exception->getMessage()],
            ]);
        }
    }

    /**
     * Send ID check to admin for approval.
     * TODO: Fix the bug when session-ed assets would get hidden | maybe draft them.
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function saveVerifyRequest(Request $request)
    {
        abort_unless(GenericHelperServiceProvider::areIdentityChecksEnabled(), 403, __('ID checks are disabled.'));

        if (getSetting('compliance.enforce_tos_check_on_id_verify')){
            if (!$request->get('terms')) {
                return back()->with('error', __('Please confirm the terms and conditions checkbox'));
            }
        }

        if (getSetting('compliance.enforce_media_agreement_on_id_verify')){
            if (!$request->get('media_checkbox')) {
                return back()->with('error', __('Please confirm the media agreement checkbox.'));
            }
        }

        if ($request->session()->get('verifyAssets')) {
            if (!Auth::user()->verification) {
                UserVerify::create([
                    'user_id' => Auth::user()->id,
                    'files' => $request->session()->get('verifyAssets'),
                ]);
            } else {
                Auth::user()->verification->update(
                    [
                        'user_id' => Auth::user()->id,
                        'files' => $request->session()->get('verifyAssets'),
                        'status' => 'pending',
                    ]
                );
            }

            // Sending out admin email
            $adminEmails = User::where('role_id', 1)->select(['email', 'name'])->get();
            foreach ($adminEmails as $user) {
                EmailsServiceProvider::sendGenericEmail(
                    [
                        'email' => $user->email,
                        'subject' => __('Action required | New identity check'),
                        'title' => __('Hello, :name,', ['name' => $user->name]),
                        'content' => __('There is a new identity check on :siteName that requires your attention.', ['siteName' => getSetting('site.name')]),
                        'button' => [
                            'text' => __('Go to admin'),
                            'url' => url()->route('filament.admin.pages.dashboard'),
                        ],
                    ]
                );
            }

            $request->session()->forget('verifyAssets');

            return back()->with('success', __('Request sent. You will be notified once your verification is processed.'));
        } else {
            return back()->with('error', __('Please attach photos with the front and back sides of your ID.'));
        }
    }

    public function releaseFormUpload(VerifyProfileAssetsRequest $request)
    {
        abort_unless($this->canUseReleaseForms(Auth::user()), 404);

        $file = $request->file('file');

        try {
            $attachment = AttachmentServiceProvider::createAttachment($file, 'users/release-forms');
            $data = $request->session()->get('releaseFormAssets');
            $data = is_string($data) ? json_decode($data, true) : [];
            $data = is_array($data) ? $data : [];
            $data[] = $attachment->filename;

            $request->session()->put('releaseFormAssets', json_encode($data));
        } catch (\Exception $exception) {
            return response()->json(['success' => false, 'errors' => [$exception->getMessage()]], 500);
        }

        return response()->json([
            'success' => true,
            'attachmentID' => $attachment->id,
            'path' => Storage::url($attachment->filename),
            'type' => AttachmentServiceProvider::getAttachmentType($attachment->type),
            'thumbnail' => AttachmentServiceProvider::getThumbnailPathForAttachmentByResolution($attachment, 150, 150),
        ]);
    }

    public function deleteReleaseFormAsset(Request $request)
    {
        abort_unless($this->canUseReleaseForms(Auth::user()), 404);

        try {
            $assetSrc = $request->get('assetSrc');
            $data = $request->session()->get('releaseFormAssets');
            $data = is_string($data) ? json_decode($data, true) : [];

            if (!is_array($data)) {
                return response()->json([
                    'success' => false,
                    'errors' => ['file' => 'Session data is invalid.'],
                ]);
            }

            $foundPath = null;
            $newData = [];

            foreach ($data as $path) {
                if (strpos($path, $assetSrc) !== false) {
                    $foundPath = $path;
                    continue;
                }

                $newData[] = $path;
            }

            if ($foundPath === null) {
                return response()->json([
                    'success' => false,
                    'errors' => ['file' => 'Asset not found in session data.'],
                ]);
            }

            $request->session()->put('releaseFormAssets', json_encode($newData));

            $file = Attachment::where('user_id', Auth::id())
                ->where('id', $assetSrc)
                ->first();

            if ($file) {
                $file->delete();
            }

            return response()->json(['success' => true]);
        } catch (\Exception $exception) {
            return response()->json([
                'success' => false,
                'errors' => ['file' => $exception->getMessage()],
            ]);
        }
    }

    public function saveReleaseForm(Request $request)
    {
        abort_unless($this->canUseReleaseForms(Auth::user()), 404);

        $request->validate([
            'title' => ['nullable', 'string', 'max:191'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $files = $request->session()->get('releaseFormAssets');
        $files = is_string($files) ? json_decode($files, true) : [];

        if (!is_array($files) || empty(array_filter($files))) {
            return back()->withInput()->withErrors(['files' => __('Please attach at least one release form file.')]);
        }

        ReleaseForm::create([
            'user_id' => Auth::id(),
            'title' => $request->get('title'),
            'notes' => $request->get('notes'),
            'files' => array_values(array_filter($files)),
            'status' => ReleaseForm::PENDING_STATUS,
        ]);

        $adminEmails = User::where('role_id', 1)->select(['email', 'name'])->get();
        foreach ($adminEmails as $user) {
            EmailsServiceProvider::sendGenericEmail(
                [
                    'email' => $user->email,
                    'subject' => __('Action required | New release form'),
                    'title' => __('Hello, :name,', ['name' => $user->name]),
                    'content' => __('There is a new release form on :siteName that requires your attention.', ['siteName' => getSetting('site.name')]),
                    'button' => [
                        'text' => __('Go to admin'),
                        'url' => url()->route('filament.admin.pages.dashboard'),
                    ],
                ]
            );
        }

        $request->session()->forget('releaseFormAssets');

        return back()->with('success', __('Release form submitted. You will be notified once it is reviewed.'));
    }

    public function deleteReleaseForm(ReleaseForm $releaseForm)
    {
        abort_unless($this->canUseReleaseForms(Auth::user()), 404);
        abort_unless((int) $releaseForm->user_id === (int) Auth::id(), 403);

        $releaseForm->delete();

        return back()->with('success', __('Release form deleted.'));
    }

    public static function getCountries() {
        try {
            $countries = Country::all();
            return response()->json(['success' => true, 'data' => $countries]);
        } catch (\Exception $exception) {
            return response()->json(['success' => false, 'message' => __('Could not fetch countries list.'), 'error' => $exception->getMessage()]);
        }
    }

    protected function checkReferralAccess() {
        $user = Auth::user();
        if(!getSetting('payments.referrals_enabled')){
            unset($this->availableSettings['referrals']);
        }
        if(getSetting('payments.referrals_disable_for_non_verified') && ($user->role_id !== 1)){
            if(!GenericHelperServiceProvider::isUserVerified($user)){
                unset($this->availableSettings['referrals']);
            }
        }
    }

    /**
     * Custom method for saving user tax information.
     *
     * @param AddUserTaxesRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function addUserTaxInformation(AddUserTaxesRequest $request)
    {
        $user = Auth::user();
        $existingUserTax = UserTax::query()->where('user_id', $user->id)->orderBy('id', 'desc')->first();
        if($existingUserTax) {
            $existingUserTax->update([
                'legal_name' => $request->get('legalName'),
                'primary_address' => $request->get('primaryAddress'),
                'issuing_country_id' => $request->get('issuingCountry'),
                'tax_type' => $request->get('taxType'),
                'date_of_birth' => $request->get('dateOfBirth'),
                'tax_identification_number' => $request->get('taxIdentificationNumber'),
                'vat_number' => $request->get('vatNumber'),
            ]);
        } else {
            UserTax::create([
                'legal_name' => $request->get('legalName'),
                'primary_address' => $request->get('primaryAddress'),
                'issuing_country_id' => $request->get('issuingCountry'),
                'tax_type' => $request->get('taxType'),
                'date_of_birth' => $request->get('dateOfBirth'),
                'tax_identification_number' => $request->get('taxIdentificationNumber'),
                'vat_number' => $request->get('vatNumber'),
                'user_id' => $user->id,
            ]);
        }

        return back()->with('success', __('Tax information saved.'));
    }

    public function showPayoutAccount(UserPayoutAccount $payoutAccount)
    {
        abort_unless((int) $payoutAccount->user_id === (int) Auth::user()->id, 404);
        $payoutAccount->load('manualMethod');
        abort_unless($payoutAccount->manualMethod?->enabled && $payoutAccount->manualMethod->direction === ManualPaymentMethod::WITHDRAWAL, 422, __('This method is currently unavailable for withdrawals.'));

        return response()->json(['account' => $payoutAccount->only(['id', 'manual_method_id', 'label', 'is_default', 'account_details'])])
            ->header('Cache-Control', 'no-store, private');
    }

    public function savePayoutAccount(SaveUserPayoutAccountRequest $request)
    {
        $user = Auth::user();
        $payoutAccountId = $request->input('payout_account_mode') === 'edit'
            ? $request->integer('payout_account_id') : null;

        $savedAccountId = DB::transaction(function () use ($request, $user, $payoutAccountId) {
            // Serialize account default changes for this user, including their first account.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $method = ManualPaymentMethod::findForDirection($request->integer('manual_method_id'), ManualPaymentMethod::WITHDRAWAL);
            $method = $method ? ManualPaymentMethod::query()->whereKey($method->id)->where('direction', ManualPaymentMethod::WITHDRAWAL)
                ->where('enabled', true)->lockForUpdate()->first() : null;
            $payoutAccount = $payoutAccountId
                ? UserPayoutAccount::query()->where('user_id', $user->id)->whereKey($payoutAccountId)->lockForUpdate()->first()
                : null;

            if ($payoutAccountId && !$payoutAccount) {
                throw ValidationException::withMessages(['payout_account_id' => __('The selected payout account could not be found.')]);
            }

            $data = ['label' => $request->input('label'), 'is_active' => true];
            if (!$method || ($payoutAccount && (int) $payoutAccount->manual_method_id !== (int) $method->id)) {
                throw ValidationException::withMessages(['manual_method_id' => __('Please select an available payout method matching this account.')]);
            }
            $data += [
                'manual_method_id' => $method->id,
                'account_details' => ManualPaymentFields::validate($method->account_fields ?? [], $request->input('account_details', []) ?? [], 'account_details'),
            ];

            if ($payoutAccount) {
                $payoutAccount->update($data);
            } else {
                $payoutAccount = UserPayoutAccount::create($data + ['user_id' => $user->id]);
            }

            $methodAccounts = UserPayoutAccount::query()->where('user_id', $user->id)
                ->where('manual_method_id', $method->id);
            $shouldBeDefault = $request->boolean('isDefault')
                || !(clone $methodAccounts)->where('id', '!=', $payoutAccount->id)->where('is_default', true)->where('is_active', true)->exists();
            if ($shouldBeDefault) {
                $methodAccounts->update(['is_default' => false]);
                $payoutAccount->update(['is_default' => true]);
            }
            return $payoutAccount->id;
        });

        if ($request->expectsJson()) {
            return $this->payoutAccountResponse($payoutAccountId ? __('Payout account updated.') : __('Payout account saved.'), $savedAccountId);
        }

        return redirect()->route('my.settings', ['type' => 'wallet', 'active' => 'withdraw'])
            ->with('success', $payoutAccountId ? __('Payout account updated.') : __('Payout account saved.'));
    }

    public function deletePayoutAccount(UserPayoutAccount $payoutAccount, ?Request $request = null)
    {
        $user = Auth::user();
        abort_unless((int) $payoutAccount->user_id === (int) $user->id, 404);

        DB::transaction(function () use ($user, $payoutAccount) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $account = UserPayoutAccount::query()->where('user_id', $user->id)->whereKey($payoutAccount->id)->lockForUpdate()->first();
            abort_unless($account !== null, 404);
            $wasDefault = $account->is_default;
            $methodId = $account->manual_method_id;
            $account->delete();
            if ($wasDefault) {
                $replacement = UserPayoutAccount::query()->where('user_id', $user->id)->where('is_active', true);
                $replacement->where('manual_method_id', $methodId);
                $replacement->latest('id')->first()?->update(['is_default' => true]);
            }
        });

        if ($request?->expectsJson()) {
            return $this->payoutAccountResponse(__('Payout account deleted.'));
        }

        return redirect()->route('my.settings', ['type' => 'wallet', 'active' => 'withdraw'])
            ->with('success', __('Payout account deleted.'));
    }

    private function payoutAccountResponse(string $message, ?int $savedAccountId = null)
    {
        $accounts = UserPayoutAccount::query()->where('user_id', Auth::user()->id)
            ->with('manualMethod')->orderByDesc('is_default')->latest('id')->get();

        return response()->json([
            'message' => $message,
            'saved_account_id' => $savedAccountId,
            'accounts_html' => view('elements.settings.settings-wallet-withdrawal.payout-account-list', ['payoutAccounts' => $accounts])->render(),
            'accounts' => $accounts->where('is_active', true)->map(fn ($account) => [
                'id' => $account->id,
                'manual_method_id' => $account->manual_method_id,
                'label' => $account->display_label,
                'summary' => $account->masked_details,
                'is_default' => $account->is_default,
            ])->values(),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function buildConnectionsFromSocialLinks(array $socialLinks): array
    {
        // 1) Catalog from code
        $catalog = config('social_networks', []);

        // 2) Allowed keys from settings (empty => all defaults)
        $enabledKeys = getSetting('profiles.allowed_social_network_keys', []);
        if (empty($enabledKeys)) {
            $enabledKeys = array_keys($catalog);
        }

        // 3) Allowed platforms (key => meta)
        $allowed = array_intersect_key($catalog, array_flip($enabledKeys));
        $allowedKeys = array_keys($allowed);

        $connections = [];
        $seenPlatforms = [];

        foreach ($socialLinks as $row) {
            $platform = trim((string)($row['platform'] ?? ''));
            $value = trim((string)($row['value'] ?? ''));

            if ($platform === '' && $value === '') {
                continue; // empty row
            }

            // Must have both
            if ($platform === '' || $value === '') {
                continue; // ignore partial rows (frontend tries to prevent these anyway)
            }

            // Must be allowed by admin settings
            if (!in_array($platform, $allowedKeys, true)) {
                continue;
            }

            // Prevent duplicates (take the first valid occurrence)
            if (isset($seenPlatforms[$platform])) {
                continue;
            }

            // Normalize URL: prepend https:// if missing
            if (!preg_match('#^https?://#i', $value)) {
                $value = 'https://'.$value;
            }

            // Validate URL
            if (!filter_var($value, FILTER_VALIDATE_URL)) {
                continue;
            }

            $seenPlatforms[$platform] = true;

            $connections[$platform] = [
                'url' => $value,
            ];
        }

        return $connections;
    }

    public function generateProfileAsset(Request $request, AiManager $aiManager, AiSupportService $aiSupport)
    {
        abort_unless(getSetting('ai.images_enabled'), 404);

        $type = $request->route('assetType');
        abort_unless(in_array($type, ['avatar', 'cover'], true), 404);
        $description = trim((string) (validator($request->all(), ['prompt' => ['nullable', 'string', 'max:500']])->validate()['prompt'] ?? ''));

        $user = $request->user();

        $locale = data_get($user, 'locale')
            ?? data_get($user, 'settings.locale')
            ?? app()->getLocale();

        app()->setLocale($locale);

        $siteName = getSetting('site.name');
        $promptKey = $type === 'avatar' ? 'ai.images.avatar' : 'ai.images.cover';

        // Left empty, the member's AI preferences shape the image, like text suggestions; a description is used as
        // written, inside the avatar or cover frame.
        $prompt = $description === ''
            ? $aiSupport->augmentImagePromptForUser(__($promptKey, ['siteName' => $siteName]), $user, $type)
            : __($promptKey.'_custom', ['description' => $description]);

        $size = $type === 'cover' ? '1792x1024' : '1024x1024';
        $provider = (string) getSetting('ai.image_provider');
        $model = (string) getSetting('ai.image_model');

        $aiSupport->logPrompt(
            'image',
            $provider,
            $model,
            $prompt,
            $user->id,
            ['assetType' => $type, 'size' => $size, 'described' => $description !== '']
        );

        try {
            $response = $aiManager->imageProvider($provider)->generateImage(
                new AiImageRequest(
                    prompt: $prompt,
                    model: $model,
                    size: $size,
                ),
                $user
            );
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $b64 = $response->base64;

        if (!$b64) {
            return response()->json([
                'success' => false,
                'message' => 'Image generation failed',
            ], 500);
        }

        $bytes = base64_decode($b64);

        try {
            // The result waits as a preview; the profile changes only when the member picks Use.
            $contents = app(ProfileAssetService::class)->encode($type, $bytes);
            $token = bin2hex(random_bytes(16));
            $this->forgetGeneratedProfileAssets($user, $type);
            Storage::disk('local')->put($this->generatedProfileAssetPath($user, $type, $token), $contents);

            return response()->json([
                'success' => true,
                'token' => $token,
                'preview' => 'data:image/jpeg;base64,'.base64_encode($contents),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function useGeneratedProfileAsset(Request $request)
    {
        abort_unless(getSetting('ai.images_enabled'), 404);

        $type = $request->route('assetType');
        abort_unless(in_array($type, ['avatar', 'cover'], true), 404);
        $token = (string) validator($request->all(), ['token' => ['required', 'string', 'regex:/^[a-f0-9]{32}$/']])->validate()['token'];

        $user = $request->user();
        $preview = Storage::disk('local');
        $path = $this->generatedProfileAssetPath($user, $type, $token);

        if (!$preview->exists($path)) {
            return response()->json([
                'success' => false,
                'message' => __('This preview is no longer available. Generate a new one.'),
            ], 422);
        }

        try {
            $filePath = 'users/'.$type.'/'.Uuid::uuid4()->getHex().'.jpg';
            app(ProfileAssetService::class)->replace($user, $type, (string) config('filesystems.defaultFilesystemDriver'), $filePath, (string) $preview->get($path));
            $this->forgetGeneratedProfileAssets($user, $type);

            return response()->json([
                'success' => true,
                'assetSrc' => $type === 'cover'
                    ? GenericHelperServiceProvider::getStorageCoverPath($filePath)
                    : GenericHelperServiceProvider::getStorageAvatarPath($filePath),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    // Unused previews live on the local disk, one per member and type: a newer preview or Use removes the older one.
    private function generatedProfileAssetPath(User $user, string $type, string $token): string
    {
        return 'ai-profile-assets/'.$user->id.'/'.$type.'-'.$token.'.jpg';
    }

    private function forgetGeneratedProfileAssets(User $user, string $type): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files('ai-profile-assets/'.$user->id) as $file) {
            if (str_starts_with(basename($file), $type.'-')) {
                $disk->delete($file);
            }
        }
    }

    public function spotifyIndex(Request $request)
    {
        // just reuse your existing settings renderer
        $request->route()->setParameter('type', 'spotify');
        return $this->index($request);
    }

    public function spotifyRedirect(Request $request, SpotifyService $spotify)
    {
        $state = Str::random(40);
        $request->session()->put('spotify_oauth_state', $state);

        return redirect()->away($spotify->authUrl($state));
    }

    public function spotifyCallback(Request $request, SpotifyService $spotify)
    {
        $state = (string)$request->get('state');
        $saved = (string)$request->session()->pull('spotify_oauth_state');

        if (!$saved || !hash_equals($saved, $state)) {
            return redirect()->route('my.settings', ['type' => 'profile'])
                ->with('error', __('Invalid Spotify state.'));
        }

        $code = (string)$request->get('code');
        if (!$code) {
            return redirect()->route('my.settings', ['type' => 'profile'])
                ->with('error', __('Spotify authorization failed.'));
        }

        $token = $spotify->exchangeCode($code);

        $acc = UserSpotifyAccount::firstOrCreate(['user_id' => Auth::id()]);
        $acc->access_token = $token['access_token'] ?? null;
        $acc->refresh_token = $token['refresh_token'] ?? $acc->refresh_token;
        $acc->expires_at = now()->addSeconds((int)($token['expires_in'] ?? 3600))->subSeconds(30);
        $acc->save();

        // Fetch profile
        $me = $spotify->apiGet($acc, '/me');
        $acc->spotify_id = $me['id'] ?? null;
        $acc->display_name = $me['display_name'] ?? null;
        $acc->avatar = data_get($me, 'images.0.url');
        $acc->save();

        // Snapshot top artists on connect
        $this->spotifyRefreshSnapshot($request, $spotify);

        return redirect()->route('my.settings', ['type' => 'profile'])
            ->with('success', __('Spotify connected.'));
    }

    public function spotifyDisconnect(Request $request)
    {
        UserSpotifyAccount::where('user_id', Auth::id())->delete();

        return response()->json(['success' => true, 'message' => __('Disconnected.')]);
    }

    public function spotifyRefreshSnapshot(Request $request, SpotifyService $spotify)
    {
        if (!getSetting('profiles.spotify_enabled')) {
            return response()->json(['success' => false, 'message' => __('Spotify is disabled')], 403);
        }

        $acc = UserSpotifyAccount::where('user_id', Auth::id())->firstOrFail();

        $want = (int) (getSetting('profiles.spotify_top_artists_limit') ?: 7);
        $want = max(1, min($want, 20));

        $ranges = getSetting('profiles.spotify_top_artists_ranges');
        $ranges = is_array($ranges) ? $ranges : [];

        $allowed = ['short_term', 'medium_term', 'long_term'];
        $ranges = array_values(array_intersect($ranges, $allowed));
        if (empty($ranges)) {
            $ranges = $allowed;
        }

        // Build a larger candidate pool, then randomize
        $pool = [];
        $seen = [];

        // how many pages to sample per range (1 = fast; 2 = more variety)
        $pagesPerRange = 2;
        $pageSize = 50; // Spotify max

        foreach ($ranges as $range) {
            for ($p = 0; $p < $pagesPerRange; $p++) {
                // random offset within the first 50-ish results
                // (Spotify top-items supports offset; max list length isn't exposed, but offset 0/20/30 works fine)
                $offsetCandidates = [0, 10, 20, 30];
                $offset = $offsetCandidates[array_rand($offsetCandidates)];

                $res = $spotify->apiGet($acc, '/me/top/artists', [
                    'limit' => $pageSize,
                    'offset' => $offset,
                    'time_range' => $range,
                ]);

                foreach (($res['items'] ?? []) as $a) {
                    $id = $a['id'] ?? null;
                    if (!$id || isset($seen[$id])) continue;

                    $seen[$id] = true;

                    $pool[] = [
                        'id' => $id,
                        'name' => $a['name'] ?? null,
                        'url' => data_get($a, 'external_urls.spotify'),
                        'image' => data_get($a, 'images.0.url'),
                    ];
                }
            }
        }

        // Randomize and pick $want
        if (!empty($pool)) {
            shuffle($pool);
        }
        $out = array_slice($pool, 0, $want);

        $acc->top_artists = $out;
        $acc->save();

        return response()->json(['success' => true, 'count' => count($out), 'data' => $out]);
    }

    public function spotifySearchTracks(Request $request, SpotifyService $spotify)
    {
        $q = trim((string)$request->get('q', ''));
        if ($q === '') {
            return response()->json(['success' => true, 'data' => []]);
        }

        $acc = UserSpotifyAccount::where('user_id', Auth::id())->firstOrFail();

        $res = $spotify->apiGet($acc, '/search', [
            'q' => $q,
            'type' => 'track',
            'limit' => 8,
        ]);

        $tracks = collect(data_get($res, 'tracks.items', []))->map(function ($t) {
            return [
                'id' => $t['id'] ?? null,
                'name' => $t['name'] ?? null,
                'artist' => data_get($t, 'artists.0.name'),
                'image' => data_get($t, 'album.images.0.url'),
                'url' => data_get($t, 'external_urls.spotify'),
            ];
        })->values()->all();

        return response()->json(['success' => true, 'data' => $tracks]);
    }

    public function spotifySetAnthem(Request $request, SpotifyService $spotify)
    {
        $request->validate([
            'track_id' => 'required|string',
        ]);

        $acc = UserSpotifyAccount::where('user_id', Auth::id())->firstOrFail();

        // validate track exists (optional but nice)
        $track = $spotify->apiGet($acc, '/tracks/'.$request->track_id);

        $acc->anthem_track_id = $track['id'] ?? $request->track_id;
        $acc->save();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $track['id'] ?? null,
                'name' => $track['name'] ?? null,
                'artist' => data_get($track, 'artists.0.name'),
                'image' => data_get($track, 'album.images.0.url'),
                'url' => data_get($track, 'external_urls.spotify'),
            ],
        ]);
    }
}
