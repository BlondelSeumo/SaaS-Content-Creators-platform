<?php

namespace App\Http\Controllers;

use App\Helpers\PaymentHelper;
use App\Model\Transaction;
use App\Services\Payments\VizzionPayPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class VizzionPayController extends Controller
{
    public function show(Request $request, Transaction $transaction)
    {
        $this->authorizePayment($request, $transaction);
        return response()->view('pages.payments.vizzionpay', [
            'transaction' => $transaction,
            'redirectUrl' => route('payment.vizzionpay.return', ['transaction' => $transaction->id]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request, Transaction $transaction): JsonResponse
    {
        $this->authorizePayment($request, $transaction);
        // This endpoint never contacts the provider, even on manual refresh.
        return response()->json([
            'status' => $transaction->status,
            'provider_status' => $transaction->vizzionpay_provider_status,
            'review_required' => (bool) $transaction->vizzionpay_review_required,
            'redirect_url' => $transaction->status === Transaction::APPROVED_STATUS
                ? route('payment.vizzionpay.return', ['transaction' => $transaction->id]) : null,
            // The buyer's own balance after an approved deposit, for the paid state; null otherwise.
            'balance' => $transaction->status === Transaction::APPROVED_STATUS && $transaction->type === Transaction::DEPOSIT_TYPE
                && $request->user()?->wallet ? 'R$ '.number_format((float) $request->user()->wallet->total, 2, ',', '.') : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function finish(Request $request, Transaction $transaction, PaymentHelper $payments)
    {
        $this->authorizePayment($request, $transaction);
        return $payments->redirectByTransaction($transaction);
    }

    public function webhook(Request $request, VizzionPayPayments $payments): JsonResponse
    {
        if (!$request->isJson() || strlen($request->getContent()) > 262144) {
            return response()->json(['received' => false], 422);
        }
        try {
            $payments->processWebhook($request->json()->all());
        } catch (HttpException $exception) {
            return response()->json(['received' => false], $exception->getStatusCode());
        } catch (Throwable $exception) {
            // Raw payloads and exceptions may contain payer details or callback tokens.
            return response()->json(['received' => false], 503);
        }
        return response()->json(['received' => true]);
    }

    private function authorizePayment(Request $request, Transaction $transaction): void
    {
        abort_unless($request->user()
            && (int) $request->user()->id === (int) $transaction->sender_user_id
            && $transaction->payment_provider === Transaction::VIZZIONPAY_PROVIDER, 404);
    }
}
