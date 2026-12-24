# Dupay – KYC + Physical Card fixes

Overwrite these files in your `public_html` (same paths). Then run one command.

## Files changed
- app/Models/Fintech/WalletVerificaiton.php
- app/Http/Controllers/Admin/VerificationController.php
- app/Models/User.php
- app/Http/Controllers/Api/V1/KYCVerificationController.php
- app/Http/Controllers/Api/V1/Telecom/PhysicalCardController.php
- database/migrations/2026_07_21_000001_add_physical_card_creation_fee_setting.php  (NEW)

## 1) KYC showing "Verified" even when rejected  — ROOT CAUSE FOUND
`WalletVerificaiton` cast `status` as **boolean**. Status 2 (Rejected) became
`true`, which read back as Verified everywhere. Changed the cast to integer so
0/1/2 are preserved.
- 0 = Pending, 1 = Approved/Verified, 2 = Rejected
- Admin table now shows Pending / Verified / Rejected correctly.
- User API `walletKYCDetails` now returns `kyc_status` (0/1/2) and
  `status_label` ("Pending"/"Approved"/"Rejected").
- Your DB values were already correct (2 was stored); no data repair needed.

## 2) Debit user on physical card request + admin-set amount
`PhysicalCardController@store` now debits the user, records a transaction, and
blocks the request if balance is too low. The amount is read from the
General/Basic Settings field **Physical Card Creation Fee**
(column_name: `physical_card_creation_fee`). The included migration adds that
field to the admin settings page if it is not already there (default 1000).

## 3) Duplicate check before StroWallet on activation
`PhysicalCardController@createCard` now has a final guard (Check 4): if the card
PAN already exists in `physical_cards` with a `card_id`, it is rejected BEFORE
any call to StroWallet — so a card is never created twice on the provider.

## Deploy
1. Upload/extract these files into `public_html` (overwrite existing).
2. Run:  `php artisan migrate`
   (or in cPanel Terminal from the project root)
3. Clear caches:  `php artisan optimize:clear`
4. Admin → Settings → set "Physical Card Creation Fee" to your amount.
