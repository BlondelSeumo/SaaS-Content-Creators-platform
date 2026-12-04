<?php

namespace App\Http\Requests;

use App\Services\CreatorOfferService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserRatesSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * The Rates form: the monthly price, and for each bundle '' (not offered), 'keep' (the
     * saved price) or a percentage off the monthly price. CreatorOfferService checks the
     * resulting bundle prices against the same price range.
     */
    public static function getRules()
    {
        $bundleChoice = 'nullable|in:keep,'.implode(',', CreatorOfferService::BUNDLE_DISCOUNTS);

        return [
            'profile_access_price' => 'required|numeric|min:'.(getSetting('payments.minimum_subscription_price')).'|max:'.(getSetting('payments.maximum_subscription_price')),
            'bundle_discount_3' => $bundleChoice,
            'bundle_discount_6' => $bundleChoice,
            'bundle_discount_12' => $bundleChoice,
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return self::getRules();
    }
}
