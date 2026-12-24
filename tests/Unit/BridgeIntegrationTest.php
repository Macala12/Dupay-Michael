<?php

namespace Tests\Unit;

use App\Services\BridgeClient;
use App\Services\BridgeDepositVerification;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BridgeIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.bridge.enabled' => true,
            'services.bridge.onboarding_enabled' => true,
            'services.bridge.api_key' => 'test-bridge-api-key',
            'services.bridge.base_url' => 'https://api.bridge.xyz/v0',
            'services.bridge.wallet_id' => 'bw_test_treasury',
            'services.bridge.wallet_rail' => 'solana',
            'services.bridge.wallet_currency' => 'usdc',
            'services.bridge.eur_wallet_currency' => 'eurc',
            'services.bridge.gbp_wallet_currency' => 'usdc',
            'services.bridge.supported_currencies' => ['USD', 'EUR', 'GBP'],
        ]);
    }

    public function test_currency_normalization_and_endorsements(): void
    {
        $this->assertSame('USD', BridgeClient::normalizeCurrency('usd'));
        $this->assertSame('EUR', BridgeClient::normalizeCurrency('EUR'));
        $this->assertSame('GBP', BridgeClient::normalizeCurrency('gpb'));
        $this->assertSame('GBP', BridgeClient::normalizeCurrency('gbp'));

        $this->assertTrue(BridgeClient::isSupportedCurrency('USD'));
        $this->assertTrue(BridgeClient::isSupportedCurrency('EUR'));
        $this->assertTrue(BridgeClient::isSupportedCurrency('GPB'));
        $this->assertFalse(BridgeClient::isSupportedCurrency('NGN'));

        $this->assertSame('base', BridgeClient::requiredEndorsement('USD'));
        $this->assertSame('sepa', BridgeClient::requiredEndorsement('EUR'));
        $this->assertSame('faster_payments', BridgeClient::requiredEndorsement('GBP'));
    }

    public function test_normalize_deposit_instructions_for_usd_eur_and_gbp(): void
    {
        $usd = BridgeClient::normalizeDepositInstructions([
            'status' => 'activated',
            'source_deposit_instructions' => [
                'currency' => 'usd',
                'bank_account_number' => '1234567890',
                'bank_routing_number' => '021000021',
                'bank_name' => 'Lead Bank',
                'bank_beneficiary_name' => 'Jane Doe',
                'bank_address' => '1801 Main St, Kansas City, MO',
            ],
        ]);
        $this->assertTrue($usd['activated']);
        $this->assertSame('USD', $usd['currency']);
        $this->assertSame('1234567890', $usd['account_number']);
        $this->assertSame('021000021', $usd['routing_number']);

        $eur = BridgeClient::normalizeDepositInstructions([
            'status' => 'activated',
            'source_deposit_instructions' => [
                'currency' => 'eur',
                'iban' => 'IE57MODR99035505123456',
                'bic' => 'MODRIE22XXX',
                'bank_name' => 'Banking Circle S.A.',
                'bank_beneficiary_name' => 'Jane Doe',
            ],
        ]);
        $this->assertTrue($eur['activated']);
        $this->assertSame('EUR', $eur['currency']);
        $this->assertSame('IE57MODR99035505123456', $eur['iban']);
        $this->assertSame('IE57MODR99035505123456', $eur['account_number']);
        $this->assertSame('MODRIE22XXX', $eur['swift_code']);

        $gbp = BridgeClient::normalizeDepositInstructions([
            'status' => 'activated',
            'source_deposit_instructions' => [
                'currency' => 'gbp',
                'account_number' => '34567890',
                'sort_code' => '123456',
                'bank_name' => 'Banking Circle S.A.',
                'account_holder_name' => 'Jane Doe',
            ],
        ]);
        $this->assertTrue($gbp['activated']);
        $this->assertSame('GBP', $gbp['currency']);
        $this->assertSame('34567890', $gbp['account_number']);
        $this->assertSame('123456', $gbp['routing_number']);
        $this->assertSame('123456', $gbp['bank_code']);

        $pending = BridgeClient::normalizeDepositInstructions([
            'status' => 'pending',
            'source_deposit_instructions' => [
                'currency' => 'usd',
                'bank_account_number' => '1234567890',
                'bank_routing_number' => '021000021',
            ],
        ]);
        $this->assertFalse($pending['activated']);
    }

    public function test_bridge_deposit_verification_accepts_only_verified_settled_deposits(): void
    {
        $event = [
            'id' => 'act_1',
            'type' => 'payment_processed',
            'customer_id' => 'cust_123',
            'virtual_account_id' => 'va_456',
            'deposit_id' => 'dep_789012',
            'amount' => '250.50',
            'currency' => 'usdc',
            'destination_tx_hash' => '0xabc',
        ];

        $history = [
            'data' => [
                [
                    'id' => 'act_0',
                    'type' => 'funds_received',
                    'customer_id' => 'cust_123',
                    'virtual_account_id' => 'va_456',
                    'deposit_id' => 'dep_789012',
                    'amount' => '250.50',
                    'currency' => 'usd',
                    'source' => ['sender_name' => 'Acme Payroll'],
                ],
                $event,
            ],
        ];

        $verified = BridgeDepositVerification::verifySettledDeposit($event, $history);
        $this->assertNotNull($verified);
        $this->assertSame(250.5, $verified['amount']);
        $this->assertSame('USD', $verified['currency']);
        $this->assertSame('dep_789012', $verified['deposit_id']);
        $this->assertSame('Acme Payroll', $verified['sender_name']);

        // Reject unsettled funds_received event
        $unsettled = array_merge($event, ['type' => 'funds_received']);
        $this->assertNull(BridgeDepositVerification::verifySettledDeposit($unsettled, $history));

        // Reject tampered amount
        $tampered = array_merge($event, ['amount' => '999.00']);
        $this->assertNull(BridgeDepositVerification::verifySettledDeposit($tampered, $history));

        // Reject missing history match
        $this->assertNull(BridgeDepositVerification::verifySettledDeposit($event, ['data' => []]));
    }

    public function test_bridge_client_requests_match_v0_api_contract(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.bridge.xyz/v0/customers/tos_links' => Http::response(['url' => 'https://dashboard.bridge.xyz/tos/123'], 200),
            'api.bridge.xyz/v0/customers' => Http::response(['id' => 'cust_123', 'status' => 'not_started'], 201),
            'api.bridge.xyz/v0/customers/cust_123/kyc_link*' => Http::response(['url' => 'https://dashboard.bridge.xyz/kyc/123'], 200),
            'api.bridge.xyz/v0/customers/cust_123/virtual_accounts' => Http::response(['id' => 'va_eur_1', 'customer_id' => 'cust_123', 'status' => 'activated'], 201),
            'api.bridge.xyz/v0/customers/cust_123/virtual_accounts/va_eur_1/history*' => Http::response(['data' => [['deposit_id' => 'dep_1', 'type' => 'payment_processed']]], 200),
            'api.bridge.xyz/v0/customers/cust_123/external_accounts' => Http::response(['id' => 'ext_1'], 201),
            'api.bridge.xyz/v0/transfers' => Http::response(['id' => 'tr_1', 'state' => 'awaiting_funds'], 201),
        ]);

        $client = new BridgeClient();

        $this->assertSame('https://dashboard.bridge.xyz/tos/123', $client->termsLink('idem-1'));
        $customer = $client->createCustomer(['type' => 'individual', 'email' => 'a@b.com'], 'idem-2');
        $this->assertSame('cust_123', $customer['id']);
        $this->assertSame('https://dashboard.bridge.xyz/kyc/123', $client->kycLink('cust_123', 'sepa'));

        $va = $client->createVirtualAccount('cust_123', 'EUR', 'idem-3');
        $this->assertSame('va_eur_1', $va['id']);

        $history = $client->virtualAccountHistory('cust_123', 'va_eur_1', ['deposit_id' => 'dep_1']);
        $this->assertCount(1, $history['data']);

        $ext = $client->createExternalAccount('cust_123', ['currency' => 'usd'], 'idem-4');
        $this->assertSame('ext_1', $ext['id']);

        $transfer = $client->createTransfer(['amount' => '10.00', 'on_behalf_of' => 'cust_123'], 'idem-5');
        $this->assertSame('tr_1', $transfer['id']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.bridge.xyz/v0/customers/cust_123/virtual_accounts'
                && $request->header('Api-Key')[0] === 'test-bridge-api-key'
                && $request->header('Idempotency-Key')[0] === 'idem-3'
                && ($request['source']['currency'] ?? null) === 'eur'
                && ($request['destination']['currency'] ?? null) === 'eurc'
                && ($request['destination']['bridge_wallet_id'] ?? null) === 'bw_test_treasury';
        });
    }

    public function test_bridge_webhook_rejects_invalid_signature_and_stale_timestamp(): void
    {
        $cfgPath = tempnam(sys_get_temp_dir(), 'ossl');
        file_put_contents($cfgPath, "[req]\ndistinguished_name=dn\n[dn]\n");
        $res = openssl_pkey_new([
            'config' => $cfgPath,
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        @unlink($cfgPath);
        $this->assertNotFalse($res);
        $details = openssl_pkey_get_details($res);
        config(['services.bridge.webhook_public_key' => $details['key']]);

        $payload = json_encode([
            'event_id' => 'evt_1',
            'event_type' => 'customer.updated',
            'event_object' => ['id' => 'cust_123', 'status' => 'active'],
        ]);

        // 1. Missing signature -> 401
        $this->postJson('/bridge/webhook', ['event_id' => 'evt_1'])->assertStatus(401);

        // 2. Stale timestamp (> 10 minutes old) -> 400
        $staleTs = (string) ((int) (microtime(true) * 1000) - 700000);
        $staleDigest = hash('sha256', $staleTs . '.' . $payload, true);
        openssl_sign($staleDigest, $staleSig, $res, OPENSSL_ALGO_SHA256);
        $this->call(
            'POST',
            '/bridge/webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_WEBHOOK_SIGNATURE' => 't=' . $staleTs . ',v0=' . base64_encode($staleSig),
            ],
            $payload
        )->assertStatus(400);

        // 3. Tampered signature -> 401
        $freshTs = (string) (int) (microtime(true) * 1000);
        $this->call(
            'POST',
            '/bridge/webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_WEBHOOK_SIGNATURE' => 't=' . $freshTs . ',v0=' . base64_encode('invalid-sig'),
            ],
            $payload
        )->assertStatus(401);
    }
}
