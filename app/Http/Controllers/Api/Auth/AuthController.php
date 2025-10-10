<?php

namespace App\Http\Controllers\Api\Auth;

use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Hash;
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
        //variable to get the data without repeating the code
        $data = $request->all();

        //validation of the data
        $validator = Validator::make($data, [
            'email' => 'required|email',
            'password' => 'required|string|min:8',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        //to filter what the system will get only
        $input = Arr::only($data, ['email', 'password']);

        return response()->json(['message' => $this->repo->login($input)], 200);
    }

   

public function register(Request $request)
    {
        $data = $request->all();

        $validator = Validator::make($data, [
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:6|confirmed',
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'contact_no' => 'required|string|max:255',
            'address' => 'required|string|max:500',
            'barangay' => 'required|string|max:255',
            'municipality' => 'required|string|max:255',
            'province' => 'required|string|max:255',
            'birth_day' => 'required|date',
            'role' => 'required|in:admin,consumer,rider,farmer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $user = User::create([
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'contact_no' => $data['contact_no'],
                'address' => $data['address'],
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

         if ($data['user_type'] == 'consumer') {
        Consumer::create([
            'user_id' => $user->id,
            'delivery_address' => $data['delivery_address'],
           
        ]);
    } elseif ($data['user_type'] == 'rider') {
        Rider::create([
            'user_id' => $user->id,
            'vehicle_model' => $data['vehicle_model'],
            'vehicle_type' => $data['vehicle_type'],
            'vehicle_color' => $data['vehicle_color'],
            'license_number' => $data['license_number'],
            'status' => $data['status'],
            'ref_code' => $data['ref_code'],
       
        ]);
    }

    return response()->json(['status' => 'success', 'message' => 'Registered successfully']);
    }
}
