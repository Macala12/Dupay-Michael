<?php

namespace App\Http\Controllers;

use App\Models\DepositFee;
use App\Models\ForeignAccount;
use App\Models\ForeignAccountRequest;
use App\Models\ForeignWallet;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BridgeClient;
use App\Services\BridgeDepositVerification;
use App\TraitsFolder\MailTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BridgeWebhookController extends Controller
{
    use MailTrait;

    public function receive(Request $request, BridgeClient $bridge)
    {
        $key = config('services.bridge.webhook_public_key');
        $header = $request->header('X-Webhook-Signature', '');
        if (!is_string($key) || !$key || !preg_match('/\At=(\d+),v0=([A-Za-z0-9+\/=]+)\z/D', $header, $matches)) {
            abort(401);
        }

        $timestamp = (int) $matches[1];
        if (abs((int) (microtime(true) * 1000) - $timestamp) > 600000) {
            abort(400);
        }

        $signature = base64_decode($matches[2], true);
        $publicKey = openssl_pkey_get_public(str_replace('\\n', "\n", $key));
        if ($signature === false || $publicKey === false) {
            abort(401);
        }

        // Bridge signs SHA256(SHA256(timestamp + '.' + raw body)). openssl_verify
        // applies the second SHA256 to the binary digest supplied here.
        $digest = hash('sha256', $matches[1] . '.' . $request->getContent(), true);
        if (openssl_verify($digest, $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
            abort(401);
        }

        $event = json_decode($request->getContent(), true);
        if (!is_array($event) || !is_string($event['event_id'] ?? null) || !is_string($event['event_type'] ?? null)) {
            abort(400);
        }

        $eventId = $event['event_id'];
        $eventType = $event['event_type'];
        $eventObject = is_array($event['event_object'] ?? null) ? $event['event_object'] : [];

        $inserted = DB::table('bridge_webhook_events')->insertOrIgnore([
            'event_id' => $eventId,
            'event_type' => $eventType,
            'object_id' => $event['event_object_id'] ?? ($eventObject['id'] ?? null),
            'deposit_id' => $eventObject['deposit_id'] ?? null,
            'payload' => json_encode($event, JSON_THROW_ON_ERROR),
            'processing_status' => 'received',
            'received_at' => now(),
        ]);

        if ($inserted === 0) {
            return response()->json(['received' => true, 'duplicate' => true]);
        }

        try {
            $status = $this->dispatchEvent($eventType, $eventObject, $bridge);
            DB::table('bridge_webhook_events')
                ->where('event_id', $eventId)
                ->update([
                    'processing_status' => $status,
                    'processed_at' => now(),
                ]);

            return response()->json(['received' => true, 'status' => $status]);
        } catch (\Throwable $e) {
            Log::error('Bridge webhook processing failed', [
                'event_id' => $eventId,
                'event_type' => $eventType,
                'error' => $e->getMessage(),
            ]);
            DB::table('bridge_webhook_events')
                ->where('event_id', $eventId)
                ->update([
                    'processing_status' => 'failed',
                    'processed_at' => now(),
                ]);

            return response()->json(['error' => 'Event processing failed'], 500);
        }
    }

    private function dispatchEvent(string $eventType, array $eventObject, BridgeClient $bridge): string
    {
        if (in_array($eventType, ['customer.created', 'customer.updated'], true)) {
            return $this->handleCustomerEvent($eventObject);
        }

        if (in_array($eventType, ['virtual_account.created', 'virtual_account.updated'], true)) {
            return $this->handleVirtualAccountEvent($eventObject);
        }

        if (in_array($eventType, ['virtual_account.activity.created', 'virtual_account.activity.updated'], true)) {
            return $this->handleVirtualAccountActivity($eventObject, $bridge);
        }

        return 'ignored';
    }

    private function handleCustomerEvent(array $customer): string
    {
        $customerId = $customer['id'] ?? null;
        $status = $customer['status'] ?? null;
        if (!is_string($customerId) || $customerId === '' || !is_string($status)) {
            return 'ignored';
        }

        ForeignAccountRequest::where('bridge_customer_id', $customerId)
            ->update(['bridge_customer_status' => $status]);

        return 'customer_synced';
    }

    private function handleVirtualAccountEvent(array $account): string
    {
        $accountId = $account['id'] ?? null;
        $customerId = $account['customer_id'] ?? null;
        if (!is_string($accountId) || $accountId === '' || !is_string($customerId) || $customerId === '') {
            return 'ignored';
        }

        $normalized = BridgeClient::normalizeDepositInstructions($account);
        $currency = $normalized['currency'];

        $accountRequest = ForeignAccountRequest::with('user.profile')
            ->where('bridge_customer_id', $customerId)
            ->whereRaw('UPPER(currency) = ?', [$currency])
            ->latest('id')
            ->first();

        if (!$accountRequest || !$accountRequest->user) {
            return 'request_not_found';
        }

        $wasApproved = $accountRequest->status === 'approved';
        $bridgeStatus = $account['status'] ?? 'pending';
        $isDeactivated = $bridgeStatus === 'deactivated';

        $accountRequest->update([
            'account_id' => $accountId,
            'account_number' => $normalized['account_number'] ?? $accountRequest->account_number,
            'bank_name' => $normalized['bank_name'] ?? $accountRequest->bank_name,
            'bridge_bank_routing_number' => $normalized['routing_number'] ?? $accountRequest->bridge_bank_routing_number,
            'status' => $normalized['activated'] ? 'approved' : ($isDeactivated ? 'rejected' : $accountRequest->status),
            'decline_reason' => $normalized['activated'] ? null : $accountRequest->decline_reason,
        ]);

        $foreignAccount = ForeignAccount::where('user_id', $accountRequest->user_id)
            ->where(function ($q) use ($accountId, $currency) {
                $q->where('account_id', $accountId)
                    ->orWhereRaw('UPPER(currency) = ?', [$currency]);
            })
            ->latest('id')
            ->first();

        $faAttributes = [
            'user_id' => $accountRequest->user_id,
            'account_id' => $accountId,
            'holder_id' => $customerId,
            'account_number' => $normalized['account_number'],
            'account_name' => $normalized['account_name'],
            'bank_name' => $normalized['bank_name'],
            'bank_code' => $normalized['bank_code'],
            'routing_number' => $normalized['routing_number'],
            'swift_code' => $normalized['swift_code'],
            'iban' => $normalized['iban'],
            'bank_address' => $normalized['bank_address'],
            'currency' => $currency,
            'status' => $normalized['activated'] ? 'active' : ($isDeactivated ? 'inactive' : 'pending'),
            'bank_data' => json_encode($account),
        ];

        if ($foreignAccount) {
            $foreignAccount->update($faAttributes);
        } else {
            $foreignAccount = ForeignAccount::create($faAttributes);
        }

        if ($normalized['activated'] && !$wasApproved && function_exists('getSiteSettings') && getSiteSettings('email_notify') == 'Yes') {
            $user = $accountRequest->user;
            $message = "We are pleased to inform you that your foreign account has been successfully created.\n\n"
                . "Account Details:\n"
                . "Account Number: {$foreignAccount->account_number}\n"
                . "Bank Name: {$foreignAccount->bank_name}\n"
                . "Currency: {$foreignAccount->currency}\n\n"
                . "You can now start receiving payments directly into this account.\n\n"
                . "Thank you for choosing " . config('app.name') . ".";
            $this->sendMail($user->email, $user->profile->first_name ?? '', 'Your Foreign Account Has Been Successfully Created', $message);
        }

        return $normalized['activated'] ? 'account_activated' : 'account_updated';
    }

    private function handleVirtualAccountActivity(array $activity, BridgeClient $bridge): string
    {
        if (($activity['type'] ?? null) !== 'payment_processed') {
            return 'activity_not_settled';
        }

        $depositId = $activity['deposit_id'] ?? null;
        $virtualAccountId = $activity['virtual_account_id'] ?? null;
        $customerId = $activity['customer_id'] ?? null;

        if (!is_string($depositId) || !preg_match('/\A[a-zA-Z0-9_-]{6,128}\z/D', $depositId)
            || !is_string($virtualAccountId) || !is_string($customerId)) {
            return 'invalid_activity';
        }

        // Independently confirm settlement with Bridge's authenticated API
        // before modifying any Dupay wallet balance.
        $history = $bridge->virtualAccountHistory($customerId, $virtualAccountId, [
            'deposit_id' => $depositId,
        ]);

        $verified = BridgeDepositVerification::verifySettledDeposit($activity, $history);
        if (!$verified) {
            Log::warning('Bridge deposit could not be verified against API history', [
                'deposit_id' => $depositId,
                'virtual_account_id' => $virtualAccountId,
            ]);

            return 'unverified_deposit';
        }

        $foreignAccount = ForeignAccount::with('user.profile')
            ->where('account_id', $virtualAccountId)
            ->first();

        $currency = $verified['currency'];
        if (!$foreignAccount || !$foreignAccount->user
            || BridgeClient::normalizeCurrency((string) $foreignAccount->currency) !== $currency) {
            return 'foreign_account_not_found';
        }

        $user = $foreignAccount->user;
        $providerRef = 'bridge:deposit:' . $depositId;

        if (Transaction::where('paymentReference', $providerRef)->exists()) {
            return 'already_processed';
        }

        $amountPaid = $verified['amount'];
        [$fee, $amountToCredit] = $this->calculateDepositFee($currency, $amountPaid);

        $senderLabel = $verified['sender_name'] ? ' from ' . $verified['sender_name'] : '';
        $description = "Bridge {$currency} Deposit{$senderLabel}";
        $trx = strtoupper(Str::random(16));

        [$before, $after, $alreadyProcessed] = DB::transaction(function () use (
            $user,
            $foreignAccount,
            $currency,
            $amountToCredit,
            $amountPaid,
            $providerRef,
            $trx,
            $fee,
            $description
        ) {
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
            $lockedFA = ForeignAccount::where('id', $foreignAccount->id)->lockForUpdate()->first();

            if (Transaction::where('paymentReference', $providerRef)->exists()) {
                return [null, null, true];
            }

            if ($currency === 'USD') {
                $b = (float) ($lockedUser->usd_balance ?? 0);
                $a = $b + (float) $amountToCredit;
                $lockedUser->usd_balance = $a;
            } elseif ($currency === 'EUR') {
                $b = (float) ($lockedUser->eur_balance ?? 0);
                $a = $b + (float) $amountToCredit;
                $lockedUser->eur_balance = $a;
            } else {
                $wallet = ForeignWallet::where('user_id', $lockedUser->id)->lockForUpdate()->first();
                if ($wallet) {
                    $b = (float) ($wallet->gbp ?? 0);
                    $a = $b + (float) $amountToCredit;
                    $wallet->gbp = $a;
                    $wallet->save();
                } else {
                    $b = (float) ($lockedFA->balance ?? 0);
                    $a = $b + (float) $amountToCredit;
                }
            }
            $lockedUser->save();

            if ($lockedFA) {
                $lockedFA->balance = (float) $lockedFA->balance + (float) $amountPaid;
                $lockedFA->save();
            }

            $lockedUser->transaction()->create([
                'user_level_id' => $lockedUser->user_level_id,
                'wallet_id' => '1',
                'service' => 'Bridge',
                'service_type' => 'Wallet Funding',
                'description' => $description,
                'amount' => $amountPaid,
                'real_price' => $amountToCredit,
                'charge' => $fee,
                'phone_number' => $lockedUser->phone_number,
                'type' => 1,
                'initial_balance' => $b,
                'final_balance' => $a,
                'reference' => $trx,
                'paymentReference' => $providerRef,
                'status' => 'success',
                'currency' => $currency,
            ]);

            return [$b, $a, false];
        });

        if ($alreadyProcessed) {
            return 'already_processed';
        }

        $this->notifyDepositCredit($user, $foreignAccount, $currency, $amountPaid, $amountToCredit, $fee, $after, $description, $trx);

        return 'deposit_credited';
    }

    private function calculateDepositFee(string $currency, float $amountPaid): array
    {
        $feeRecord = DepositFee::where('currency', $currency)
            ->where('minimum_amount', '<=', $amountPaid)
            ->where(function ($query) use ($amountPaid) {
                $query->where('maximum_amount', '>=', $amountPaid)
                    ->orWhere('maximum_amount', 'unlimited')
                    ->orWhereNull('maximum_amount');
            })
            ->orderBy('minimum_amount', 'desc')
            ->first();

        if (!$feeRecord) {
            $feeRecord = DepositFee::where('currency', $currency)
                ->where(function ($query) {
                    $query->where('maximum_amount', 'unlimited')
                        ->orWhereNull('maximum_amount');
                })
                ->orderBy('minimum_amount', 'desc')
                ->first();
        }

        $fee = 0.0;
        if ($feeRecord) {
            if (($feeRecord->charge_type ?? 'percentage') === 'fixed') {
                $fee = (float) $feeRecord->fee;
            } else {
                $fee = ((float) $feeRecord->fee / 100) * $amountPaid;
            }
            if (isset($feeRecord->cap) && $feeRecord->cap > 0 && $fee > $feeRecord->cap) {
                $fee = (float) $feeRecord->cap;
            }
        }

        return [round($fee, 2), round(max(0, $amountPaid - $fee), 2)];
    }

    private function notifyDepositCredit(
        User $user,
        ForeignAccount $foreignAccount,
        string $currency,
        float $amountPaid,
        float $amountToCredit,
        float $fee,
        float $afterBalance,
        string $description,
        string $trx
    ): void {
        try {
            if (function_exists('getSiteSettings') && getSiteSettings('email_notify') == 'Yes') {
                $formattedDate = now()->format('d-M-Y h:i A');
                $formattedAmount = number_format($amountPaid, 2);
                $formattedBalance = number_format($afterBalance, 2);
                $accountName = strtoupper($foreignAccount->account_name ?? (($user->profile->first_name ?? '') . ' ' . ($user->profile->last_name ?? '')));
                $accountNumber = $foreignAccount->account_number ?? 'N/A';
                $maskedAccount = strlen($accountNumber) > 4
                    ? substr($accountNumber, 0, 1) . 'XX..' . substr($accountNumber, -2)
                    : $accountNumber;

                $message = "
                    <p>This is to inform you that a transaction has occurred on your <strong>Dupay {$currency} Account</strong> with the details below:</p>
                    <table style='width:100%; border-collapse: collapse; font-family: Arial, sans-serif; font-size: 14px;'>
                        <tr><td style='padding:8px; border:1px solid #ddd;'>Account Name</td><td style='padding:8px; border:1px solid #ddd;'><strong>{$accountName}</strong></td></tr>
                        <tr><td style='padding:8px; border:1px solid #ddd;'>Transaction Type</td><td style='padding:8px; border:1px solid #ddd;'>CREDIT ALERT</td></tr>
                        <tr><td style='padding:8px; border:1px solid #ddd;'>Amount Received</td><td style='padding:8px; border:1px solid #ddd;'>{$currency} {$formattedAmount}</td></tr>
                        <tr><td style='padding:8px; border:1px solid #ddd;'>Account Number</td><td style='padding:8px; border:1px solid #ddd;'>{$maskedAccount}</td></tr>
                        <tr><td style='padding:8px; border:1px solid #ddd;'>Transaction Narration</td><td style='padding:8px; border:1px solid #ddd;'>{$description}</td></tr>
                        <tr><td style='padding:8px; border:1px solid #ddd;'>Transaction Reference</td><td style='padding:8px; border:1px solid #ddd;'>{$trx}</td></tr>
                        <tr><td style='padding:8px; border:1px solid #ddd;'>Date and Time</td><td style='padding:8px; border:1px solid #ddd;'>{$formattedDate}</td></tr>
                        <tr><td style='padding:8px; border:1px solid #ddd;'>Available Balance</td><td style='padding:8px; border:1px solid #ddd;'><strong>{$currency} {$formattedBalance}</strong></td></tr>
                    </table>
                    <br><p>Thank you for choosing <strong>Dupay</strong>.</p>
                ";

                $this->sendMail($user->email, $user->profile->first_name ?? '', "{$currency} Account Credit Notification", $message);
            }

            if (function_exists('sendFcmNotification') && !empty($user->fcmToken)) {
                sendFcmNotification(
                    $user->fcmToken,
                    "{$currency} Account Credited",
                    "Your {$currency} account was credited with {$currency} " . number_format($amountToCredit, 2) . '.',
                    [
                        'type' => 'foreign_deposit',
                        'currency' => $currency,
                        'amount' => $amountToCredit,
                        'reference' => $trx,
                    ]
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Bridge deposit notification failed', ['error' => $e->getMessage()]);
        }
    }
}
