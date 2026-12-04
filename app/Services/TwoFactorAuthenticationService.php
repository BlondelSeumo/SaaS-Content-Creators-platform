<?php

namespace App\Services;

use App\Model\User;
use App\Model\UserCode;
use App\Providers\AuthServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class TwoFactorAuthenticationService
{
    public const CODE_LIFETIME_MINUTES = 30;
    public const MODE_OFF = 'off';

    // Each user chooses; new accounts start without it.
    public const MODE_OPTIONAL = 'optional';

    // New accounts start with it; each user can turn it off.
    public const MODE_DEFAULT_ON = 'default_on';

    // Every account is verified on a new device; users cannot turn it off.
    public const MODE_REQUIRED = 'required';

    public function mode(): string
    {
        $mode = getSetting('security.two_factor_mode');

        return in_array($mode, [self::MODE_OPTIONAL, self::MODE_DEFAULT_ON, self::MODE_REQUIRED], true) ? $mode : self::MODE_OFF;
    }

    public function usersCanSwitch(): bool
    {
        return in_array($this->mode(), [self::MODE_OPTIONAL, self::MODE_DEFAULT_ON], true);
    }

    public function enabledForNewUsers(): bool
    {
        return in_array($this->mode(), [self::MODE_DEFAULT_ON, self::MODE_REQUIRED], true);
    }

    /**
     * Initializes the current login session's two-factor authentication state.
     */
    public function initialize(User $user): bool
    {
        $requiresTwoFactorAuthentication = $this->requiresVerification($user);

        if ($requiresTwoFactorAuthentication) {
            $this->generateVerificationCode();
            $this->addCurrentDevice($user);
        }

        $this->storeSessionRequirement($requiresTwoFactorAuthentication);

        return $requiresTwoFactorAuthentication;
    }

    /**
     * Accepts a code once and trusts the device that entered it. The device may
     * not be saved yet: login saves it, but the code page is also reached
     * without a new login (2FA turned on mid-session).
     */
    public function verifyCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $usedCodes = UserCode::query()
                ->where('user_id', $user->id)
                ->where('code', $code)
                ->where('updated_at', '>=', now()->subMinutes(self::CODE_LIFETIME_MINUTES))
                ->delete();

            if ($usedCodes === 0) {
                return false;
            }

            $this->trustCurrentDevice($user);

            return true;
        });
    }

    public function requiresVerification(User $user): bool
    {
        return $this->appliesTo($user) && !$this->isCurrentDeviceVerified($user);
    }

    protected function appliesTo(User $user): bool
    {
        return match ($this->mode()) {
            self::MODE_OFF => false,
            self::MODE_REQUIRED => true,
            default => (bool) $user->enable_2fa,
        };
    }

    protected function isCurrentDeviceVerified(User $user): bool
    {
        return in_array(
            AuthServiceProvider::generate2FaDeviceSignature(),
            AuthServiceProvider::getUserDevices($user->id),
            true
        ) || AuthServiceProvider::adoptLegacyUserDevice((int) $user->id);
    }

    protected function generateVerificationCode(): void
    {
        AuthServiceProvider::generate2FACode();
    }

    protected function addCurrentDevice(User $user): void
    {
        AuthServiceProvider::addNewUserDevice($user->id);
    }

    protected function trustCurrentDevice(User $user): void
    {
        AuthServiceProvider::verifyCurrentUserDevice((int) $user->id);
    }

    protected function storeSessionRequirement(bool $required): void
    {
        Session::put('force2fa', $required);
    }
}
