<?php

namespace App\Http\Controllers\Api\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use App\Models\Maintenance\Status;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthRepository extends Controller
{
    public function login($data)
    {
        //if error occurs it will direct to catch and not go through the function in try
        try {
            return DB::transaction(function () use ($data) {

                if (Auth::attempt(['email' => $data['email'], 'password' => $data['password']])) {
                    Auth::user()->tokens()->delete(); // Revoke all previous tokens
                    $user = Auth::user();
                    $token = $user->createToken('auth_token')->plainTextToken;
                    return [
                        'message' => 'Login successful',
                        'token' => $token,
                        'user' => $user
                    ];
                }
                return 'Wrong credentials';
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }

    public function register($data)
    {
        //if error occurs it will direct to catch and not go through the function in try
        try {
            return DB::transaction(function () use ($data) {

                $data['password'] = Hash::make($data['password']);
                return User::create($data);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }
}
