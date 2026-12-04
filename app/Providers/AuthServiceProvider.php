<?php

namespace App\Providers;

use App\Model\UserCode;
use App\Model\UserDevice;
use App\Services\TwoFactorAuthenticationService;
use App\Model\User;
use Carbon\Carbon;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthServiceProvider extends ServiceProvider
{
    public const ALPHABET = '0123456789ACDEFGHKMNPQRTVWXY';

    // Identifies a browser for 2FA; renewed whenever the device is checked.
    public const DEVICE_COOKIE = 'trusted_device';
    public const DEVICE_COOKIE_DAYS = 365;

    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [

    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
    }

    /**
     * Function used to create an user
     * Used in the register function & installer process.
     * @param $data
     * @return mixed
     */
    public static function createUser($data)
    {
        $userData = [
            'name' => $data['name'],
            'email' => $data['email'],
            'username' => 'u'.time(),
            'password' => isset($data['password']) ? Hash::make($data['password']) : '',
            'role_id' => 2, // Default 'normal' user role
            'enable_2fa' => false,
        ];
        if (isset($data['email_verified_at'])) {
            $userData['email_verified_at'] = $data['email_verified_at'];
        }

        if (isset($data['auth_provider'])) {
            $userData['auth_provider'] = $data['auth_provider'];
        }
        if (isset($data['auth_provider_id'])) {
            $userData['auth_provider_id'] = $data['auth_provider_id'];
        }
        if (app(TwoFactorAuthenticationService::class)->enabledForNewUsers()) {
            $userData['enable_2fa'] = true;
        }
        if(getSetting('profiles.default_profile_type_on_register') == 'free'){
            $userData['paid_profile'] = 0;
        }

        if(getSetting('profiles.default_user_privacy_setting_on_register') && getSetting('profiles.default_user_privacy_setting_on_register') == 'private'){
            $userData['public_profile'] = false;
        }
        else{
            $userData['public_profile'] = true;
        }

        if(getSetting('profiles.default_profile_type_on_register') === 'open') {
            $userData['open_profile'] = true;
        }

        $userData = ProfileMonetizationServiceProvider::normalizeProfileFlagsForNewUser($userData);

        if(getSetting('payments.default_subscription_price')){
            $price = str_replace(',', '.', getSetting('payments.default_subscription_price'));
            $userData['profile_access_price'] = $price;
            $userData['profile_access_price_3_months'] = $price;
            $userData['profile_access_price_6_months'] = $price;
            $userData['profile_access_price_12_months'] = $price;
        }

        if(getSetting('profiles.record_users_last_ip_address')){
            $userData['last_ip'] = request()->ip();
        }

        if(getSetting('profiles.record_users_last_activity_time')) {
            $userData['last_active_at'] = Carbon::now();
        }

        try {
            $code = self::generateReferralCode(8);
            $userData['referral_code'] = $code;
        } catch (\Exception $exception){
        }

        $user = User::create($userData);

        if (isset($data['auth_provider']) && isset($data['auth_provider_id'])){
            $user->sendEmailVerificationNotification();
        }

        return $user;
    }

    /**
     * Function that generates new 2FA codes and emails them.
     */
    public static function generate2FACode()
    {
        try {
            $user = Auth::user();
            $code = random_int(100000, 999999);
            UserCode::updateOrCreate(
                ['user_id' => $user->id],
                ['code' => $code]
            );
            try{
                App::setLocale($user->settings['locale']);
            }
            catch (\Exception $e){
                App::setLocale('en');
            }
            EmailsServiceProvider::sendGenericEmail(
                [
                    'email' => $user->email,
                    'subject' => __('Verify your new device'),
                    'title' => __('Hello, :name,', ['name'=>$user->name]),
                    'content' => __('Your verification code is:').' '.$code,
                    'button' => [
                        'text' => __('Go to site'),
                        'url' => route('feed'),
                    ],
                ]
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * Identifies the current browser by its device cookie, so a new IP address
     * or a browser update is not a new device.
     * @return string
     */
    public static function generate2FaDeviceSignature() {
        return sha1(self::currentDeviceToken());
    }

    /**
     * Reads the browser's device token, issuing one on first use. Only its hash is saved.
     */
    protected static function currentDeviceToken(): string
    {
        $request = request();
        $token = $request->attributes->get(self::DEVICE_COOKIE);
        if (is_string($token)) {
            return $token;
        }

        $token = $request->cookie(self::DEVICE_COOKIE);
        if (!is_string($token) || strlen($token) !== 40) {
            $token = Str::random(40);
        }
        Cookie::queue(self::DEVICE_COOKIE, $token, 60 * 24 * self::DEVICE_COOKIE_DAYS);
        // The queued cookie is not readable until the next request.
        $request->attributes->set(self::DEVICE_COOKIE, $token);

        return $token;
    }

    /**
     * Devices trusted before v13.2 were recognised by IP address and browser.
     * One that still matches moves to this browser's cookie without a new code.
     */
    public static function adoptLegacyUserDevice(int $userID): bool
    {
        $device = UserDevice::query()
            ->where('user_id', $userID)
            ->where('signature', sha1(request()->ip().request()->header('User-Agent')))
            ->whereNotNull('verified_at')
            ->first();
        if (!$device) {
            return false;
        }

        $signature = self::generate2FaDeviceSignature();
        UserDevice::query()->where('user_id', $userID)->where('signature', $signature)->delete();
        $device->update(['signature' => $signature]);

        return true;
    }

    /**
     * Adds a new user device.
     * @param $userID
     * @param bool $verified
     * @return mixed
     */
    public static function addNewUserDevice($userID, $verified = false) {
        $signature = self::generate2FaDeviceSignature();
        if(!UserDevice::where('signature', $signature)->where('user_id', $userID)->first()) {
            $data = self::currentDeviceAttributes($userID, $signature);
            if ($verified) {
                $data['verified_at'] = Carbon::now();
            }
            return UserDevice::create($data);
        }
        return false;
    }

    /**
     * Marks the current device as verified, saving it first when it was never saved.
     */
    public static function verifyCurrentUserDevice(int $userID): UserDevice
    {
        $signature = self::generate2FaDeviceSignature();
        $device = UserDevice::query()->firstOrNew(
            ['user_id' => $userID, 'signature' => $signature],
            self::currentDeviceAttributes($userID, $signature)
        );
        $device->verified_at = Carbon::now();
        $device->save();

        return $device;
    }

    /**
     * @param int|string $userID
     * @return array{user_id: int|string, address: string|null, agent: string|null, signature: string}
     */
    protected static function currentDeviceAttributes($userID, string $signature): array
    {
        return [
            'user_id' => $userID,
            'address' => request()->ip(),
            'agent' => request()->header('User-Agent'),
            'signature' => $signature,
        ];
    }

    /**
     * Gets validated user devices.
     * @param $userID
     * @return mixed
     */
    public static function getUserDevices($userID) {
        return UserDevice::where('user_id', $userID)->where('verified_at', '<>', null)->select('signature')->pluck('signature')->toArray();
    }

    /**
     * @param $length
     * @return string
     * @throws \Exception
     */
    public static function generateReferralCode($length, $prefix = null) {
        $code = '';
        while (strlen($code) < $length || User::query()->where('referral_code', $code)->first() != null) {
            $code .= substr(self::ALPHABET, (random_int(1, 28) - 1), 1);
        }

        if (!empty($prefix)) {
            $code = $prefix.$code;
        }

        return $code;
    }
}
