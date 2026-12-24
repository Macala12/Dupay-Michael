<?php

namespace App\Services;

final class BridgeDepositVerification
{
    /**
     * Independently verify a Bridge virtual_account.activity webhook event
     * against the authenticated Bridge virtual account history API response.
     *
     * Only settled `payment_processed` events with matching deposit_id,
     * virtual_account_id, customer_id, and positive numeric amount are accepted.
     *
     * @return array{amount: float, currency: string, deposit_id: string, tx_hash: ?string, sender_name: ?string}|null
     */
    public static function verifySettledDeposit(array $eventObject, array $historyResponse): ?array
    {
        $eventType = $eventObject['type'] ?? null;
        $depositId = $eventObject['deposit_id'] ?? null;
        $virtualAccountId = $eventObject['virtual_account_id'] ?? null;
        $customerId = $eventObject['customer_id'] ?? null;

        if ($eventType !== 'payment_processed'
            || !is_string($depositId) || $depositId === ''
            || !is_string($virtualAccountId) || $virtualAccountId === ''
            || !is_string($customerId) || $customerId === '') {
            return null;
        }

        $records = $historyResponse['data'] ?? $historyResponse;
        if (!is_array($records)) {
            return null;
        }

        $matchedProcessed = null;
        $matchedReceived = null;

        foreach ($records as $record) {
            if (!is_array($record)) {
                continue;
            }
            if (($record['deposit_id'] ?? null) !== $depositId) {
                continue;
            }
            if (($record['virtual_account_id'] ?? null) !== $virtualAccountId) {
                continue;
            }
            if (($record['customer_id'] ?? null) !== $customerId) {
                continue;
            }
            if (($record['type'] ?? null) === 'payment_processed') {
                $matchedProcessed = $record;
            } elseif (($record['type'] ?? null) === 'funds_received') {
                $matchedReceived = $record;
            }
        }

        if (!$matchedProcessed) {
            return null;
        }

        $rawAmount = $matchedProcessed['amount'] ?? null;
        $eventAmount = $eventObject['amount'] ?? null;
        if (!is_numeric($rawAmount) || !is_numeric($eventAmount)) {
            return null;
        }

        $verifiedAmount = round((float) $rawAmount, 2);
        $reportedAmount = round((float) $eventAmount, 2);

        if ($verifiedAmount <= 0 || abs($verifiedAmount - $reportedAmount) > 0.009) {
            return null;
        }

        // Source fiat currency comes from funds_received or source/currency field.
        $currency = $matchedReceived['currency']
            ?? $matchedProcessed['source']['currency']
            ?? $matchedProcessed['currency']
            ?? $eventObject['currency']
            ?? null;

        if (!is_string($currency) || $currency === '') {
            return null;
        }

        $normalizedCurrency = self::mapBridgeCurrencyToFiat($currency);
        if (!$normalizedCurrency) {
            return null;
        }

        $senderName = $matchedReceived['source']['sender_name']
            ?? $matchedProcessed['source']['sender_name']
            ?? $eventObject['source']['sender_name']
            ?? null;

        return [
            'amount' => $verifiedAmount,
            'currency' => $normalizedCurrency,
            'deposit_id' => $depositId,
            'tx_hash' => $matchedProcessed['destination_tx_hash'] ?? null,
            'sender_name' => is_string($senderName) ? $senderName : null,
        ];
    }

    /**
     * Map Bridge fiat or 1:1 fiat-backed stablecoin currency codes to Dupay wallet currency.
     */
    public static function mapBridgeCurrencyToFiat(string $currency): ?string
    {
        return match (strtolower(trim($currency))) {
            'usd', 'usdc', 'usdt', 'usdb', 'pyusd', 'dai' => 'USD',
            'eur', 'eurc' => 'EUR',
            'gbp', 'gpb' => 'GBP',
            default => null,
        };
    }
}
