<?php

namespace App\Http\Controllers;

use App\Http\Requests\VerifyTwoFactorCodeRequest;
use App\Model\User;
use App\Model\UserCode;
use App\Model\UserDevice;
use App\Services\TwoFactorAuthenticationService;
use App\Providers\AuthServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Session;

class TwoFAController extends Controller
{
    /**
     * Returns the new device verification route.
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\Http\RedirectResponse|\Illuminate\View\View
     */
    public function index()
    {
        if (app(TwoFactorAuthenticationService::class)->requiresVerification(Auth::user())) {
            return view('pages.2fa-verify');
        }
        return redirect()->route('home');
    }

    /**
     * Handles 2Fa code submit.
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(VerifyTwoFactorCodeRequest $request, TwoFactorAuthenticationService $twoFactorAuthenticationService)
    {
        /** @var User $user */
        $user = Auth::user();

        if ($twoFactorAuthenticationService->verifyCode($user, (string) $request->validated('code'))) {
            Session::put('force2fa', false);
            return redirect()->route('home');
        }
        return back()->with('error', __('The code you entered is invalid.'));
    }

    /**
     * Resends the 2FA verification code.
     * @return \Illuminate\Http\RedirectResponse
     * @throws \Exception
     */
    public function resend()
    {
        $code = UserCode::where('user_id', Auth::user()->id)
            ->where('updated_at', '>=', now()->subMinutes(1))
            ->first();
        if($code){
            return back()->with('error', __('Please wait a minute before generating another 2FA code.'));
        }
        AuthServiceProvider::generate2FACode();
        return back()->with('success', __('We sent you a new code over your email address.'));
    }

    /**
     * Deletes the requested device, if found.
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function deleteDevice(Request $request) {
        try {
            $signature = $request->get('signature');
            UserDevice::where('user_id', Auth::user()->id)->where('signature', $signature)->delete();
            return response()->json(['success' => true, 'message' => __('Device deleted.')]);
        } catch (\Exception $exception) {
            return response()->json(['success' => false, 'errors' => [__('An internal error has occurred.')]]);
        }
    }
}
