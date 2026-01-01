<?php

namespace App\Http\Controllers\Api\Auth;

use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\Auth\AuthRepository;
use App\Models\User;
use App\Models\Consumer;
use App\Models\Rider;
use App\Models\Admin;
use App\Models\RiderReferral;
use GuzzleHttp\Client;


class AuthController extends Controller
{
    private $repo;

    public function __construct(AuthRepository $repo)
    {
        $this->repo = $repo;
    }
    public function login(Request $request)
    {
        $data = $request->only(['email', 'password']);

        $validator = Validator::make($data, [
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::where('email', $data['email'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid credentials',
            ], 401);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        // hide sensitive attributes
        $user->makeHidden(['password', 'remember_token']);

        // determine redirect path based on role (frontend routes)
        // use routes defined in resources/js/router/index.js
        switch ($user->role) {
            case 'admin':
                $redirect = '/admin/home';
                break;
            case 'farmer':
                $redirect = '/farmer/orderpost';
                break;
            case 'rider':
                $redirect = '/rider-dashboard';
                break;
            case 'consumer':
                // SPA route for consumer preorder
                $redirect = '/consumer/preorder';
                break;
            default:
                $redirect = '/';
                break;
        }

        // If there's an admin row and its role_level indicates a temporary invite,
        // force the user to change password on first login.
        $forceChange = false;
        $adminRow = Admin::where('username', $user->email)->first();
        if ($adminRow && $adminRow->role_level === 'admin_temp') {
            $forceChange = true;
            // DO NOT auto-redirect the user — frontend will show the notice and the user must go manually to Profile.
            // (no $redirect changes here)
        }

        // NEW: rider must complete rider details after invited login (before dashboard)
        $riderProfileIncomplete = false;
        if ($user->role === 'rider') {
            try {
                $r = DB::table('riders')->where('user_id', $user->id)->first();
                $cap = $r ? (float)($r->vehicle_capacity_kilo ?? 0) : 0;

                $riderProfileIncomplete =
                    !$r ||
                    trim((string)($r->vehicle_type ?? '')) === '' ||
                    trim((string)($r->vehicle_model ?? '')) === '' ||
                    trim((string)($r->vehicle_color ?? '')) === '' ||
                    trim((string)($r->license_no ?? '')) === '' ||
                    $cap <= 0;

                if ($riderProfileIncomplete) {
                    $redirect = '/rider/onboarding';
                }
            } catch (\Throwable $e) {
                // If riders table is unavailable, do not block login.
            }
        }

        return response()->json([
            'status' => 'success',
            'user' => $user,
            'token' => $token,
            'redirect' => $redirect,
            'force_password_change' => $forceChange,
            // NEW: frontend can optionally use this to gate routes
            'rider_profile_incomplete' => $riderProfileIncomplete,
        ]);
    }
public function register(Request $request)
    {
        $data = $request->all();

        // Normalize/trim inputs
        $data = array_map(fn($v) => is_string($v) ? trim($v) : $v, $data);
        if (!empty($data['email'])) {
            $data['email'] = strtolower($data['email']);
        }

        $adultDate = now()->subYears(18)->toDateString();

        $validator = Validator::make(
            $data,
            [
                'email' => 'bail|required|string|email:rfc,dns|max:255|unique:users,email',
                'password' => [
                    'bail','required','string','min:8','confirmed',
                    'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*#?&^._-]).{8,}$/'
                ],
                'first_name' => ['bail','required','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
                'middle_name' => ['nullable','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
                'last_name' => ['bail','required','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
                'contact_no' => ['bail','required','string','regex:/^\+?[0-9]{10,15}$/'],
                'address' => 'bail|required|string|max:500',
                // CHANGED: broaden regex to allow digits, parentheses, commas
                'barangay' => ['bail','required','string','max:255','regex:/^[\pL\s\-\.\(\),0-9]+$/u'],
                'municipality' => ['bail','required','string','max:255','regex:/^[\pL\s\-\.\(\),0-9]+$/u'],
                'province' => ['bail','required','string','max:255','regex:/^[\pL\s\-\.\(\),0-9]+$/u'],
                'birth_day' => 'bail|required|date|before_or_equal:' . $adultDate,
                'role' => 'bail|required|in:consumer,rider',
            ],
            [
                'birth_day.before_or_equal' => 'You must be at least 18 years old.',
                'password.regex' => 'Password must include upper, lower, number, and symbol.',
                'contact_no.regex' => 'Contact number must be 10-15 digits and may start with +.',
                'first_name.regex' => 'First name may contain letters, spaces, hyphens, apostrophes, and dots only.',
                'middle_name.regex' => 'Middle name may contain letters, spaces, hyphens, apostrophes, and dots only.',
                'last_name.regex' => 'Last name may contain letters, spaces, hyphens, apostrophes, and dots only.',
                'barangay.regex' => 'Barangay may contain letters, spaces, hyphens, dots, digits, parentheses, and commas.',
                'municipality.regex' => 'Municipality may contain letters, spaces, hyphens, dots, digits, parentheses, and commas.',
                'province.regex' => 'Province may contain letters, spaces, hyphens, dots, digits, parentheses, and commas.',
            ]
        );

        if ($validator->fails()) {
            return response()->json(['status' => 'error','errors' => $validator->errors()], 422);
        }

        // Do NOT create the user here anymore.
        return response()->json([
            'status' => 'pending',
            'message' => 'Validation passed. Proceed to final registration to accept Terms and complete your profile.'
        ], 200);
    }

    public function finalRegisterConsumer(Request $request)
{
    try {
        // Expect payload: { delivery_address, accepted_terms: true, registration: {...} }
        $accepted = (bool) $request->boolean('accepted_terms');
        if (!$accepted) {
            return response()->json(['status' => 'error','message' => 'You must accept the Terms and Conditions.'], 422);
        }

        $reg = $request->input('registration', []);
        if (!is_array($reg)) $reg = [];

        // Normalize
        $reg = array_map(fn($v) => is_string($v) ? trim($v) : $v, $reg);
        
        // Capitalize first letter
        foreach (['first_name', 'middle_name', 'last_name', 'address', 'barangay', 'municipality', 'province'] as $field) {
            if (!empty($reg[$field]) && is_string($reg[$field])) {
                $reg[$field] = ucfirst($reg[$field]);
            }
        }

        if (!empty($reg['email'])) $reg['email'] = strtolower($reg['email']);
        $adultDate = now()->subYears(18)->toDateString();

        // Validate the original registration fields again
        $validator = Validator::make($reg, [
            'email' => 'bail|required|string|email:rfc,dns|max:255|unique:users,email',
            'password' => ['bail','required','string','min:8','regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*#?&^._-]).{8,}$/'],
            'first_name' => ['bail','required','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
            'middle_name' => ['nullable','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
            'last_name' => ['bail','required','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
            'contact_no' => ['bail','required','string','regex:/^\+?[0-9]{10,15}$/'],
            'address' => 'bail|required|string|max:500',
            // CHANGED: broaden regex
            'barangay' => ['bail','required','string','max:255','regex:/^[\pL\s\-\.\(\),0-9]+$/u'],
            'municipality' => ['bail','required','string','max:255','regex:/^[\pL\s\-\.\(\),0-9]+$/u'],
            'province' => ['bail','required','string','max:255','regex:/^[\pL\s\-\.\(\),0-9]+$/u'],
            'birth_day' => 'bail|required|date|before_or_equal:' . $adultDate,
            'role' => 'bail|required|in:consumer',
            'business_name' => ['nullable','string','max:255'],
        ], [
            'birth_day.before_or_equal' => 'You must be at least 18 years old.'
        ]);

        $validator->after(function($v) use ($request) {
            if (!$request->filled('delivery_address')) {
                $v->errors()->add('delivery_address', 'Delivery address is required.');
            }
        });

        if ($validator->fails()) {
            return response()->json(['status'=>'error','errors'=>$validator->errors()], 422);
        }

        // Build full address and create the user now
        $parts = [
            trim($reg['address'] ?? ''),
            trim($reg['barangay'] ?? ''),
            trim($reg['municipality'] ?? ''),
            trim($reg['province'] ?? ''),
        ];
        $fullAddress = implode(', ', array_filter($parts, fn($p)=>$p!==''));

        $user = User::create([
            'name' => $reg['first_name'].' '.$reg['last_name'],
            'email' => $reg['email'],
            'password' => Hash::make($reg['password']),
            'first_name' => $reg['first_name'],
            'middle_name' => $reg['middle_name'] ?? null,
            'last_name' => $reg['last_name'],
            'contact_no' => $reg['contact_no'],
            'address' => $fullAddress,
            'barangay' => $reg['barangay'],
            'municipality' => $reg['municipality'],
            'province' => $reg['province'],
            'birth_day' => $reg['birth_day'],
            'role' => 'consumer',
            'email_verified_at' => now(),
            'accepted_terms' => true,
            'business_name' => $reg['business_name'] ?? null,
        ]);

        $consumer = Consumer::create([
            'user_id' => $user->id,
            'delivery_address' => $request->input('delivery_address'),
        ]);

        // Distance + delivery fee calculation (non-fatal on failure)
        $distanceKm = null;
        $deliveryFee = null;
        $fallbackUsed = false;
        try {
            $addr = $request->input('delivery_address');
            if ($addr) {
                // normalize and use the same geocode flow as debug endpoint
                $normalized = $this->preprocessAddress($addr);
                $attempts = [];
                $source = null;
                $geo = $this->geocodeAddress($normalized, $attempts, $source);

                if ($geo && isset($geo['lat'], $geo['lng'])) {
                    $warehouseLat = (float) env('WAREHOUSE_LAT', 14.039078);
                    $warehouseLng = (float) env('WAREHOUSE_LNG', 121.203282);

                    $meters = $this->routeDistanceMeters(
                        $warehouseLat, $warehouseLng,
                        $geo['lat'], $geo['lng']
                    );

                    if ($meters === null) {
                        // fallback straight-line distance for resilience
                        $meters = $this->haversineDistanceMeters($warehouseLat, $warehouseLng, $geo['lat'], $geo['lng']);
                        $fallbackUsed = true;
                    }

                    if ($meters !== null) {
                        $distanceKm = round($meters / 1000, 2);
                        $deliveryFee = $this->computeDeliveryFee($distanceKm);
                        $user->delivery_distance_km = $distanceKm;
                        $user->delivery_fee = $deliveryFee;
                        $user->save();
                    }
                }
            }
        } catch (\Throwable $e) {
            // silent
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Consumer registered successfully',
            'data' => [
                'user_id' => $user->id,
                'role' => $user->role,
                'token' => $token,
                'consumer_id' => $consumer->id,
                'delivery_distance_km' => $distanceKm,
                'delivery_fee' => $deliveryFee,
                'distance_fallback_used' => $fallbackUsed
            ]
        ], 201);

    } catch (\Exception $e) {
        return response()->json(['status'=>'error','message'=>$e->getMessage()], 500);
    }
}

public function finalRegisterRider(Request $request)
{
    try {
        // Expect payload: { accepted_terms: true, registration: {...}, vehicle fields..., ref_code }
        $accepted = (bool) $request->boolean('accepted_terms');
        if (!$accepted) {
            return response()->json(['status' => 'error','message' => 'You must accept the Terms and Conditions.'], 422);
        }

        $reg = $request->input('registration', []);
        if (!is_array($reg)) $reg = [];
        $reg = array_map(fn($v) => is_string($v) ? trim($v) : $v, $reg);
        
        // Capitalize first letter for User fields
        foreach (['first_name', 'middle_name', 'last_name', 'address', 'barangay', 'municipality', 'province'] as $field) {
            if (!empty($reg[$field]) && is_string($reg[$field])) {
                $reg[$field] = ucfirst($reg[$field]);
            }
        }

        if (!empty($reg['email'])) $reg['email'] = strtolower($reg['email']);
        $adultDate = now()->subYears(18)->toDateString();

        $validator = Validator::make($reg, [
            'email' => 'bail|required|string|email:rfc,dns|max:255|unique:users,email',
            'password' => ['bail','required','string','min:8','regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*#?&^._-]).{8,}$/'],
            'first_name' => ['bail','required','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
            'middle_name' => ['nullable','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
            'last_name' => ['bail','required','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
            'contact_no' => ['bail','required','string','regex:/^\+?[0-9]{10,15}$/'],
            'address' => 'bail|required|string|max:500',
            // CHANGED: broaden regex
            'barangay' => ['bail','required','string','max:255','regex:/^[\pL\s\-\.\(\),0-9]+$/u'],
            'municipality' => ['bail','required','string','max:255','regex:/^[\pL\s\-\.\(\),0-9]+$/u'],
            'province' => ['bail','required','string','max:255','regex:/^[\pL\s\-\.\(\),0-9]+$/u'],
            'birth_day' => 'bail|required|date|before_or_equal:' . $adultDate,
            'role' => 'bail|required|in:rider',
            'business_name' => ['nullable','string','max:255'],
        ]);

        // Validate rider details
        $request->validate([
            'vehicle_type' => 'required|string|max:255',
            'vehicle_model' => 'required|string|max:255',
            'vehicle_color' => 'required|string|max:255',
            'license_no' => 'required|string|max:255',
            'vehicle_capacity_kilo' => 'nullable|string|max:255',
            'ref_code' => 'required|string|exists:rider_referrals,code|max:255',
        ]);

        // Capitalize Rider specific fields
        $riderFields = ['vehicle_type', 'vehicle_model', 'vehicle_color'];
        foreach ($riderFields as $field) {
            if ($request->filled($field)) {
                $request->merge([$field => ucfirst($request->input($field))]);
            }
        }

        if ($validator->fails()) {
            return response()->json(['status'=>'error','errors'=>$validator->errors()], 422);
        }

        // NEW: hard verify referral code not used by any existing rider (defensive check)
        $refCode = trim((string)$request->input('ref_code'));
        if (\App\Models\Rider::where('ref_code', $refCode)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Referral code has already been used by another rider.'
            ], 422);
        }

        // Enforce single-use referral codes via transaction + row lock
        DB::beginTransaction();
        try {
            // Lock referral row to avoid race conditions
            $refRow = \App\Models\RiderReferral::where('code', $refCode)->lockForUpdate()->first();
            if (!$refRow) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Referral code has already been used or does not exist.'
                ], 422);
            }

            // Create user
            $parts = [
                trim($reg['address'] ?? ''),
                trim($reg['barangay'] ?? ''),
                trim($reg['municipality'] ?? ''),
                trim($reg['province'] ?? ''),
            ];
            $fullAddress = implode(', ', array_filter($parts, fn($p)=>$p!==''));

            $user = User::create([
                'name' => $reg['first_name'].' '.$reg['last_name'],
                'email' => $reg['email'],
                'password' => Hash::make($reg['password']),
                'first_name' => $reg['first_name'],
                'middle_name' => $reg['middle_name'] ?? null,
                'last_name' => $reg['last_name'],
                'contact_no' => $reg['contact_no'],
                'address' => $fullAddress,
                'barangay' => $reg['barangay'],
                'municipality' => $reg['municipality'],
                'province' => $reg['province'],
                'birth_day' => $reg['birth_day'],
                'role' => 'rider',
                'email_verified_at' => now(),
                'accepted_terms' => true,
                'business_name' => $reg['business_name'] ?? null,
            ]);

            // Create rider
            $rider = Rider::create([
                'user_id' => $user->id,
                'vehicle_type' => $request->input('vehicle_type'),
                'vehicle_model' => $request->input('vehicle_model'),
                'vehicle_color' => $request->input('vehicle_color'),
                'vehicle_capacity_kilo' => $request->input('vehicle_capacity_kilo'),
                'license_no' => $request->input('license_no'),
                'status' => 0,
                'ref_code' => $refCode,
            ]);

            // REMOVED: Do not delete the referral code - keep it for tracking
            // $refRow->delete();

            DB::commit();

            $token = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'status' => 'success',
                'message' => 'Rider registered successfully',
                'data' => [
                    'user_id' => $user->id,
                    'role' => $user->role,
                    'token' => $token,
                    'rider_id' => $rider->id
                ]
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['status'=>'error','message'=>$e->getMessage()], 500);
        }
    } catch (\Exception $e) {
        return response()->json(['status'=>'error','message'=>$e->getMessage()], 500);
    }
}

    /**
     * Decline terms and delete the incomplete user account.
     * This is called when a user (consumer or rider) declines the Terms & Conditions
     * after initial registration but before completing final registration.
     */
    public function declineTerms(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'User not authenticated'
            ], 401);
        }

        try {
            // Remove any related Consumer or Rider rows that might have been created
            // (likely none if decline happens before final registration, but safe to clean up)
            Consumer::where('user_id', $user->id)->delete();
            Rider::where('user_id', $user->id)->delete();

            // Remove personal access tokens
            if (method_exists($user, 'tokens')) {
                $user->tokens()->delete();
            }

            // Delete the user record
            $user->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'Account removed after declining Terms'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function debugDistance(Request $request)
    {
        // Robustly extract address from JSON
        $rawContent = $request->getContent();
        $addr = $request->input('address')
            ?? $request->input('delivery_address')
            ?? $request->input('addr');

        if (!$addr && !empty($rawContent)) {
            try {
                $decoded = json_decode($rawContent, true);
                if (is_array($decoded)) {
                    $addr = $decoded['address']
                        ?? $decoded['delivery_address']
                        ?? $decoded['addr']
                        ?? null;
                }
            } catch (\Throwable $e) {
                // ignore decode errors
            }
        }

        if (is_string($addr)) $addr = trim($addr);

        if (!$addr) {
            return response()->json([
                'status' => 'error',
                'message' => 'address is required (send JSON with Content-Type: application/json)',
                'received_keys' => array_keys((array) $request->all()),
                'raw_body_excerpt' => $rawContent ? substr($rawContent, 0, 200) : null
            ], 422);
        }

        $normalized = $this->preprocessAddress($addr);
        $attempts = ['original' => $addr, 'normalized' => $normalized];
        $geo = null;
        $source = null;

        try {
            $geo = $this->geocodeAddress($normalized, $attempts, $source);
            if (!$geo) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Geocoding failed after Nominatim and ORS attempts.',
                    'attempts' => $attempts,
                    'ors_key_present' => (bool) env('ORS_API_KEY')
                ], 422);
            }

            $warehouseLat = (float) env('WAREHOUSE_LAT', 14.039078);
            $warehouseLng = (float) env('WAREHOUSE_LNG', 121.203282);

            $meters = $this->routeDistanceMeters($warehouseLat, $warehouseLng, $geo['lat'], $geo['lng']);
            $fallbackUsed = false;

            if ($meters === null) {
                // Fallback to straight-line (Haversine)
                $meters = $this->haversineDistanceMeters($warehouseLat, $warehouseLng, $geo['lat'], $geo['lng']);
                $fallbackUsed = true;
            }

            $km = $meters !== null ? round($meters / 1000, 2) : null;
            $fee = $km !== null ? $this->computeDeliveryFee($km) : null;

            return response()->json([
                'status' => 'ok',
                'source' => $source,
                'attempts' => $attempts,
                'input_address' => $addr,
                'normalized_address' => $normalized,
                'geocode' => $geo,
                'warehouse' => ['lat' => $warehouseLat, 'lng' => $warehouseLng],
                'distance_meters' => $meters,
                'distance_km' => $km,
                'fee' => $fee,
                'fallback_used' => $fallbackUsed,
                'ors_key_present' => (bool) env('ORS_API_KEY')
            ], 200);
        } catch (\Throwable $e) {
            Log::error('debugDistance error: '.$e->getMessage());
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    private function preprocessAddress(string $address): string
    {
        // Replace " - " with ", "
        $clean = preg_replace('/\s*-\s*/', ', ', $address);
        // Remove trailing period
        $clean = rtrim($clean, '.');
        // Remove standalone postal codes (4–5 digits) and commas before them
        $clean = preg_replace('/,\s*\d{4,5}\b/', '', $clean);
        // Collapse multiple spaces
        $clean = preg_replace('/\s+/', ' ', $clean);
        // Ensure country suffix
        $country = env('GEOCODE_COUNTRY', 'Philippines');
        if (!preg_match('/philippines/i', $clean)) {
            $clean .= ', '.$country;
        }
        return trim($clean);
    }

    private function geocodeAddress(string $address, array &$attempts = [], ?string &$source = null): ?array
    {
        $countryCode = env('GEOCODE_COUNTRY_CODE', 'PH');
        $contactEmail = env('GEOCODE_CONTACT_EMAIL', env('ADMIN_EMAIL', 'support@yourdomain.com'));
        $client = new Client([
            'timeout' => 10,
            'headers' => [
                // Updated User-Agent with dynamic contact email
                'User-Agent' => 'MushketplaceGeocoder/1.0 (contact: ' . $contactEmail . ')',
                'Accept' => 'application/json',
                'Accept-Language' => 'en'
            ]
        ]);

        // First attempt: Nominatim
        $queryParams = [
            'format' => 'json',
            'limit' => 1,
            'addressdetails' => 0,
            'q' => $address
        ];
        $attempts['nominatim_query'] = $queryParams;
        try {
            $resp = $client->get('https://nominatim.openstreetmap.org/search', ['query' => $queryParams]);
            $json = json_decode($resp->getBody()->getContents(), true);
            if (!empty($json[0]['lat']) && !empty($json[0]['lon'])) {
                $source = 'nominatim';
                return [
                    'lat' => (float) $json[0]['lat'],
                    'lng' => (float) $json[0]['lon'],
                ];
            }
        } catch (\Throwable $e) {
            $attempts['nominatim_error'] = $e->getMessage();
        }

        // Fallback: OpenRouteService geocode (if API key present)
        $apiKey = env('ORS_API_KEY');
        if ($apiKey) {
            try {
                $orsClient = new Client([
                    'timeout' => 10,
                    'headers' => [
                        'Authorization' => $apiKey,
                        'Accept' => 'application/json'
                    ]
                ]);
                $orsParams = [
                    'text' => $address,
                    'boundary.country' => $countryCode,
                    'size' => 1
                ];
                $attempts['ors_query'] = $orsParams;
                $resp2 = $orsClient->get('https://api.openrouteservice.org/geocode/search', [
                    'query' => $orsParams
                ]);
                $j2 = json_decode($resp2->getBody()->getContents(), true);
                if (!empty($j2['features'][0]['geometry']['coordinates'])) {
                    $coords = $j2['features'][0]['geometry']['coordinates'];
                    $source = 'openrouteservice';
                    return [
                        'lat' => (float) $coords[1],
                        'lng' => (float) $coords[0],
                    ];
                }
            } catch (\Throwable $e) {
                $attempts['ors_error'] = $e->getMessage();
            }
        }

        return null;
    }

    private function routeDistanceMeters(float $fromLat, float $fromLng, float $toLat, float $toLng): ?float
    {
        $apiKey = env('ORS_API_KEY');
        if (!$apiKey) return null;

        try {
            $client = new Client([
                'timeout' => 12,
                'headers' => [
                    'Authorization' => $apiKey,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json'
                ]
            ]);

            $body = [
                'coordinates' => [
                    [$fromLng, $fromLat],
                    [$toLng, $toLat]
                ]
            ];

            $resp = $client->post('https://api.openrouteservice.org/v2/directions/driving-car', [
                'json' => $body
            ]);

            $json = json_decode($resp->getBody()->getContents(), true);
            // distance in meters if present
            if (!empty($json['features'][0]['properties']['summary']['distance'])) {
                return (float) $json['features'][0]['properties']['summary']['distance'];
            }
            return null;
        } catch (\Throwable $e) {
            // swallow; debugDistance adds fallback
            return null;
        }
    }

    private function haversineDistanceMeters(float $fromLat, float $fromLng, float $toLat, float $toLng): float
    {
        $R = 6371000; // Earth radius meters
        $dLat = deg2rad($toLat - $fromLat);
        $dLng = deg2rad($toLng - $fromLng);
        $a = sin($dLat/2)**2 + cos(deg2rad($fromLat)) * cos(deg2rad($toLat)) * sin($dLng/2)**2;
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $R * $c;
    }

    private static ?array $deliveryRatesCache = null;

    private function getDeliveryRates(): array
    {
        if (self::$deliveryRatesCache !== null) {
            return self::$deliveryRatesCache;
        }

        $row = DB::table('delivery_rates')->orderByDesc('id')->first();
        $base = isset($row->base_rate) ? (float) $row->base_rate : 49.0;
        $perKm = isset($row->per_km_rate) ? (float) $row->per_km_rate : 6.0;

        return self::$deliveryRatesCache = [
            'base_rate' => max($base, 0),
            'per_km_rate' => max($perKm, 0),
        ];
    }
    private const MAX_DELIVERY_FEE = 280.0;
    private const MAX_DELIVERY_DISTANCE_KM = 50;

    private function computeDeliveryFee(float $km): float
    {
        $rates = $this->getDeliveryRates();
        if ($km >= self::MAX_DELIVERY_DISTANCE_KM) {
            return self::MAX_DELIVERY_FEE;
        }
        $fee = $rates['base_rate'] + ($km * $rates['per_km_rate']);
        return round(min(max($fee, 0), self::MAX_DELIVERY_FEE), 2);
    }
}