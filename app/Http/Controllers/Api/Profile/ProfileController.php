<?php

namespace App\Http\Controllers\Api\Profile;

use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;

class ProfileController extends Controller
{
    private $repo;

    public function __construct(ProfileRepository $repo)
    {
        $this->repo = $repo;
    }

    public function show($id)
    {
        return response()->json(['message' => $this->repo->show($id)], 200);
    }

    public function update(Request $request, $id)
    {
        //variable to get the data without repeating the code
        $data = $request->all();

        //validation of the data
        $validator = Validator::make($data, [
            // FIXED: proper unique rule that ignores current id
            'email' => 'required|string|max:255|unique:users,email,' . $id,
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'role' => 'required'
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        //to filter what the system will get only
        $input = Arr::only($data, ['role', 'email', 'first_name', 'middle_name', 'last_name', 'contact_no', 'address', 'barangay', 'municipality', 'province', 'birth_day', 'business_name', 'business_address', 'business_contact_no']);

        return response()->json(['message' => $this->repo->update($input, $id)], 200);
    }

    /**
     * Change password for authenticated user
     */
    public function changePassword(Request $request)
    {
        $data = $request->only(['current_password', 'password', 'password_confirmation']);

        $validator = Validator::make($data, [
            'current_password' => 'required|string',
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*#?&^._-]).{8,}$/'
            ]
        ], [
            'password.regex' => 'Password must include upper, lower, number, and symbol.'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $res = $this->repo->changePassword($user->id, $data['current_password'], $data['password']);

        if ($res === true) {
            return response()->json(['message' => 'Password updated'], 200);
        }

        return response()->json(['message' => $res], 400);
    }
}
