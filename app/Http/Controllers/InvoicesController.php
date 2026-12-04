<?php

namespace App\Http\Controllers;

use App\Model\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use JavaScript;

class InvoicesController extends Controller
{
    /**
     * Renders the transaction invoice.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index(Request $request)
    {
        $invoice = Invoice::query()->with('transaction')->find($request->route('id'));

        // An invoice belongs to the buyer of its payment. One whose payment is gone (a deleted
        // account) has no owner left, so only administrators can still open it.
        $viewer = Auth::user();
        $isBuyer = $invoice?->transaction && (int) $invoice->transaction->sender_user_id === (int) $viewer->id;
        abort_unless($invoice && ($isBuyer || (int) $viewer->role_id === 1), 404);

        JavaScript::put(['phpVar' => true, 'skipDefaultScrollInits' => true]);

        return view('pages.invoice', ['invoice' => $invoice]);
    }
}
