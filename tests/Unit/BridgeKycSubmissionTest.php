<?php

namespace Tests\Unit;

use App\Models\ForeignAccountRequest;
use App\Models\Profile;
use App\Models\User;
use App\Services\BridgeClient;
use App\Services\BridgeKycPayload;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BridgeKycSubmissionTest extends TestCase
{
    private function details(): array
    {
        return [
            'document_type' => 'passport', 'document_number' => 'A12345678',
            'issuing_country' => 'nga', 'birth_date' => '1990-01-01',
            'phone' => '+2348012345678', 'street_line_1' => '12 Main Street',
            'city' => 'Lagos', 'subdivision' => 'LA', 'postal_code' => '100001',
            'country_code' => 'NGA', 'employment_status' => 'employed',
            'most_recent_occupation' => '123456',
            'account_purpose' => 'receive_salary', 'source_of_funds' => 'salary',
            'expected_monthly_payments_usd' => '5000_9999',
            'acting_as_intermediary' => 'no',
        ];
    }

    private function accountRequest(): ForeignAccountRequest
    {
        $user = new User(['email' => 'applicant@example.test']);
        $user->setRelation('profile', new Profile(['first_name' => 'Ada', 'last_name' => 'Okafor']));
        $request = new ForeignAccountRequest([
            'document_type' => 'passport', 'document' => '/storage/foreign_accounts/passport.png', 'currency' => 'USD',
        ]);
        $request->setRelation('user', $user);
        return $request;
    }

    public function test_payload_uses_reviewed_identity_and_bridge_usd_volume(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('foreign_accounts/passport.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lYQAAAAASUVORK5CYII='));
        $payload = (new BridgeKycPayload())->build($this->accountRequest(), $this->details());
        $this->assertSame('NGA', $payload['residential_address']['country']);
        $this->assertSame('5000_9999', $payload['expected_monthly_payments_usd']);
        $this->assertSame(['base'], $payload['endorsements']);
        $this->assertSame('A12345678', $payload['identifying_information'][0]['number']);
        $this->assertStringStartsWith('data:image/png;base64,', $payload['identifying_information'][0]['image_front']);
        $this->assertArrayNotHasKey('signed_agreement_id', $payload);
    }

    public function test_missing_matching_document_is_rejected(): void
    {
        Storage::fake('public');
        $details = $this->details();
        $details['document_type'] = 'national_id';
        $this->expectException(ValidationException::class);
        (new BridgeKycPayload())->build($this->accountRequest(), $details);
    }

    public function test_customer_update_uses_existing_id_and_reports_validation_status_without_body(): void
    {
        config(['services.bridge.api_key' => 'test-key', 'services.bridge.base_url' => 'https://api.bridge.xyz/v0']);
        Http::fake(['api.bridge.xyz/v0/customers/cust_existing' => Http::response(['id' => 'cust_existing', 'status' => 'under_review'], 200)]);
        $result = (new BridgeClient())->updateCustomer('cust_existing', ['first_name' => 'Ada']);
        $this->assertSame('cust_existing', $result['id']);
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request['first_name'] === 'Ada');
    }

    public function test_bridge_validation_failure_does_not_echo_identity_data(): void
    {
        config(['services.bridge.api_key' => 'test-key', 'services.bridge.base_url' => 'https://api.bridge.xyz/v0']);
        Http::fake(['api.bridge.xyz/v0/customers/cust_existing' => Http::response(['message' => 'Rejected A12345678'], 422)]);
        try {
            (new BridgeClient())->updateCustomer('cust_existing', ['first_name' => 'Ada']);
            $this->fail('Expected a Bridge validation error.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('HTTP 422', $e->getMessage());
            $this->assertStringNotContainsString('A12345678', $e->getMessage());
        }
    }

    public function test_account_issuance_requires_active_kyc_and_approved_endorsement(): void
    {
        $customer = ['status' => 'rejected', 'endorsements' => [['name' => 'base', 'status' => 'approved']]];
        $this->assertFalse(BridgeClient::canIssueAccount($customer, 'USD'));
        $customer['status'] = 'active';
        $this->assertTrue(BridgeClient::canIssueAccount($customer, 'USD'));
        $this->assertFalse(BridgeClient::canIssueAccount($customer, 'EUR'));
        $customer['endorsements'][] = ['name' => 'sepa', 'status' => 'pending'];
        $this->assertFalse(BridgeClient::canIssueAccount($customer, 'EUR'));
        $customer['endorsements'][1]['status'] = 'approved';
        $this->assertTrue(BridgeClient::canIssueAccount($customer, 'EUR'));
    }
}
