<?php

namespace App\Http\Controllers\Api\Profile;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;

class ProfileRepository extends Controller
{
    public function show($id)
    {
        //if error occurs it will direct to catch and not go through the function in try
        try {
            return DB::transaction(function () use ($id) {
                return User::findOrFail($id);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }
    public function update($data, $id)
    {
        //if error occurs it will direct to catch and not go through the function in try
        try {
            return DB::transaction(function () use ($id, $data) {
                $res =  User::findOrFail($id);
                $role = $data['role'];
                unset($data['role']);
                $res->update($data);
                $res->syncRoles([]);
                $res->assignRole($role);
                return 'updated';
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }

    /**
     * Change the user's password after verifying current password.
     */
    public function changePassword($id, $currentPassword, $newPassword)
    {
        try {
            return DB::transaction(function () use ($id, $currentPassword, $newPassword) {
                $user = User::findOrFail($id);
                if (!\Illuminate\Support\Facades\Hash::check($currentPassword, $user->password)) {
                    return 'Current password is incorrect';
                }
                $user->password = \Illuminate\Support\Facades\Hash::make($newPassword);
                $user->save();
                return true;
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
    }
}
