@extends('admin.layouts.app')
@section('style')
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/admin/src/plugins/src/table/datatable/datatables-2.css') }}">

    <link rel="stylesheet" type="text/css"
        href="{{ asset('assets/admin/src/plugins/css/light/table/datatable/dt-global_style-2.css') }}">
    <link rel="stylesheet" type="text/css"
        href="{{ asset('assets/admin/src/plugins/css/light/table/datatable/custom_dt_custom-2.css') }}">

    <link rel="stylesheet" type="text/css"
        href="{{ asset('assets/admin/src/plugins/css/dark/table/datatable/dt-global_style-2.css') }}">
    <link rel="stylesheet" type="text/css"
        href="{{ asset('assets/admin/src/plugins/css/dark/table/datatable/custom_dt_custom-2.css') }}">
@endsection
@section('title', $page_title)

@section('content')
@php
    // Requests created by older releases may contain a public URL while newer
    // requests store a disk-relative path. Normalize both forms for previews.
    $documentUrl = function ($value) {
        if (!$value) return null;
        $path = (string) $value;
        if (str_starts_with($path, '/storage/')) $path = substr($path, 9);
        if (str_starts_with($path, 'storage/')) $path = substr($path, 8);
        return \Illuminate\Support\Facades\Storage::disk('public')->url($path);
    };
@endphp
<div class="layout-px-spacing">
	<div class="middle-content container-xxl p-0">
		<!-- BREADCRUMB -->
		<div class="page-meta">
			<nav class="breadcrumb-style-one" aria-label="breadcrumb">
				<ol class="breadcrumb">
					<li class="breadcrumb-item"><a href="/">Home</a></li>
					<li class="breadcrumb-item active" aria-current="page">Foreign Account Request Details</li>
				</ol>
			</nav>
		</div>
		<!-- /BREADCRUMB -->
		<div class="row layout-spacing layout-top-spacing" id="cancel-row">
		    
			<div class="col-lg-12">
				<div class="statbox widget box box-shadow">
					<div class="widget-content widget-content-area">
					    <div class="container">
					        <br><br>
    						<h2>Request #{{ $request->id }}</h2>
    
                            <p><strong>User:</strong> {{ trim(($request->user->profile->first_name ?? '').' '.($request->user->profile->last_name ?? '')) ?: 'N/A' }}</p>

                            @php
                                $requestCurrency = \App\Services\BridgeClient::normalizeCurrency((string) $request->currency);
                            @endphp
                            <p><strong>Requested account:</strong> <span class="badge badge-{{ $requestCurrency === 'USD' ? 'primary' : ($requestCurrency === 'EUR' ? 'info' : 'secondary') }}">{{ $requestCurrency === 'USD' ? 'US Dollar (USD)' : ($requestCurrency === 'EUR' ? 'Euro (EUR)' : ($requestCurrency === 'GBP' ? 'British Pound (GBP)' : $requestCurrency)) }}</span></p>
                            <p><strong>BVN:</strong> {{ $request->bvn ?? 'N/A' }}</p>
                            
                            <p><strong>Address Line 1:</strong> {{ $request->address_line1 }}</p>
                            <p><strong>Address Line 2:</strong> {{ $request->address_line2 ?? 'N/A' }}</p>
                            <p><strong>City:</strong> {{ $request->city }}</p>
                            <p><strong>State:</strong> {{ $request->state }}</p>
                            <p><strong>Country:</strong> {{ $request->country }}</p>
                            <p><strong>Postal Code:</strong> {{ $request->postal_code }}</p>
                            
                            <p><strong>Employment Status:</strong> {{ $request->employment_status }}</p>
                            <p><strong>Occupation:</strong> {{ $request->occupation }}</p>
                            <p><strong>Primary Purpose:</strong> {{ $request->primary_purpose }}</p>
                            <p><strong>Source of Funds:</strong> {{ $request->source_of_funds }}</p>
                            <p><strong>Expected Monthly Inflow:</strong> {{ number_format($request->expected_monthly_inflow, 2) }}</p>
                            
                            <hr>
                            
                            {{-- Document 1 --}}
                            <p><strong>Document 1 Type:</strong> {{ $request->document_type ?? 'N/A' }}</p>
                            <p><strong>Document 1 Issue Date:</strong> {{ $request->document_issue_date ?? 'N/A' }}</p>
                            <p><strong>Document 1 Expiry Date:</strong> {{ $request->document_expiry_date ?? 'N/A' }}</p>
                            <p><strong>Document 1 File:</strong>
                                @if($request->document)
                                    @php
                                        $ext1 = pathinfo($request->document, PATHINFO_EXTENSION);
                                    @endphp
                                
                                    @if(in_array(strtolower($ext1), ['jpg', 'jpeg', 'png', 'gif']))
                                        <img 
                                            src="{{ $documentUrl($request->document) }}"
                                            alt="Document 1" 
                                            width="300"
                                            onerror="this.onerror=null;"
                                        ><br>
                                    @else
                                        <i class="fa fa-file-pdf text-danger"></i> File Uploaded<br>
                                    @endif
                                
                                    <a href="{{ $documentUrl($request->document) }}"
                                       class="btn btn-success btn-sm mt-1" 
                                       target="_blank"
                                       >
                                       View File
                                    </a>
                                @else
                                    N/A
                                @endif
                            </p>
                            
                            {{-- Document 2 --}}
                            <p><strong>Document 2 Type:</strong> {{ $request->document2_type ?? 'N/A' }}</p>
                            <p><strong>Document 2 Issue Date:</strong> {{ $request->document2_issue_date ?? 'N/A' }}</p>
                            <p><strong>Document 2 Expiry Date:</strong> {{ $request->document2_expiry_date ?? 'N/A' }}</p>
                            <p><strong>Document 2 File:</strong>
                                @if($request->document2)
                                    @php
                                        $ext2 = pathinfo($request->document2, PATHINFO_EXTENSION);
                                    @endphp
                                
                                    @if(in_array(strtolower($ext2), ['jpg', 'jpeg', 'png', 'gif']))
                                        <img 
                                            src="{{ $documentUrl($request->document2) }}"
                                            alt="Document 2" 
                                            width="300"
                                            onerror="this.onerror=null;"
                                        ><br>
                                    @else
                                        <i class="fa fa-file-pdf text-danger"></i> File Uploaded<br>
                                    @endif
                                
                                    <a href="{{ $documentUrl($request->document2) }}"
                                       class="btn btn-success btn-sm mt-1" 
                                       target="_blank"
                                       >
                                       View File
                                    </a>
                                @else
                                    N/A
                                @endif
                            </p>
                            
                            <hr>
                            
                            <p><strong>Status:</strong>
                                <span class="badge badge-{{ $request->status == 'pending' ? 'warning' : ($request->status == 'approved' ? 'success' : 'info') }}">
                                    {{ ucfirst($request->status) }}
                                </span>
                            </p>
                            
                            @if(config('services.bridge.enabled') || $request->bridge_customer_id)
                            @can('submit_bridge_kyc')
                            <p><a class="btn btn-primary" href="{{ route('admin.foreign-accounts.bridge.kyc.review', $request->id) }}">Review and Submit Bridge KYC</a></p>
                            @endcan
                            <p><strong>Provider:</strong> <span class="badge badge-primary">Bridge (bridge.xyz)</span></p>
                            <p><strong>Bridge Customer ID:</strong>
                                <span class="badge badge-{{ empty($request->bridge_customer_id) ? 'warning' : 'info' }}">
                                    {{ $request->bridge_customer_id ?: 'Pending Customer Onboarding' }}
                                </span>
                            </p>
                            <p><strong>Bridge KYC Status:</strong>
                                <span class="badge badge-{{ ($request->bridge_customer_status ?? '') === 'active' ? 'success' : 'warning' }}">
                                    {{ ucfirst($request->bridge_customer_status ?? 'Not Started') }}
                                </span>
                            </p>
                            @if($request->account_id)
                            <p><strong>Bridge Virtual Account ID:</strong> {{ $request->account_id }}</p>
                            @can('approve_foreign_account_requests')
                            <form action="{{ route('admin.foreign-accounts.bridge.status', $request->id) }}" method="POST" style="display:inline;">
                                @csrf
                                <input type="hidden" name="action" value="deactivate">
                                <button class="btn btn-warning" onclick="return confirm('Deactivate this Bridge account and stop new deposits?')">Deactivate Account</button>
                            </form>
                            <form action="{{ route('admin.foreign-accounts.bridge.status', $request->id) }}" method="POST" style="display:inline;">
                                @csrf
                                <input type="hidden" name="action" value="reactivate">
                                <button class="btn btn-success" onclick="return confirm('Reactivate this Bridge account?')">Reactivate Account</button>
                            </form>
                            @endcan
                            @endif
                            @if($request->account_number)
                            <p><strong>Account Number / IBAN:</strong> {{ $request->account_number }}</p>
                            @endif
                            @if($request->bridge_bank_routing_number)
                            <p><strong>Routing Number / Sort Code:</strong> {{ $request->bridge_bank_routing_number }}</p>
                            @endif
                            @if($request->bank_name)
                            <p><strong>Bank Name:</strong> {{ $request->bank_name }}</p>
                            @endif
                            @if(config('services.bridge.onboarding_enabled') && $request->status === 'pending')
                            <p><strong>Customer Onboarding Link:</strong>
                                <a href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('bridge.onboarding.start', now()->addDays(7), ['accountRequest' => $request->id], false) }}" target="_blank" class="btn btn-sm btn-outline-info">
                                    Open Bridge ToS / KYC Link
                                </a>
                            </p>
                            @endif
                            @else
                            <p><strong>Graph Person ID:</strong>
                                <span class="badge badge-{{ empty($request->user->graph_person_id) ? 'warning' : 'info' }}">
                                    {{ ucfirst($request->user->graph_person_id ?? 'Pending Approval') }}
                                </span>
                            </p>
                            @endif

                        
                            <hr>
                            @can('approve_foreign_account_requests')
                            <form action="{{ route('admin.foreign-accounts.approve', $request->id) }}" method="POST" style="display:inline;">
                                @csrf
                                <button class="btn btn-success">Approve and Create Account</button>
                            </form>
                            @endcan
                            
                            <form action="{{ route('admin.foreign-accounts.create.bank.account', $request->id) }}" method="POST" style="display:inline;">
                                @csrf
                                <button class="btn btn-primary">Create Bank Account</button>
                            </form>
                        
                            @can('decline_foreign_account_requests')
                            <button class="btn btn-danger" onclick="document.getElementById('declineForm').style.display='block'">Decline</button>
                            @endcan
                        
                            <div id="declineForm" style="display:none; margin-top:15px;">
                                <form action="{{ route('admin.foreign-accounts.decline', $request->id) }}" method="POST">
                                    @csrf
                                    <textarea name="reason" class="form-control" placeholder="Enter reason for decline" required></textarea>
                                    <button class="btn btn-danger mt-2">Submit Decline</button>
                                </form>
                            </div>
                            <br><br>
                        </div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
@endsection

@section('scripts')
    <script src="{{ asset('assets/admin/js/general.js') }}"></script>
    

@endsection
