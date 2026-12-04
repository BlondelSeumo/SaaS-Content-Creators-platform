<?php

namespace App\Services\Settings;

use App\Model\ReferralCodeUsage;
use App\Providers\GenericHelperServiceProvider;
use App\Providers\SettingsServiceProvider;

class ReferralPresenter
{
    /**
     * @param  array<int|string, float|int|string>  $earnings  Net earnings keyed by the referred user's id.
     */
    public function present(ReferralCodeUsage $referral, array $earnings): array
    {
        $user = $referral->usedBy;
        $earned = (float) ($earnings[$referral->used_by] ?? 0);

        return [
            'name' => $user->name ?? __('Unavailable user'),
            'handle' => $user?->username ? '@'.$user->username : null,
            'avatar' => $user?->avatar ?: GenericHelperServiceProvider::getStorageAvatarPath(null),
            'profileUrl' => $user ? route('profile', ['username' => $user->username]) : null,
            'joinedDate' => GenericHelperServiceProvider::userDate($referral->created_at)?->format('M j, Y'),
            'earnedLabel' => SettingsServiceProvider::getWebsiteFormattedAmount(number_format($earned, 2, '.', ',')),
            'earnedTone' => $earned > 0 ? 'positive' : 'muted',
        ];
    }
}
