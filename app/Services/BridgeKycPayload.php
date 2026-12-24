<?php

namespace App\Services;

use App\Models\ForeignAccountRequest;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BridgeKycPayload
{
    public function build(ForeignAccountRequest $request, array $details): array
    {
        $user = $request->user;
        if (!$user || !$user->profile) {
            throw ValidationException::withMessages(['applicant' => 'Applicant profile is missing.']);
        }
        if (!trim((string) $user->profile->first_name) || !trim((string) $user->profile->last_name)) {
            throw ValidationException::withMessages(['applicant' => 'Applicant legal name is incomplete.']);
        }
        $type = $details['document_type'];
        $matches = fn ($stored) => $type === $stored || ($type === 'drivers_license' && $stored === 'drivers_licence');
        $source = $matches($request->document_type) ? $request->document :
            ($matches($request->document2_type) ? $request->document2 : null);
        if (!$source) {
            throw ValidationException::withMessages(['document_type' => 'No matching uploaded identity document exists.']);
        }
        $image = $this->image($source);
        $identity = [
            'type' => $type,
            'issuing_country' => strtolower($details['issuing_country']),
            'number' => $details['document_number'],
            'image_front' => $image,
        ];
        if (isset($details['document_back'])) {
            $identity['image_back'] = $this->encodeImage($details['document_back']->get());
        }
        $expiration = $matches($request->document_type) ? $request->document_expiry_date : $request->document2_expiry_date;
        if ($expiration) {
            $identity['expiration'] = $expiration;
        }

        $address = [
            'street_line_1' => $details['street_line_1'],
            'city' => $details['city'],
            'subdivision' => $details['subdivision'],
            'postal_code' => $details['postal_code'],
            'country' => strtoupper($details['country_code']),
        ];
        if (trim((string) $request->address_line2) !== '') {
            $address['street_line_2'] = trim($request->address_line2);
        }
        return [
            'type' => 'individual',
            'first_name' => trim($user->profile->first_name),
            'last_name' => trim($user->profile->last_name),
            'email' => $user->email,
            'phone' => $details['phone'],
            'birth_date' => $details['birth_date'],
            'residential_address' => $address,
            'employment_status' => $details['employment_status'],
            'most_recent_occupation' => $details['most_recent_occupation'],
            'account_purpose' => $details['account_purpose'],
            'source_of_funds' => $details['source_of_funds'],
            'expected_monthly_payments_usd' => $details['expected_monthly_payments_usd'],
            'acting_as_intermediary' => $details['acting_as_intermediary'] === 'yes',
            'endorsements' => array_values(array_unique(['base', BridgeClient::requiredEndorsement($request->currency)])),
            'identifying_information' => [$identity],
        ];
    }

    private function image(string $path): string
    {
        $path = ltrim(parse_url($path, PHP_URL_PATH) ?: $path, '/');
        $path = preg_replace('#^storage/#', '', $path);
        if (!Storage::disk('public')->exists($path)) {
            throw ValidationException::withMessages(['document_type' => 'Identity document file is missing.']);
        }
        return $this->encodeImage(Storage::disk('public')->get($path));
    }

    private function encodeImage(string $bytes): string
    {
        if (strlen($bytes) > 5 * 1024 * 1024) {
            throw ValidationException::withMessages(['document_type' => 'Identity document exceeds 5 MB.']);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
            throw ValidationException::withMessages(['document_type' => 'Identity document must be a JPEG or PNG image.']);
        }
        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }
}
