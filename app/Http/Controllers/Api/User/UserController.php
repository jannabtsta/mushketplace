<?php

namespace App\Http\Controllers\Api\User;

use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;
use App\Models\User;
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
    }
    public function store(Request $request)
{
    $data = $request->all();

    $validator = Validator::make($data, [
        'email' => 'required|string|email|max:255|unique:users,email',
        'password' => 'required|string|min:8|confirmed', // for password confirmation
        'first_name' => 'required|string|max:255',
        'last_name' => 'required|string|max:255',
        'role' => 'required|string|in:consumer,rider',
    ]);

    if ($validator->fails()) {
        return response()->json(['errors' => $validator->errors()], 422);
    }

    // Hash password before saving
    $data['password'] = bcrypt($data['password']);

    // Optional: default status = 0 (pending)
    $data['status'] = 0;

    // Filter only allowed fields
    $input = Arr::only($data, [
        'email', 'password', 'first_name', 'middle_name', 'last_name',
        'contact_no', 'address', 'barangay', 'municipality', 'province',
        'birth_day', 'role', 'status'
    ]);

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

        //validation of the data
        $validator = Validator::make($data, [
            'email' => 'required|string|max:255|unique:users,email' . $id,
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        //to filter what the system will get only
        $input = Arr::only($data, ['email', 'first_name', 'middle_name', 'last_name', 'contact_no', 'address', 'barangay', 'municipality', 'province', 'birth_day','role',
        'status']);

        return response()->json(['message' => $this->repo->update($input, $id)], 200);
    }

    public function destroy($id)
    {
        return response()->json(['message' => $this->repo->delete($id)], 200);
    }
}
