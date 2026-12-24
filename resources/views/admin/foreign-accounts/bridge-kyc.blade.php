@extends('admin.layouts.app')
@section('title', 'Bridge KYC Review')
@section('content')
<div class="layout-px-spacing"><div class="middle-content container-xxl p-0"><div class="statbox widget box box-shadow"><div class="widget-content widget-content-area">
<h2>Bridge KYC Review — {{ \App\Services\BridgeClient::normalizeCurrency((string) $accountRequest->currency) }} Request #{{ $accountRequest->id }}</h2>
<p>Applicant: {{ $accountRequest->user->profile->first_name ?? '' }} {{ $accountRequest->user->profile->last_name ?? '' }} ({{ $accountRequest->user->email ?? '' }})</p>
<p>Dupay request: {{ $accountRequest->status }} | Bridge KYC: {{ $customer['status'] ?? 'Not submitted' }}</p>
<p>Bridge endorsements: @foreach(($customer['endorsements'] ?? []) as $endorsement) {{ $endorsement['name'] ?? '' }} ({{ $endorsement['status'] ?? '' }}) @endforeach</p>
<p>Wallet DOB on file: {{ $accountRequest->user->walletVerification->date_of_birth ?? 'Missing' }}; phone on file: {{ $accountRequest->user->walletVerification->mobile_no ?? $accountRequest->user->phone_number }}</p>
<p>Address on request: {{ $accountRequest->address_line1 }}, {{ $accountRequest->city }}, {{ $accountRequest->state }}, {{ $accountRequest->country }} {{ $accountRequest->postal_code }}</p>
<p>Purpose: {{ $accountRequest->primary_purpose }}; employment: {{ $accountRequest->employment_status }}; funds: {{ $accountRequest->source_of_funds }}; monthly volume: {{ $accountRequest->expected_monthly_inflow }}</p>
@foreach(['document','document2'] as $field)
<p>{{ $field }}: {{ $accountRequest->{$field.'_type'} ?? 'Unknown type' }}
@if($accountRequest->$field)<a href="{{ asset($accountRequest->$field) }}" target="_blank" rel="noopener">Review uploaded file</a>
@if(preg_match('/\.(jpe?g|png)$/i', parse_url($accountRequest->$field, PHP_URL_PATH) ?: ''))<br><img src="{{ asset($accountRequest->$field) }}" alt="Applicant {{ $field }}" style="max-width:360px;max-height:240px;object-fit:contain" loading="lazy">@endif
@endif</p>
@endforeach
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<form method="POST" enctype="multipart/form-data" action="{{ route('admin.foreign-accounts.bridge.kyc.submit', $accountRequest->id) }}">@csrf
<div class="row">
@foreach(['document_number'=>'Document number','phone'=>'International phone (+country code)','birth_date'=>'Legal date of birth (YYYY-MM-DD)','street_line_1'=>'Residential street','city'=>'City','subdivision'=>'State / subdivision code','postal_code'=>'Postal code','country_code'=>'Country code (ISO alpha-3)','issuing_country'=>'Document issuing country (ISO alpha-3)'] as $field=>$label)
<div class="col-md-6 form-group"><label for="{{ $field }}">{{ $label }}</label><input class="form-control" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $field === 'birth_date' ? ($accountRequest->user->walletVerification->date_of_birth ?? '') : ($field === 'street_line_1' ? $accountRequest->address_line1 : ($accountRequest->$field ?? ''))) }}" required></div>
@endforeach
<div class="col-md-6 form-group"><label>Identity document type</label><select name="document_type" class="form-control" required><option value="">Select</option>@foreach(['passport','national_id','drivers_license'] as $type)<option value="{{ $type }}" @selected(old('document_type', $accountRequest->document_type)===$type)>{{ $type }}</option>@endforeach</select></div>
<div class="col-md-6 form-group"><label>Back of national ID or driver's licence (required for these types)</label><input type="file" name="document_back" accept="image/jpeg,image/png" class="form-control"></div>
@foreach(['employment_status'=>['employed','homemaker','retired','self_employed','student','unemployed'],'account_purpose'=>['operating_a_company','personal_or_living_expenses','receive_salary','receive_payment_for_freelancing','purchase_goods_and_services','investment_purposes'],'source_of_funds'=>['company_funds','government_benefits','investments_loans','pension_retirement','salary','savings','gifts']] as $field=>$options)
<div class="col-md-4 form-group"><label>{{ str_replace('_',' ',$field) }}</label><select name="{{ $field }}" class="form-control" required><option value="">Select</option>@foreach($options as $option)<option value="{{ $option }}" @selected(old($field, $accountRequest->$field ?? '')===$option)>{{ $option }}</option>@endforeach</select></div>
@endforeach
<div class="col-md-4 form-group"><label>Acting for another person?</label><select name="acting_as_intermediary" class="form-control" required><option value="">Select</option><option value="no">No</option><option value="yes">Yes</option></select></div>
<div class="col-md-4 form-group"><label>Expected monthly payments (USD)</label><select name="expected_monthly_payments_usd" class="form-control" required><option value="">Select USD range</option>@foreach(['0_4999'=>'$0–4,999','5000_9999'=>'$5,000–9,999','10000_49999'=>'$10,000–49,999','50000_plus'=>'$50,000+'] as $value=>$label)<option value="{{ $value }}" @selected(old('expected_monthly_payments_usd')===$value)>{{ $label }}</option>@endforeach</select></div>
<div class="col-md-4 form-group"><label>Bridge occupation code</label><input name="most_recent_occupation" value="{{ old('most_recent_occupation') }}" class="form-control" required><small>Use the code from <a href="https://apidocs.bridge.xyz/platform/customers/compliance/sof-eu-most-recent-occupation-list" target="_blank" rel="noopener">Bridge's occupation list</a>, after reviewing the applicant's stated occupation.</small></div>
</div>
@if(($customer['status'] ?? null)==='rejected')<div class="form-group"><label>What was corrected?</label><textarea class="form-control" name="correction_reason" required>{{ old('correction_reason') }}</textarea></div>@endif
<p><label><input type="checkbox" name="documents_confirmed" value="1" required> I checked these details against the applicant's documents.</label></p>
<button type="submit" class="btn btn-primary" onclick="return confirm('Submit this applicant information to Bridge?')">Submit KYC to Bridge</button>
</form></div></div></div></div>
@endsection
