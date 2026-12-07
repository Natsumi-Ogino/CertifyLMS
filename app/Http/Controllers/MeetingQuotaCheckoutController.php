<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MeetingQuota\CreateCheckoutRequest;
use App\Models\MeetingPack;
use App\Models\Payment;
use App\UseCases\Payment\CancelCheckoutAction;
use App\UseCases\Payment\CreateCheckoutAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class MeetingQuotaCheckoutController extends Controller
{
    public function select(): View
    {
        return view('meeting-quota.checkout-select', [
            'plans' => MeetingPack::query()->published()->ordered()->get(),
        ]);
    }

    public function create(CreateCheckoutRequest $request, CreateCheckoutAction $action): RedirectResponse
    {
        try {
            $session = $action($request->user(), (string) $request->validated('meeting_pack_id'));

            return redirect()->away($session->url);
        } catch (Throwable) {
            return redirect()->route('meeting-quota.checkout.select')
                ->with('error', '決済画面を開始できませんでした。時間をおいて再度お試しください。');
        }
    }

    public function success(Request $request): View
    {
        $sessionId = $request->string('session_id')->toString();
        $payment = Payment::query()
            ->where('user_id', $request->user()->id)
            ->where('stripe_checkout_session_id', $sessionId)
            ->with('meetingPack')
            ->firstOrFail();

        return view('meeting-quota.success', ['payment' => $payment]);
    }

    public function cancel(Request $request, Payment $payment, CancelCheckoutAction $action): RedirectResponse
    {
        abort_unless($payment->user_id === $request->user()->id, 403);
        $action($payment);

        return redirect()->route('meeting-quota.checkout.select')
            ->with('error', '決済をキャンセルしました。面談回数は変更されていません。');
    }
}
