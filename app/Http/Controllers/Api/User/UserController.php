<?php

namespace App\Http\Controllers\Api\User;

use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;
use App\Models\User;
use App\Models\Rider;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    private $repo;

    public function __construct(UserRepository $repo)
    {
        $this->repo = $repo;
    }

    public function index()
    {
        return response()->json(['message' => $this->repo->index()], 200);
    }

    public function show($id)
    {
        return response()->json(['message' => $this->repo->show($id)], 200);
    }

    public function register(Request $request)
    {
        $data = $request->all();

        // Normalize inputs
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
                'role' => 'bail|required|in:admin,consumer,rider,farmer',
                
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
            // Build full address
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

            return response()->json([
                'status' => 'success',
                'message' => 'User registered successfully',
                'data' => [
                    'user_id' => $user->id,
                    'role' => $user->role
                ]
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function store(Request $request)
{
    $data = $request->all();

    // Normalize
    $data = array_map(fn($v) => is_string($v) ? trim($v) : $v, $data);
    
    // Capitalize first letter
    foreach (['first_name', 'middle_name', 'last_name', 'address', 'barangay', 'municipality', 'province'] as $field) {
        if (!empty($data[$field]) && is_string($data[$field])) {
            $data[$field] = ucfirst($data[$field]);
        }
    }

    if (!empty($data['email'])) {
        $data['email'] = strtolower($data['email']);
    }
    $adultDate = now()->subYears(18)->toDateString();

    $validator = Validator::make($data, [
        'email' => 'bail|required|string|email:rfc,dns|max:255|unique:users,email',
        'password' => ['bail','required','string','min:8','confirmed','regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*#?&^._-]).{8,}$/'],
        'first_name' => ['bail','required','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
        'middle_name' => ['nullable','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
        'last_name' => ['bail','required','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
        'contact_no' => ['nullable','string','regex:/^\+?[0-9]{10,15}$/'],
        'address' => 'nullable|string|max:500',
        'barangay' => ['nullable','string','max:255','regex:/^[\pL\s\-.]+$/u'],
        'municipality' => ['nullable','string','max:255','regex:/^[\pL\s\-.]+$/u'],
        'province' => ['nullable','string','max:255','regex:/^[\pL\s\-.]+$/u'],
        'birth_day' => 'nullable|date|before_or_equal:' . $adultDate,
        'role' => 'bail|required|string|in:consumer,rider',
 
    ], [
        'birth_day.before_or_equal' => 'User must be at least 18 years old.',
        'password.regex' => 'Password must include upper, lower, number, and symbol.',
        'contact_no.regex' => 'Contact number must be 10-15 digits and may start with +.',
    ]);

    if ($validator->fails()) {
        return response()->json(['errors' => $validator->errors()], 422);
    }

    // Hash password before saving
    $data['password'] = bcrypt($data['password']);

    // Optional: default status = 0 (pending)
    $data['status'] = 0;

    // Build full address if any part exists
    $parts = [
        trim($data['address'] ?? ''),
        trim($data['barangay'] ?? ''),
        trim($data['municipality'] ?? ''),
        trim($data['province'] ?? ''),
    ];
    $fullAddress = implode(', ', array_filter($parts, fn ($p) => $p !== ''));
    if ($fullAddress !== '') {
        $data['address'] = $fullAddress; // save pieced full address
    }

    // Filter only allowed fields
    $input = Arr::only($data, [
        'email', 'password', 'first_name', 'middle_name', 'last_name',
        'contact_no', 'address', 'barangay', 'municipality', 'province',
        'birth_day', 'role', 'status'
    ]);
    // Ensure name exists
    $input['name'] = $input['first_name'] . ' ' . $input['last_name'];

    $user = $this->repo->store($input);

    return response()->json([
        'message' => 'User registered successfully',
        'data' => $user
    ], 201);
}

    public function update(Request $request, $id)
    {
        //variable to get the data without repeating the code
        $data = $request->all();

        // Capitalize first letter
        foreach (['first_name', 'middle_name', 'last_name', 'address', 'barangay', 'municipality', 'province'] as $field) {
            if (!empty($data[$field]) && is_string($data[$field])) {
                $data[$field] = ucfirst($data[$field]);
            }
        }

        $adultDate = now()->subYears(18)->toDateString();

        //validation of the data
        $validator = Validator::make($data, [
            // CHANGED: email is optional, but validated if present
            'email' => 'sometimes|required|string|email:rfc,dns|max:255|unique:users,email,' . $id,
            'first_name' => ['required','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
            'middle_name' => ['nullable','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
            'last_name' => ['required','string','max:255','regex:/^[\pL\s\-\'.]+$/u'],
            'birth_day' => 'sometimes|required|date|before_or_equal:' . $adultDate,
         
        ], [
            'birth_day.before_or_equal' => 'You must be at least 18 years old.',
            'first_name.regex' => 'First name contains invalid characters.',
            'middle_name.regex' => 'Middle name contains invalid characters.',
            'last_name.regex' => 'Last name contains invalid characters.',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Load current user for fallback values
        $user = User::findOrFail($id);

        // Combine street + barangay + municipality + province without duplicates
        if (array_intersect(array_keys($data), ['address','barangay','municipality','province'])) {
            $street = trim((string)($data['address'] ?? ''));
            $brgy   = array_key_exists('barangay', $data) ? trim((string)$data['barangay']) : (trim((string)$user->barangay) ?: '');
            $city   = array_key_exists('municipality', $data) ? trim((string)$data['municipality']) : (trim((string)$user->municipality) ?: '');
            $prov   = array_key_exists('province', $data) ? trim((string)$data['province']) : (trim((string)$user->province) ?: '');

            $rawParts = array_filter([$street, $brgy, $city, $prov], fn($p) => $p !== '');
            $seen = [];
            $parts = [];
            foreach ($rawParts as $p) {
                $k = mb_strtolower(preg_replace('/\s+/', ' ', $p));
                if (!isset($seen[$k])) {
                    $seen[$k] = true;
                    $parts[] = $p;
                }
            }

            $fullAddress = implode(', ', $parts);
            $data['address'] = mb_substr($fullAddress, 0, 255);
        }

        // Filter allowed fields and sync 'name'
        $input = Arr::only($data, [
            'email','first_name','middle_name','last_name','contact_no','address',
            'barangay','municipality','province','birth_day','role'
        ]);
        $input['name'] = trim(($input['first_name'] ?? '') . ' ' . ($input['last_name'] ?? ''));

        // Persist
        $user->update($input);

        // --- Rider details update ---
        if (($input['role'] ?? $user->role) === 'rider') {
            $riderData = [];
            // Map frontend fields to DB columns
            if ($request->has('vehicle_mode')) $riderData['vehicle_type'] = $request->input('vehicle_mode');
            if ($request->has('vehicle_color')) $riderData['vehicle_color'] = $request->input('vehicle_color');
            if ($request->has('vehicle_plate')) $riderData['vehicle_model'] = $request->input('vehicle_plate');
            if ($request->has('license_number')) $riderData['license_no'] = $request->input('license_number');
            // You can add more mappings as needed

            if (!empty($riderData)) {
                Rider::updateOrCreate(
                    ['user_id' => $user->id],
                    $riderData
                );
            }
        }

        return response()->json([
            'message' => 'updated',
            'data' => $user->fresh()->makeHidden(['password','remember_token'])
        ], 200);
    }

    public function destroy($id)
    {
        return response()->json(['message' => $this->repo->delete($id)], 200);
    }
}
