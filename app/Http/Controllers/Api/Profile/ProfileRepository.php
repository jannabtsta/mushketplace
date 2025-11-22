<?php

namespace App\Http\Controllers\Api\Profile;

use App\Models\User;
use App\Models\Admin;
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

                // If any address part is present, rebuild full address "street, barangay, city, province"
                if (array_intersect(array_keys($data), ['address','barangay','municipality','province'])) {
                    $parts = [
                        trim($data['address'] ?? ($res->address ?? '')),
                        trim($data['barangay'] ?? ($res->barangay ?? '')),
                        trim($data['municipality'] ?? ($res->municipality ?? '')),
                        trim($data['province'] ?? ($res->province ?? '')),
                    ];
                    $fullAddress = implode(', ', array_filter($parts, fn ($p) => $p !== ''));
                    $data['address'] = $fullAddress;
                }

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

                // If this user was a newly-invited admin (admin_temp), mark them as normal admin now
                try {
                    $adminRow = Admin::where('username', $user->email)->first();
                    if ($adminRow && $adminRow->role_level === 'admin_temp') {
                        $adminRow->role_level = 'admin';
                        $adminRow->save();
                    }
                } catch (\Throwable $e) {
                    // Non-fatal - we already changed the password; just log if needed
                    // Log::error('Failed to update admin role_level after password change: '.$e->getMessage());
                }

                return true;
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
    }
}
