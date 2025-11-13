<?php

namespace App\Http\Controllers\Api\Auth;

use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Api\Auth\AuthRepository;
use App\Models\User;
use App\Models\Consumer;
use App\Models\Rider;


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

        return response()->json([
            'status' => 'success',
            'user' => $user,
            'token' => $token,
            'redirect' => $redirect,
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
                    'bail',
                    'required',
                    'string',
                    'min:8',
                    'confirmed',
                    // at least one lowercase, one uppercase, one digit, one special char
                    'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*#?&^._-]).{8,}$/'
                ],
                'first_name' => ['bail', 'required', 'string', 'max:255', 'regex:/^[\pL\s\-\'.]+$/u'],
                'middle_name' => ['nullable', 'string', 'max:255', 'regex:/^[\pL\s\-\'.]+$/u'],
                'last_name' => ['bail', 'required', 'string', 'max:255', 'regex:/^[\pL\s\-\'.]+$/u'],
                'contact_no' => ['bail', 'required', 'string', 'regex:/^\+?[0-9]{10,15}$/'],
                'address' => 'bail|required|string|max:500',
                'barangay' => ['bail', 'required', 'string', 'max:255', 'regex:/^[\pL\s\-.]+$/u'],
                'municipality' => ['bail', 'required', 'string', 'max:255', 'regex:/^[\pL\s\-.]+$/u'],
                'province' => ['bail', 'required', 'string', 'max:255', 'regex:/^[\pL\s\-.]+$/u'],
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
                'barangay.regex' => 'Barangay may contain letters, spaces, hyphens, dots only.',
                'municipality.regex' => 'Municipality may contain letters, spaces, hyphens, dots only.',
                'province.regex' => 'Province may contain letters, spaces, hyphens, dots only.',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            // Build full address: "street, barangay, city, province"
            $parts = [
                trim($data['address'] ?? ''),
                trim($data['barangay'] ?? ''),
                trim($data['municipality'] ?? ''),
                trim($data['province'] ?? ''),
            ];
            $fullAddress = implode(', ', array_filter($parts, fn ($p) => $p !== ''));

            $user = User::create([
                 'name' => $data['first_name'] . ' ' . $data['last_name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'contact_no' => $data['contact_no'],
                'address' => $fullAddress, // save pieced full address
                'barangay' => $data['barangay'],
                'municipality' => $data['municipality'],
                'province' => $data['province'],
                'birth_day' => $data['birth_day'],
                'role' => $data['role'],
                'email_verified_at' => now(),
            ]);

            $token = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'status' => 'success',
                'message' => 'User registered successfully',
                'data' => [
                    'user_id' => $user->id, 
                    'role' => $user->role,
                    'token' => $token
                ]
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }

    }

    public function finalRegisterConsumer(Request $request)
{
    try {
        // ✅ Get authenticated user (requires Sanctum token)
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'User not authenticated'
            ], 401);
        }

        // ✅ Validate only the delivery address (user_id not needed anymore)
        $validator = Validator::make($request->all(), [
            'delivery_address' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        // ✅ Create consumer using the authenticated user
        $consumer = Consumer::create([
            'user_id' => $user->id, // use 'user_id' column since your users table uses this
            'delivery_address' => $request->delivery_address,
        ]);

        // Mark that the user accepted the terms if provided
        if ($request->has('accepted_terms') && $request->accepted_terms) {
            $user->accepted_terms = true;
            $user->save();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Consumer registered successfully',
            'data' => $consumer
        ], 201);

    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage()
        ], 500);
    }
}


    public function finalRegisterRider(Request $request)
    {
       
  try {
        // ✅ Get authenticated user (requires Sanctum token)
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'User not authenticated'
            ], 401);
        }

        // ✅ Validate only the delivery address (user_id not needed anymore)
       $validator = Validator::make($request->all(), [
            'vehicle_type' => 'required|string|max:255',
            'vehicle_model' => 'required|string|max:255',
            'vehicle_color' => 'required|string|max:255',
            'license_no' => 'required|string|max:255',
          'ref_code' => 'required|string|exists:rider_referrals,code|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        // ✅ Create consumer using the authenticated user
    $rider = Rider::create([
                 'user_id' => $user->id,
                'vehicle_type' => $request['vehicle_type'],
                'vehicle_model' => $request['vehicle_model'],
                'vehicle_color' => $request['vehicle_color'],
                'vehicle_capacity_kilo' => $request['vehicle_capacity_kilo'],
                'license_no' => $request['license_no'],
                'status' => 0,
        'ref_code' => $request['ref_code']
            ]);

        // Mark that the user accepted the terms if provided
        if ($request->has('accepted_terms') && $request->accepted_terms) {
            $user->accepted_terms = true;
            $user->save();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Rider registered successfully',
            'data' => $rider
        ], 201);

    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage()
        ], 500);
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
}