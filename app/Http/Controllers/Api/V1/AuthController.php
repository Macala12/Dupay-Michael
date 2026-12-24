<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use App\Services\{UserSecurityService,LoginChallengeService};
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use App\Jobs\GeneralJob;
use App\Models\Profile;
use Illuminate\Support\Facades\Bus;
use Auth;
use App\TraitsFolder\MailTrait;
use FirebaseUserUpdate;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{

    use MailTrait;

    //get updated user information
    public function getUpdatedUserInformation(){
        $user = User::whereId(auth()->user()->id)->with('profile')->with('virtualAccount')->first();
        return response(['success' => true,  'message' => "updated information", 'stats' => getUSerStats($user), 'user' => $user]);
    }

    public function checkUser(Request $request){
        $exist['data'] = null;
        $exist['exists'] = false;
        $exist['type'] = null;
        if ($request->email) {
            if (\App\Rules\NotDisposableEmail::isDisposable(substr(strrchr($request->email, "@"), 1))) {
                return response(['success' => false, 'message' => 'Disposable or temporary email addresses are not allowed.'], 422);
            }
            $exist['exists'] = User::where('email', $request->email)->exists();
            $exist['type'] = 'email';
        }
        if ($request->phone_number) {
            $exist['exists'] = User::where('phone_number', $request->phone_number)->exists();
            $exist['type'] = 'phone_number';
        }
        if ($request->username) {
            $exist['exists'] = Profile::where('username', $request->username)->exists();
            $exist['type'] = 'username';
        }
        return response($exist);
    }
    
    
    public function register(Request $request)
    {
        // Check if registration is enabled
        if (getSiteSettings("user_reg") != "Yes") {
            return response([
                'success' => false,
                'message' => "Registration is currently deactivated. Please try later."
            ]);
        }
    
        $validator = Validator::make($request->all(), [
            'first_name'       => 'required|string|max:255',
            'last_name'        => 'required|string|max:255',
            'phone_number'     => 'required|digits:11|unique:users,phone_number',
            'username'         => 'required|alpha_dash|unique:profiles,username',
            'referral'         => 'nullable|string',
            'email'            => ['required', 'string', 'email', 'max:255', 'unique:users,email', new \App\Rules\NotDisposableEmail],
            'password'         => 'required|string|min:4|confirmed',
            'fcmToken'         => 'nullable|string',
    
            'bvn'              => 'required|digits:11',
            'other_names'      => 'nullable|string',
            'method'           => 'nullable|string|in:NIN,BVN',
            'gender'           => 'nullable|string|in:Male,Female',
            'date_of_birth'    => 'required|date',
            'mobile_no'        => 'required|string|max:15',
            'address'          => 'required|string',
            'city'             => 'required|string',
            'state'            => 'required|string',
            'zip_code'         => 'required|string|max:10',
            'house_number'     => 'nullable|string|max:50',
            'issued_country'   => 'nullable|string|max:100',
            'issued_date'      => 'nullable|date',
            'expiration_date'  => 'nullable|date',
    
            'id_image'         => 'required|image|mimes:jpeg,png,jpg|min:10|max:2048|dimensions:min_width=200,min_height=200',
            'user_photo'       => 'required|image|mimes:jpeg,png,jpg|min:10|max:2048|dimensions:min_width=200,min_height=200',
        ]);
    
        if ($validator->fails()) {
            return response([
                'success' => false,
                'message' => $validator->errors()->first()
            ]);
        }
    
        DB::beginTransaction();
    
        try {
    
            $data = $request->all();
    
            // Email verification status
            $email_verify = getSiteSettings("email_verify") == "Yes" ? "0" : "1";
    
            // Phone verification status
            $phone_verify = getSiteSettings("phone_verify") == "Yes" ? "0" : "1";
    
            $email_code = random_int(100000, 999999);
            $phone_code = random_int(1000, 9999);
    
            $email_time = Carbon::now()->addMinutes(5);
    
            // Auto convert phone number to international format
            if (getSiteSettings("auto_international_number") == "Yes") {
    
                if (substr($data["phone_number"], 0, 1) == "0") {
                    $data["phone_number"] = '+234' . substr($data["phone_number"], 1);
                }
            }
    
            /*
            |--------------------------------------------------------------------------
            | Upload Images
            |--------------------------------------------------------------------------
            */
    
            $idImagePath = null;
            $userPhotoPath = null;
    
            if ($request->hasFile('id_image')) {
                $idImagePath = $request->file('id_image')
                    ->store('uploads/kyc/id_images', 'public');
            }
    
            if ($request->hasFile('user_photo')) {
                $userPhotoPath = $request->file('user_photo')
                    ->store('uploads/kyc/user_photos', 'public');
            }
    
            /*
            |--------------------------------------------------------------------------
            | Create User
            |--------------------------------------------------------------------------
            */
    
            $user = User::create([
                'balance'         => getSiteSettings("default_wallet_amount"),
                'email'           => $data['email'],
                'phone_number'    => $data['phone_number'],
                'password'        => Hash::make($data['password']),
                'user_level_id'   => 1,
    
                'email_verify'    => $email_verify,
                'email_code'      => $email_code,
                'email_time'      => $email_time,
    
                'phone_verify'    => $phone_verify,
                'phone_code'      => $phone_code,
                'phone_time'      => $email_time,
    
                'referral'        => $request->referral,
            ]);
    
            /*
            |--------------------------------------------------------------------------
            | Create Access Token
            |--------------------------------------------------------------------------
            */
    
            $accessToken = $user->createToken('authToken');
    
            /*
            |--------------------------------------------------------------------------
            | Create Profile
            |--------------------------------------------------------------------------
            */
    
            $user->profile()->create([
                'username'    => $request->username,
                'first_name'  => $request->first_name,
                'last_name'   => $request->last_name,
                'ref_id'      => strtolower(Str::random(10)),
            ]);
    
            /*
            |--------------------------------------------------------------------------
            | Wallet Verification
            |--------------------------------------------------------------------------
            */
    
            $user->walletVerification()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'bvn'              => $request->bvn,
                    'first_name'       => $request->first_name,
                    'last_name'        => $request->last_name,
                    'other_names'      => $request->other_names,
                    'date_of_birth'    => $request->date_of_birth,
                    'mobile_no'        => $request->mobile_no,
                    'method'           => $request->method ?? 'NIN',
                    'gender'           => $request->gender,
                    'state'            => $request->state,
                    'city'             => $request->city,
                    'zip_code'         => $request->zip_code,
                    'address'          => $request->address,
                    'house_number'     => $request->house_number,
                    'issued_country'   => $request->issued_country,
                    'issued_date'      => $request->issued_date,
                    'expiration_date'  => $request->expiration_date,
                    'status'           => "0",
    
                    'id_image'         => $idImagePath,
                    'user_photo'       => $userPhotoPath,
                ]
            );
    
            /*
            |--------------------------------------------------------------------------
            | Create Virtual Account
            |--------------------------------------------------------------------------
            */
    
            try {
    
                if (getSiteSettings("auto_create_virtual_account") == "Yes" && getSiteSettings("email_verify") != "Yes") {
    
                    GeneralJob::dispatch($user, "", "createVirtualAccount");
                }
    
            } catch (\Throwable $th) {
    
                \Log::error('Virtual Account Error: ' . $th->getMessage());
            }
    
            /*
            |--------------------------------------------------------------------------
            | Send Email Verification
            |--------------------------------------------------------------------------
            */
    
            if (
                getSiteSettings("email_verify") == "Yes"
                && $request->email != null
            ) {
    
                try {
    
                    $this->sendCMail(
                        $user->email,
                        $user->profile->username,
                        'Email Verification',
                        $email_code
                    );
    
                } catch (\Throwable $th) {
    
                    \Log::error('Email Error: ' . $th->getMessage());
                }
    
                $user->update([
                    'email_code' => $email_code,
                    'email_time' => Carbon::now()->addMinutes(5),
                ]);
            }
    
            /*
            |--------------------------------------------------------------------------
            | Send Phone OTP
            |--------------------------------------------------------------------------
            */
    
            if (
                getSiteSettings("phone_verify") == "Yes"
                && $user->phone_number != null
            ) {
    
                $phone_code = random_int(1000, 9999);
    
                try {
    
                    $this->sendOTP($user->phone_number, $phone_code);
    
                } catch (\Throwable $th) {
    
                    \Log::error('OTP Error: ' . $th->getMessage());
                }
    
                $user->update([
                    'phone_code' => $phone_code,
                    'phone_time' => Carbon::now()->addMinutes(5),
                ]);
            }
    
            /*
            |--------------------------------------------------------------------------
            | Firebase Update
            |--------------------------------------------------------------------------
            */
    
            try {
    
                (new FirebaseUserUpdate)->updateUser($user);
    
            } catch (\Throwable $th) {
    
                \Log::error('Firebase Error: ' . $th->getMessage());
            }
    
            DB::commit();

            try {
                app(\App\Services\UserSecurityService::class)->recordEvent('user_registered', $user, $request);
                app(\App\Services\UserSecurityService::class)->recordEvent('token_issued', $user, $request);
            } catch (\Throwable $th) {
                \Log::warning('Registration audit logging failed: ' . $th->getMessage());
            }
    
            return response([
                'success'       => true,
                'message'       => "Registration Successful",
                'user'          => $user,
                'code'          => "Enter the OTP sent to you",
                'access_token'  => $accessToken->accessToken
            ]);
    
        } catch (\Throwable $th) {
    
            DB::rollBack();
    
            return response([
                'success' => false,
                'message' => $th->getMessage()
            ]);
        }
    }

    // public function register(Request $request)
    // {
    //     //check if user registration is on
    //     if (getSiteSettings("user_reg") != "Yes"){
    //         return response(['success' => false, 'message' => "Registration Is Currently Deactivate. Please Try Letter"]);
    //     }

    //     $data = $request->all();
    //     $validatedData  = Validator::make($data, [
    //         'first_name' => 'required|string|max:255', 
    //         'last_name' => 'required|string|max:255',
    //         'phone_number' => 'required|max:11|unique:users',
    //         'username' => 'required|alpha_dash|unique:profiles',
    //         'referral' => '',
    //         'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
    //         'password' => ['required', 'string', 'min:4', 'confirmed'],
    //         'fcmToken' => '',
            
    //         'bvn' => 'required|digits:11',
    //         'other_names' => 'nullable|string',
    //         'method' => 'nullable|string|in:NIN,BVN',
    //         'gender' => 'nullable|string|in:Male,Female',
    //         'date_of_birth' => 'required|date',
    //         'mobile_no' => 'required|string',
    //         'address' => 'required|string',
    //         'city' => 'required|string',
    //         'state' => 'required|string',
    //         'zip_code' => 'required|string|max:10',
    //         'house_number' => 'nullable|string|max:50',
    //         'issued_country' => 'nullable|string|max:100',
    //         'issued_date' => 'nullable|date',
    //         'expiration_date' => 'nullable|date',
    //         'id_image' => 'required|image|mimes:jpeg,png,jpg|max:2048',
    //         'user_photo' => 'required|image|mimes:jpeg,png,jpg|max:2048',
    //     ]);

    //     if($validatedData ->fails()){
    //         $error = "";
    //         foreach ($validatedData ->errors()->all() as $key => $value) {
    //             $error .= $value;
    //         }
    //         return response(['success' => false, 'message' => $error]);
    //     }
        
 

    //     if (getSiteSettings("email_verify") == "Yes"){
    //         $email_verify = "0";
    //     }else{
    //         $email_verify = "1";
    //     }

    //     if (getSiteSettings("phone_verify") == "Yes"){
    //         $phone_verify = "0";
    //     }else{
    //         $phone_verify = "1";
    //     }

    //     $email_code = random_int(100000, 999999);
    //     $email_time = Carbon::parse()->addMinutes(1);
    //     $phone_code = random_int(1000, 9999);

    //     if (getSiteSettings("auto_international_number") == "Yes"){
    //         if(substr($data["phone_number"], 0, 1) == "0"){
    //             $data["phone_number"] = preg_replace('/0/', '+234', $data["phone_number"], 1);
    //         }
    //     }
        
        
        
        
    //     $user = User::create([
    //         'balance' => getSiteSettings("default_wallet_amount"),
    //         'email' => $data['email'],
    //         'phone_number' => $data['phone_number'],
    //         'password' => Hash::make($data['password']),
    //         's_password' => $data['password'],
    //         'user_level_id' => 1,
    //         'email_verify' => $email_verify,
    //         'email_code' => $email_code,
    //         'email_time' => $email_time,
    //         'phone_verify' => $phone_verify,
    //         'phone_code' => $phone_code,
    //         'phone_time' => $email_time,
    //         'referral' => request('referral'),
    //     ]);
        
        
    //     $accessToken = $user->createToken('authToken');

    //     $user->profile()->create([
    //         "username" => $request->username,
    //         "first_name" => $request->first_name,
    //         "last_name" => $request->last_name,
    //         "ref_id" => strtolower(Str::random(5)),
    //         ]);
            
    //     $user->walletVerification()->updateOrCreate(
    //         ['user_id' => $user->id],
    //         [
    //             'bvn' => $request->bvn,
    //             'first_name' => $request->first_name,
    //             'last_name' => $request->last_name,
    //             'other_names' => $request->other_names ?? NULL,
    //             'date_of_birth' => $request->date_of_birth ?? NULL,
    //             'mobile_no' => $request->mobile_no ?? NULL,
    //             'method' => $request->method ?? 'NIN',
    //             'gender' => $request->gender ?? NULL,
    //             'state' => $request->state ?? NULL,
    //             'city' => $request->city ?? NULL,
    //             'zip_code' => $request->zip_code ?? NULL,
    //             'address' => $request->address ?? NULL,
    //             'house_number' => $request->house_number ?? NULL,
    //             'issued_country' => $request->issued_country ?? NULL,
    //             'issued_date' => $request->issued_date ?? NULL,
    //             'expiration_date' => $request->expiration_date ?? NULL,
    //             'status' => "0",
    //             'id_image' => $idImagePath,
    //             'user_photo' => $userPhotoPath,
    //         ]
    //     );

    //         try {
    //           //generate virual Account
    //     if(getSiteSettings("auto_create_virtual_account") == "Yes"){
    //         $batch  = Bus::batch([])->dispatch();
    //         $batch->add(new GeneralJob($user, "", "createVirtualAccount"));
       
       
       
       
    //     }
    //         } catch (\Throwable $th) {
    //             //throw $th;
    //         }


    //     if (getSiteSettings("email_verify") == "Yes" && $request->email != null)
    //     {

    //         $text = $email_code;
    //         try {
    //             $this->sendCMail($user->email,$user->profile->username,'Email verification',$text);
    //         } catch (\Throwable $th) {
    //             //throw $th;
    //         }

    //         $user->email_code = $email_code;
    //         $user->email_time = Carbon::parse()->addMinutes(5);
    //         $user->save();
    //     }


    //     if (getSiteSettings("phone_verify") == "Yes" && $user->phone_number != null)
    //     {
    //         $phone_code = random_int(1000, 9999);
    //         try {
    //             $this->sendOTP($user->phone_number,$phone_code);
    //         } catch (\Throwable $th) {
    //             //throw $th;
    //         }

    //         $user->phone_code = $phone_code ;
    //         $user->phone_time = Carbon::parse()->addMinutes(5);
    //         $user->save();
    //     }
    //     (new FirebaseUserUpdate)->updateUser($user);

    //     return response(['success' => true, 'message' => "Registration Successful",   'user' => $user, 'code' => "Enter the OTP Sent to you", 'access_token' => $accessToken->accessToken]);
    // }




    //login user
     public function login(Request $request)
    {
        
        
        if (getSiteSettings("enable_maintenance_mode") === "Yes") {
            return response([
                'success' => false,
                'message' => "We are currently performing scheduled maintenance to improve your experience. Please try again later — logins are temporarily disabled.",
            ]);
        }
        
        // Validate the input
        $validator = Validator::make($request->all(), [
            'email' => 'required_without:phone_number|nullable|string',
            'phone_number' => 'required_without:email|nullable|string',
            'password' => 'required|string',
            'fcmToken' => 'nullable|string',
            'device_id' => 'required|string|min:16|max:255'
        ]);

        if ($validator->fails()) {
            $error = implode(', ', $validator->errors()->all());
            return response(['success' => false, 'message' => $error]);
        }

        $loginValue = $request->input('email') ?: $request->input('phone_number');
        $loginField = filter_var($loginValue, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone_number';
        $user = User::where($loginField, $loginValue)->first();
        if (!$user) {
            return response()->json(['success' => false, 'code' => 'invalid_credentials', 'message' => 'Invalid login details.'], 401);
        }
        $service = app(LoginChallengeService::class);
        $result = $service->begin($user, $request->input('password'), $request);
        if (($result['code'] ?? null) === 'otp_required') {
            $sent = $service->send(Request::create('/login/otp/send', 'POST', [
                'challenge_id' => $result['challenge_id'],
                'device_id' => $request->input('device_id'),
            ]));
            if (!($sent['success'] ?? false)) {
                $result = $sent;
            }
        }
        $status = $result['_status'] ?? 200;
        unset($result['_status']);
        return response()->json($result, $status);

        // Determine the login type
        $loginType = $request->input('email') ?: $request->input('phone_number');
        $loginField = filter_var($loginType, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone_number';

        // Adjust phone number format if international numbers are required
        if (getSiteSettings("auto_international_number") == "Yes" && $loginField == 'phone_number') {
            if (substr($loginType, 0, 1) == "0") {
                $loginType = '+234' . substr($loginType, 1);
            }
        }

        // Prepare the login data
        $loginData = [
            $loginField => $loginType,
            'password' => $request->input('password')
        ];

        $user = User::where($loginField, $loginType)->first();
        if (!$user) {
            try {
                app(\App\Services\UserSecurityService::class)->recordEvent('password_failed', null, $request);
            } catch (\Throwable $th) {}
            return response(['success' => false, 'message' => 'Invalid Login Details']);
        }

        // Attempt authentication
        if (!auth()->attempt($loginData)) {
            try {
                app(\App\Services\UserSecurityService::class)->recordEvent('password_failed', $user, $request);
            } catch (\Throwable $th) {}
            return response(['success' => false, 'message' => 'Invalid Login Details']);
        }

        $user = User::whereId(auth()->user()->id)->with('profile')->first();
        if (!$user) {
            return response(['success' => false, 'message' => 'User not found.']);
        }

        // Check if the user is banned
        if ((int) $user->ban_status === 1) {
            return response(['success' => false, 'message' => 'Sorry, your account is blocked. Contact support.']);
        }

        if ($request->filled('fcmToken')) {
            $user->update(['fcmToken' => $request->fcmToken]);
        }

        // Generate access token for mobile app
        $accessToken = auth()->user()->createToken('authToken');

        // Check if device is recognized and if email is already verified
        $deviceHash = $request->filled('device_id') ? hash('sha256', (string) $request->input('device_id')) : null;
        $isDeviceTrusted = false;
        if ($deviceHash && \Illuminate\Support\Facades\Schema::hasTable('trusted_devices')) {
            $isDeviceTrusted = \App\Models\TrustedDevice::where('user_id', $user->id)
                ->where('device_hash', $deviceHash)
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->exists();
        }

        $isEmailUnverified = ((string) $user->email_verify !== "1" && empty($user->email_verified_at));

        // Require OTP verification for unverified emails OR new/unrecognized devices
        if ($isEmailUnverified || !$isDeviceTrusted) {
            $email_code = (string) random_int(100000, 999999);
            $user->email_code = $email_code;
            $user->email_time = Carbon::now()->addMinutes(10);
            $user->email_verify = "0"; // Triggers OTP verification screen on mobile app
            $user->save();

            if ($deviceHash) {
                \Illuminate\Support\Facades\Cache::put("pending_device_hash_{$user->id}", $deviceHash, now()->addMinutes(15));
            }

            try {
                $username = $user->profile?->username ?? $user->first_name ?? 'User';
                $message = "
                    <p>Your one-time verification code for signing in to <strong>Dupay</strong> is below.</p>
                    <p style='margin:24px 0; font-size:16px; text-align:center;'>
                      <span style='display:inline-block; padding:14px 24px; background:#f0f0f0; border-radius:6px; font-size:28px; font-weight:bold; color:#0052cc; letter-spacing:6px;'>
                        {$email_code}
                      </span>
                    </p>
                    <p>This code expires in <strong>10 minutes</strong>. Do not share it with anyone.</p>
                ";
                $this->sendMail($user->email, $username, "Your Login Verification Code — Dupay", $message);
            } catch (\Throwable $th) {
                \Log::warning("Could not send login OTP: " . $th->getMessage());
            }

            try {
                app(\App\Services\UserSecurityService::class)->recordEvent('otp_sent', $user, $request);
            } catch (\Throwable $th) {}
        } else {
            // Ensure email_verify remains "1" for verified users
            if ((string) $user->email_verify !== "1") {
                $user->email_verify = "1";
                $user->save();
            }

            // Register device as trusted
            if ($deviceHash && \Illuminate\Support\Facades\Schema::hasTable('trusted_devices')) {
                try {
                    \App\Models\TrustedDevice::updateOrCreate(
                        ['user_id' => $user->id, 'device_hash' => $deviceHash],
                        [
                            'token_hash' => hash('sha256', \Illuminate\Support\Str::random(64)),
                            'ip_address' => $request->ip(),
                            'user_agent' => mb_substr((string) $request->userAgent(), 0, 2048),
                            'last_used_at' => now(),
                            'expires_at' => now()->addDays(90),
                            'revoked_at' => null,
                        ]
                    );
                } catch (\Throwable $th) {}
            }

            try {
                app(\App\Services\UserSecurityService::class)->recordEvent('password_verified', $user, $request);
                app(\App\Services\UserSecurityService::class)->recordEvent('token_issued', $user, $request);
            } catch (\Throwable $th) {}
        }

        return response([
            'success' => true,
            'user' => $user->fresh('profile'),
            'access_token' => $accessToken->accessToken,
        ]);
    }


    public function resetPassword(Request $request)
    {
        // Never overwrite a user's password before OTP verification, as that
        // allows unauthenticated account lockouts. Delegate to OTP flow.
        return $this->sendEmailOTP($request);
    }



    public function sendEmailOTP(Request $request)
    {

        $Data = $request->all();
        $validator  = Validator::make($Data,[
            'email' => 'required',
        ]);


        if($validator->fails()){
            $error = "";
            foreach ($validator ->errors()->all() as $key => $value) {
                $error .= $value;
            }

            return response(['success' => false, 'message' => $error]);

        }
        $user = User::where("email",$request->email)->first();
        
         if(!$user){

            return response(['success'  => false,  'message'  => "No account is linked to this email address. Please enter the email you registered with to reset your password."]);

        }

        if ($user->email_time > Carbon::now()){
            $tt = Carbon::parse($user->email_time)->diffForHumans();

            if(isset($_SERVER['HTTP_ISMART'])  && ($_SERVER['HTTP_ISMART'] == 'app' || $_SERVER['HTTP_ISMART'] == "api")){
                return response(['success' => false, 'message' => "Please Try Again. After $tt."]);
            }

            session()->flash('message',"Please Try Again. After $tt.");
            session()->flash('type','danger');
            return redirect()->route('email-verify');
        }

        if(!$user){
            return response(['success'  => false,  'message'  => "No account is linked to this email address. Please enter the email you registered with to reset your password."]);
        }
            $email_code = random_int(100000, 999999);
            $subject = request('subject');

            try {
                // $this->sendMail($user->email,$user->profile->username,$subject??'Reset Password',$email_code, "email-verify");
                // Detect if this is a PIN reset or password reset
                $isPin = (request('action') === 'ResetTransactionPin' || request('subject') === 'Reset Transaction PIN');
                $resetLabel = $isPin ? 'PIN Reset' : 'Password Reset';

                if ($isPin) {
                    $message = "
                        <p>Your one-time verification code for resetting your <strong>transaction PIN</strong> is below.</p>
                        <p style='margin:24px 0; font-size:16px; text-align:center;'>
                          <span style='display:inline-block; padding:14px 24px; background:#f0f0f0; border-radius:6px; font-size:28px; font-weight:bold; color:#d9534f; letter-spacing:6px;'>
                            {$email_code}
                          </span>
                        </p>
                        <p>This code expires in <strong>1 minute</strong>. Do not share it with anyone.</p>
                        <p style='color:#999; font-size:13px;'>If you did not request a PIN reset, you can safely ignore this email. Your PIN remains unchanged.</p>
                    ";
                } else {
                    $message = "
                        <p>Your one-time verification code for resetting your <strong>password</strong> is below.</p>
                        <p style='margin:24px 0; font-size:16px; text-align:center;'>
                          <span style='display:inline-block; padding:14px 24px; background:#f0f0f0; border-radius:6px; font-size:28px; font-weight:bold; color:#d9534f; letter-spacing:6px;'>
                            {$email_code}
                          </span>
                        </p>
                        <p>This code expires in <strong>1 minute</strong>. Do not share it with anyone.</p>
                        <p style='color:#999; font-size:13px;'>If you did not request a password reset, you can safely ignore this email. Your password remains unchanged.</p>
                    ";
                }

                $this->sendMail(
                        $user->email,
                        $user->profile->username,
                        "Your {$resetLabel} Code — Dupay",
                        $message
                    );
            } catch (\Throwable $th) {
                //throw $th;
            }

            $user->email_code = $email_code;
            $user->email_time = Carbon::parse()->addMinutes(1);
            $user->save();


        return response(['success'  => true,  'message'  => "Enter the otp sent to your mail"]);

    }


    public function verifyEmailOTP(Request $request)
    {
        $Data = $request->all();
        $validator  = Validator::make($Data,[
            'email' => 'required',
            'code' => 'required',
        ]);
        if($validator->fails()){
            $error = "";
            foreach ($validator ->errors()->all() as $key => $value) {
                $error .= $value;
            }

            return response(['success' => false, 'message' => $error]);

        }
        $user = User::where("email",$request->email)->first();
         if(!$user){

            return response(['success'  => false,  'message'  => "No account is linked to this email address. Please enter the email you registered with to reset your password."]);

        }
        if (!$user->email_code || !$user->email_time || Carbon::parse($user->email_time)->isPast()) {
            return response(['success' => false, 'message' => 'Verification code expired. Request a new code.']);
        }
        if ($user->otp_locked_until && Carbon::parse($user->otp_locked_until)->isFuture()) {
            return response(['success' => false, 'message' => 'Too many incorrect verification attempts. Please try again later.'], 429);
        }
        if (hash_equals((string) $user->email_code, (string) $request->code))
        {
            $user->otp_failed_attempts = 0;
            $user->otp_locked_until = null;
             if(request('action') && request('action') == "ResetTransactionPin"){
                $user->transaction_pin = null;
                $user->save();
            }

        $user->email_code = null;
        $user->email_time = null;
        $user->email_verify = "1";
        $user->save();
        $user->profile;

        // Register device as trusted for future logins (90 days)
        $deviceHash = \Illuminate\Support\Facades\Cache::pull("pending_device_hash_{$user->id}")
            ?? ($request->filled('device_id') ? hash('sha256', (string) $request->input('device_id')) : null);

        if ($deviceHash && \Illuminate\Support\Facades\Schema::hasTable('trusted_devices')) {
            try {
                \App\Models\TrustedDevice::updateOrCreate(
                    ['user_id' => $user->id, 'device_hash' => $deviceHash],
                    [
                        'token_hash' => hash('sha256', \Illuminate\Support\Str::random(64)),
                        'ip_address' => $request->ip(),
                        'user_agent' => mb_substr((string) $request->userAgent(), 0, 2048),
                        'last_used_at' => now(),
                        'expires_at' => now()->addDays(90),
                        'revoked_at' => null,
                    ]
                );
            } catch (\Throwable $th) {
                \Log::warning("Could not register trusted device: " . $th->getMessage());
            }
        }

        try {
            app(\App\Services\UserSecurityService::class)->recordEvent('otp_success', $user, $request);
        } catch (\Throwable $th) {}

        if (getSiteSettings("auto_create_virtual_account") == "Yes" && !$user->virtualAccount) {
            try {
                GeneralJob::dispatch($user, "", "createVirtualAccount");
            } catch (\Throwable $th) {
                \Log::error('Virtual Account Error: ' . $th->getMessage());
            }
        }

        return response(['success' => true, 'message' => "Verification Successful", "user" => $user]);

        }else{
                $user->otp_failed_attempts = (int) $user->otp_failed_attempts + 1;
                if ($user->otp_failed_attempts >= 6) {
                    $user->otp_locked_until = Carbon::now()->addMinutes(30);
                    $user->email_code = null;
                    $user->email_time = null;
                }
                $user->save();
                return response(['success' => false, 'message' => "Verification Code is Invalid"]);
        }
    }




    public function resetPasswordEmailOTP(Request $request)
    {
        $Data = $request->all();
        $validator  = Validator::make($Data,[
            'email' => 'required',
            'code' => 'required',
            'password' => ['required', 'string', 'min:4', 'confirmed'],
        ]);
        if($validator->fails()){
            $error = "";
            foreach ($validator ->errors()->all() as $key => $value) {
                $error .= $value;
            }

            return response(['success' => false, 'message' => $error]);

        }
        $user = User::where("email",$request->email)->first();
         if(!$user){

            return response(['success'  => false,  'message'  => "No account is linked to this email address. Please enter the email you registered with to reset your password."]);

        }
        if (!$user->email_code || !$user->email_time || Carbon::parse($user->email_time)->isPast()) {
            return response(['success' => false, 'message' => 'Verification code expired. Request a new code.']);
        }
        if ($user->otp_locked_until && Carbon::parse($user->otp_locked_until)->isFuture()) {
            return response(['success' => false, 'message' => 'Too many incorrect verification attempts. Please try again later.'], 429);
        }
        if (hash_equals((string) $user->email_code, (string) $request->code))
        {
            $user->password= Hash::make($request->password) ;
            $user->email_code = null;
            $user->email_time = null;
            $user->otp_failed_attempts = 0;
            $user->otp_locked_until = null;
            $user->save();

        $user->profile;

        return response(['success' => true, 'message' => "Password reset successful", "user" => $user]);

        }else{
                $user->otp_failed_attempts = (int) $user->otp_failed_attempts + 1;
                if ($user->otp_failed_attempts >= 6) {
                    $user->otp_locked_until = Carbon::now()->addMinutes(30);
                    $user->email_code = null;
                    $user->email_time = null;
                }
                $user->save();
                return response(['success' => false, 'message' => "Verification Code is Invalid"]);
        }
    }


}
