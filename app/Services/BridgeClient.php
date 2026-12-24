<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class BridgeClient
{
    public static function customerIdempotencyKey($requestId, string $agreementId): string
    {
        return 'bridge-customer-' . $requestId . '-' . substr(hash('sha256', $agreementId), 0, 24);
    }

    private function request()
    {
        $key = config('services.bridge.api_key');
        if (!$key) {
            throw new RuntimeException('Bridge API key is not configured.');
        }

        return Http::baseUrl(rtrim((string) config('services.bridge.base_url', 'https://api.bridge.xyz/v0'), '/'))
            ->withHeaders(['Api-Key' => $key, 'Accept' => 'application/json'])
            ->timeout(20);
    }

    public static function normalizeCurrency(string $currency): string
    {
        $upper = strtoupper(trim($currency));

        return $upper === 'GPB' ? 'GBP' : $upper;
    }

    public static function isSupportedCurrency(string $currency): bool
    {
        $normalized = self::normalizeCurrency($currency);
        $supported = array_map('strtoupper', (array) config('services.bridge.supported_currencies', ['USD', 'EUR', 'GBP']));

        return in_array($normalized, $supported, true);
    }

    public static function requiredEndorsement(string $currency): string
    {
        return match (self::normalizeCurrency($currency)) {
            'EUR' => 'sepa',
            'GBP' => 'faster_payments',
            default => 'base',
        };
    }

    public static function canIssueAccount(array $customer, string $currency): bool
    {
        if (($customer['status'] ?? null) !== 'active') {
            return false;
        }
        $approved = [];
        foreach (($customer['endorsements'] ?? []) as $endorsement) {
            if (($endorsement['status'] ?? null) === 'approved') {
                $approved[] = $endorsement['name'] ?? null;
            }
        }
        return in_array('base', $approved, true)
            && in_array(self::requiredEndorsement($currency), $approved, true);
    }

    public function customer(string $id): array
    {
        $response = $this->request()->get('/customers/' . rawurlencode($id));
        if (!$response->successful()) {
            throw new RuntimeException('Bridge customer lookup failed (HTTP ' . $response->status() . ').', $response->status());
        }

        return $response->json();
    }

    public function termsLink(string $key): string
    {
        $response = $this->request()->withHeaders(['Idempotency-Key' => $key])
            ->post('/customers/tos_links', []);
        if (!$response->successful() || !$response->json('url')) {
            throw new RuntimeException('Bridge terms link could not be created (HTTP ' . $response->status() . ').');
        }

        return $response->json('url');
    }

    public function createCustomer(array $details, string $key): array
    {
        $response = $this->request()->withHeaders(['Idempotency-Key' => $key])
            ->post('/customers', $details);
        if (!$response->successful() || !$response->json('id')) {
            throw new RuntimeException('Bridge customer creation failed (HTTP ' . $response->status() . ').');
        }

        return $response->json();
    }

    public function updateCustomer(string $id, array $details): array
    {
        $response = $this->request()->put('/customers/' . rawurlencode($id), $details);
        if (!$response->successful() || !$response->json('id')) {
            throw new RuntimeException('Bridge customer update failed (HTTP ' . $response->status() . ').');
        }
        return $response->json();
    }

    public function kycLink(string $id, ?string $endorsement = null): string
    {
        $query = $endorsement ? ['endorsement' => $endorsement] : [];
        $response = $this->request()->get('/customers/' . rawurlencode($id) . '/kyc_link', $query);
        if (!$response->successful() || !$response->json('url')) {
            throw new RuntimeException('Bridge KYC link is unavailable (HTTP ' . $response->status() . ').');
        }

        return $response->json('url');
    }

    public function virtualAccounts(string $customerId): array
    {
        $response = $this->request()->get('/customers/' . rawurlencode($customerId) . '/virtual_accounts');
        if (!$response->successful()) {
            throw new RuntimeException('Bridge account lookup failed (HTTP ' . $response->status() . ').');
        }

        return $response->json();
    }

    public function virtualAccount(string $customerId, string $accountId): array
    {
        $response = $this->request()->get(
            '/customers/' . rawurlencode($customerId) . '/virtual_accounts/' . rawurlencode($accountId)
        );
        if (!$response->successful()) {
            throw new RuntimeException('Bridge account lookup failed (HTTP ' . $response->status() . ').');
        }

        return $response->json();
    }

    public function setVirtualAccountActive(string $customerId, string $accountId, bool $active, string $key): array
    {
        $action = $active ? 'reactivate' : 'deactivate';
        $response = $this->request()->withHeaders(['Idempotency-Key' => $key])->post(
            '/customers/' . rawurlencode($customerId) . '/virtual_accounts/' . rawurlencode($accountId) . '/' . $action,
            []
        );
        if (!$response->successful()) {
            throw new RuntimeException('Bridge account ' . $action . ' failed (HTTP ' . $response->status() . ').');
        }
        return $response->json();
    }

    public function createVirtualAccount(string $customerId, string $currency, string $idempotencyKey): array
    {
        $normalized = self::normalizeCurrency($currency);
        if (!self::isSupportedCurrency($normalized)) {
            throw new RuntimeException("Bridge does not support {$normalized} virtual accounts in this configuration.");
        }

        $walletId = config('services.bridge.wallet_id');
        $rail = config('services.bridge.wallet_rail');
        $destinationCurrency = match ($normalized) {
            'EUR' => config('services.bridge.eur_wallet_currency') ?: config('services.bridge.wallet_currency'),
            'GBP' => config('services.bridge.gbp_wallet_currency') ?: config('services.bridge.wallet_currency'),
            default => config('services.bridge.wallet_currency'),
        };

        if (!$walletId || !$rail || !$destinationCurrency) {
            throw new RuntimeException('Bridge treasury wallet destination is incomplete.');
        }

        $response = $this->request()->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/customers/' . rawurlencode($customerId) . '/virtual_accounts', [
                'source' => ['currency' => strtolower($normalized)],
                'destination' => [
                    'payment_rail' => $rail,
                    'currency' => strtolower((string) $destinationCurrency),
                    'bridge_wallet_id' => $walletId,
                ],
            ]);

        if (!$response->successful()) {
            throw new RuntimeException('Bridge account creation failed (HTTP ' . $response->status() . ').');
        }

        return $response->json();
    }

    public function createUsdVirtualAccount(string $customerId, string $idempotencyKey): array
    {
        return $this->createVirtualAccount($customerId, 'USD', $idempotencyKey);
    }

    public function deactivateVirtualAccount(string $customerId, string $accountId): array
    {
        $response = $this->request()->post(
            '/customers/' . rawurlencode($customerId) . '/virtual_accounts/' . rawurlencode($accountId) . '/deactivate',
            []
        );
        if (!$response->successful()) {
            throw new RuntimeException('Bridge account deactivation failed (HTTP ' . $response->status() . ').');
        }

        return $response->json();
    }

    public function reactivateVirtualAccount(string $customerId, string $accountId): array
    {
        $response = $this->request()->post(
            '/customers/' . rawurlencode($customerId) . '/virtual_accounts/' . rawurlencode($accountId) . '/reactivate',
            []
        );
        if (!$response->successful()) {
            throw new RuntimeException('Bridge account reactivation failed (HTTP ' . $response->status() . ').');
        }

        return $response->json();
    }

    public function virtualAccountHistory(string $customerId, string $accountId, array $query = []): array
    {
        $response = $this->request()->get(
            '/customers/' . rawurlencode($customerId) . '/virtual_accounts/' . rawurlencode($accountId) . '/history',
            $query
        );
        if (!$response->successful()) {
            throw new RuntimeException('Bridge virtual account history lookup failed (HTTP ' . $response->status() . ').');
        }

        return $response->json();
    }

    public function listExternalAccounts(string $customerId): array
    {
        $response = $this->request()->get('/customers/' . rawurlencode($customerId) . '/external_accounts');
        if (!$response->successful()) {
            throw new RuntimeException('Bridge external account lookup failed (HTTP ' . $response->status() . ').');
        }

        return $response->json();
    }

    public function createExternalAccount(string $customerId, array $payload, string $idempotencyKey): array
    {
        $response = $this->request()->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/customers/' . rawurlencode($customerId) . '/external_accounts', $payload);
        if (!$response->successful()) {
            throw new RuntimeException('Bridge external account creation failed (HTTP ' . $response->status() . ').');
        }

        return $response->json();
    }

    public function deleteExternalAccount(string $customerId, string $externalAccountId): array
    {
        $response = $this->request()->delete(
            '/customers/' . rawurlencode($customerId) . '/external_accounts/' . rawurlencode($externalAccountId)
        );
        if (!$response->successful()) {
            throw new RuntimeException('Bridge external account deletion failed (HTTP ' . $response->status() . ').');
        }

        return $response->json() ?? ['deleted' => true];
    }

    public function createTransfer(array $payload, string $idempotencyKey): array
    {
        $response = $this->request()->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/transfers', $payload);
        if (!$response->successful()) {
            throw new RuntimeException('Bridge transfer creation failed (HTTP ' . $response->status() . ').');
        }

        return $response->json();
    }

    public function transfer(string $transferId): array
    {
        $response = $this->request()->get('/transfers/' . rawurlencode($transferId));
        if (!$response->successful()) {
            throw new RuntimeException('Bridge transfer lookup failed (HTTP ' . $response->status() . ').');
        }

        return $response->json();
    }

    /**
     * Normalize Bridge source_deposit_instructions across USD (ACH/Wire),
     * EUR (SEPA IBAN/BIC), and GBP (FPS account_number/sort_code).
     */
    public static function normalizeDepositInstructions(array $account): array
    {
        $instructions = is_array($account['source_deposit_instructions'] ?? null)
            ? $account['source_deposit_instructions']
            : [];

        $currency = self::normalizeCurrency((string) ($instructions['currency'] ?? 'USD'));
        $iban = $instructions['iban'] ?? null;
        $bic = $instructions['bic'] ?? $instructions['swift_code'] ?? null;
        $sortCode = $instructions['sort_code'] ?? null;
        $routingNumber = $instructions['bank_routing_number'] ?? $sortCode ?? null;
        $accountNumber = $instructions['bank_account_number']
            ?? $instructions['account_number']
            ?? $iban
            ?? null;
        $accountName = $instructions['bank_beneficiary_name']
            ?? $instructions['account_holder_name']
            ?? null;
        $bankAddress = $instructions['bank_address'] ?? null;
        if (is_array($bankAddress)) {
            $bankAddress = implode(', ', array_filter($bankAddress));
        }

        $hasRequiredRails = match ($currency) {
            'EUR' => !empty($iban),
            'GBP' => !empty($accountNumber) && !empty($sortCode),
            default => !empty($accountNumber) && !empty($routingNumber),
        };

        $activated = ($account['status'] ?? null) === 'activated' && $hasRequiredRails;

        return [
            'currency' => $currency,
            'activated' => $activated,
            'account_number' => $accountNumber,
            'account_name' => $accountName,
            'bank_name' => $instructions['bank_name'] ?? null,
            'bank_code' => $sortCode ?? $bic,
            'routing_number' => $routingNumber,
            'swift_code' => $bic,
            'iban' => $iban,
            'bank_address' => $bankAddress,
            'deposit_message' => $instructions['deposit_message'] ?? null,
        ];
    }
}
