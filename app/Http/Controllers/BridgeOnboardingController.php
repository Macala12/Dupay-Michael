<?php

namespace App\Http\Controllers;

use App\Models\ForeignAccountRequest;
use App\Services\BridgeClient;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BridgeOnboardingController extends Controller
{
    public function start(Request $request, ForeignAccountRequest $accountRequest, BridgeClient $bridge)
    {
        abort_unless(config('services.bridge.onboarding_enabled'), 404);
        $currency = BridgeClient::normalizeCurrency((string) $accountRequest->currency);
        abort_unless($request->hasValidSignature(false) && BridgeClient::isSupportedCurrency($currency), 403);
        abort_unless($accountRequest->status === 'pending', 409);

        $endorsement = BridgeClient::requiredEndorsement($currency);
        $kycEndorsement = $endorsement === 'base' ? null : $endorsement;

        // Reuse an existing Bridge customer ID for this user if they onboarded on another currency.
        if (!$accountRequest->bridge_customer_id) {
            $existing = ForeignAccountRequest::where('user_id', $accountRequest->user_id)
                ->whereNotNull('bridge_customer_id')
                ->latest('id')
                ->first();
            if ($existing) {
                $accountRequest->update([
                    'bridge_customer_id' => $existing->bridge_customer_id,
                    'bridge_customer_status' => $existing->bridge_customer_status,
                    'bridge_agreement_id' => $existing->bridge_agreement_id,
                ]);
            }
        }

        if ($accountRequest->bridge_customer_id) {
            return redirect()->away($bridge->kycLink($accountRequest->bridge_customer_id, $kycEndorsement));
        }

        // The same browser session must return from Bridge's hosted terms page.
        $request->session()->put('bridge_onboarding_request', $accountRequest->id);
        $url = $bridge->termsLink((string) Str::uuid());
        $separator = str_contains($url, '?') ? '&' : '?';

        return redirect()->away($url . $separator . 'redirect_uri=' . rawurlencode(route('bridge.onboarding.return')));
    }

    public function returned(Request $request, BridgeClient $bridge)
    {
        abort_unless(config('services.bridge.onboarding_enabled'), 404);
        $id = $request->session()->get('bridge_onboarding_request');
        $agreementId = $request->query('signed_agreement_id');
        abort_unless($id && is_string($agreementId) && preg_match('/\A[a-zA-Z0-9_-]{8,128}\z/D', $agreementId), 403);

        $accountRequest = ForeignAccountRequest::with('user.profile')->findOrFail($id);
        $currency = BridgeClient::normalizeCurrency((string) $accountRequest->currency);
        abort_unless($accountRequest->status === 'pending' && BridgeClient::isSupportedCurrency($currency), 409);

        if (!$accountRequest->bridge_customer_id) {
            $accountRequest->update(['bridge_agreement_id' => $agreementId]);
            $user = $accountRequest->user;
            $customer = $bridge->createCustomer([
                'type' => 'individual',
                'first_name' => $user->profile->first_name,
                'last_name' => $user->profile->last_name,
                'email' => $user->email,
                'signed_agreement_id' => $accountRequest->bridge_agreement_id,
            ], BridgeClient::customerIdempotencyKey($accountRequest->id, $accountRequest->bridge_agreement_id));
            $accountRequest->update([
                'bridge_customer_id' => $customer['id'],
                'bridge_customer_status' => $customer['status'] ?? 'not_started',
            ]);
        }

        $request->session()->forget('bridge_onboarding_request');
        $endorsement = BridgeClient::requiredEndorsement($currency);
        $kycEndorsement = $endorsement === 'base' ? null : $endorsement;

        return redirect()->away($bridge->kycLink($accountRequest->bridge_customer_id, $kycEndorsement));
    }

    public function status(Request $request, ForeignAccountRequest $accountRequest, BridgeClient $bridge)
    {
        abort_unless(config('services.bridge.onboarding_enabled'), 404);
        abort_unless($request->hasValidSignature() && $accountRequest->bridge_customer_id, 403);
        $customer = $bridge->customer($accountRequest->bridge_customer_id);
        $accountRequest->update(['bridge_customer_status' => $customer['status'] ?? 'unknown']);

        return response()->json(['status' => $accountRequest->bridge_customer_status]);
    }
}
