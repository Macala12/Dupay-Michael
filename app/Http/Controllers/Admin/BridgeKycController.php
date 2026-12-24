<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ForeignAccountRequest;
use App\Services\BridgeClient;
use App\Services\BridgeKycPayload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BridgeKycController extends Controller
{
    public function review($id, BridgeClient $bridge)
    {
        $accountRequest = ForeignAccountRequest::with('user.profile', 'user.walletVerification')->findOrFail($id);
        $customer = $accountRequest->bridge_customer_id ? $bridge->customer($accountRequest->bridge_customer_id) : null;
        return view('admin.foreign-accounts.bridge-kyc', compact('accountRequest', 'customer'));
    }

    public function submit(Request $request, $id, BridgeClient $bridge, BridgeKycPayload $builder)
    {
        $accountRequest = ForeignAccountRequest::with('user.profile')->findOrFail($id);
        abort_unless(in_array($accountRequest->status, ['pending', 'approved'], true) && BridgeClient::isSupportedCurrency($accountRequest->currency), 409);
        $data = Validator::make($request->all(), [
            'document_type' => ['required', Rule::in(['passport', 'national_id', 'drivers_license'])],
            'document_number' => 'required|string|min:4|max:100',
            'document_back' => 'required_if:document_type,national_id,drivers_license|nullable|image|mimes:jpg,jpeg,png|max:5120',
            'issuing_country' => 'required|regex:/^[A-Za-z]{3}$/',
            'birth_date' => 'required|date_format:Y-m-d|before:-18 years',
            'phone' => 'required|regex:/^\+[1-9][0-9]{7,14}$/',
            'street_line_1' => 'required|string|max:255',
            'city' => 'required|string|max:100',
            'subdivision' => 'required|string|max:100',
            'postal_code' => 'required|string|max:20',
            'country_code' => 'required|regex:/^[A-Za-z]{3}$/',
            'employment_status' => ['required', Rule::in(['employed', 'homemaker', 'retired', 'self_employed', 'student', 'unemployed'])],
            'most_recent_occupation' => 'required|regex:/^[A-Za-z0-9]{6}$/',
            'account_purpose' => ['required', Rule::in(['operating_a_company', 'personal_or_living_expenses', 'receive_salary', 'receive_payment_for_freelancing', 'purchase_goods_and_services', 'investment_purposes'])],
            'source_of_funds' => ['required', Rule::in(['company_funds', 'government_benefits', 'investments_loans', 'pension_retirement', 'salary', 'savings', 'gifts'])],
            'expected_monthly_payments_usd' => ['required', Rule::in(['0_4999', '5000_9999', '10000_49999', '50000_plus'])],
            'acting_as_intermediary' => 'required|in:yes,no',
            'documents_confirmed' => 'accepted',
            'correction_reason' => 'nullable|string|max:1000',
        ])->validate();
        $payload = $builder->build($accountRequest, $data);
        $payloadHash = hash_hmac('sha256', json_encode($payload), config('app.key'));
        $lock = Cache::lock('bridge-kyc-request-' . $accountRequest->id, 90);
        if (!$lock->get()) {
            return back()->withErrors(['kyc' => 'A KYC submission is already in progress.']);
        }
        try {
            $customer = $accountRequest->bridge_customer_id ? $bridge->customer($accountRequest->bridge_customer_id) : null;
            if (($customer['status'] ?? null) === 'rejected' && empty($data['correction_reason'])) {
                return back()->withErrors(['correction_reason' => 'Describe the corrected information before resubmitting a rejected customer.']);
            }
            if (($customer['status'] ?? null) !== 'rejected' && DB::table('bridge_kyc_audits')
                ->where('foreign_account_request_id', $id)->where('status', 'submitted')
                ->where('payload_hash', $payloadHash)->exists()) {
                return back()->withErrors(['kyc' => 'These details have already been submitted to Bridge. Check the current KYC status before retrying.']);
            }
            if (!$customer && !$accountRequest->bridge_agreement_id) {
                return back()->withErrors(['kyc' => 'The applicant must accept Bridge terms before initial submission.']);
            }
            if ($customer) {
                $result = $bridge->updateCustomer($accountRequest->bridge_customer_id, $payload);
            } else {
                $payload['signed_agreement_id'] = $accountRequest->bridge_agreement_id;
                $result = $bridge->createCustomer($payload, BridgeClient::customerIdempotencyKey($accountRequest->id, $accountRequest->bridge_agreement_id));
            }
            $accountRequest->update([
                'bridge_customer_id' => $result['id'],
                'bridge_customer_status' => $result['status'] ?? 'under_review',
            ]);
            $this->audit($accountRequest, $request, 'submitted', $data['correction_reason'] ?? null, $payloadHash);
            return redirect()->route('admin.foreign-accounts.show', $id)
                ->with('message', 'Bridge KYC submitted. Await Bridge approval before creating an account.')
                ->with('type', 'success');
        } catch (\Throwable $e) {
            $this->audit($accountRequest, $request, 'failed', $data['correction_reason'] ?? null, $payloadHash);
            Log::error('Bridge KYC submission failed', ['request_id' => $id, 'exception_class' => get_class($e)]);
            $safeReason = str_starts_with($e->getMessage(), 'Bridge customer') ? $e->getMessage() : 'Check the application details and try again.';
            return back()->withErrors(['kyc' => 'Bridge could not accept this KYC submission. ' . $safeReason]);
        } finally {
            $lock->release();
        }
    }

    private function audit(ForeignAccountRequest $accountRequest, Request $request, string $status, ?string $reason, string $payloadHash): void
    {
        DB::table('bridge_kyc_audits')->insert([
            'foreign_account_request_id' => $accountRequest->id,
            'bridge_customer_id' => $accountRequest->bridge_customer_id,
            'admin_id' => auth('admin')->id(),
            'status' => $status,
            'payload_hash' => $payloadHash,
            'correction_reason' => $reason,
            'ip_address' => $request->ip(),
            'request_id' => $request->header('X-Request-ID'),
            'created_at' => now(),
        ]);
    }
}
