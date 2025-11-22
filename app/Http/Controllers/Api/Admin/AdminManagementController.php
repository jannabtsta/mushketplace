<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use App\Models\User;
use App\Models\Admin;

class AdminManagementController extends Controller
{
    // Check whether current user is superadmin based on admins table
    protected function assertSuperAdmin($user)
    {
        if (!$user) return false;
        $admin = Admin::where('username', $user->email)->first();
        return $admin && $admin->role_level === 'superadmin';
    }

    /**
     * Invite (create) an admin user and email a temporary password.
     * Request fields:
     * - email (required)
     * - name (optional)
     */
    public function invite(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'name' => 'nullable|string|max:255',
        ]);

        $user = $request->user();

        if (!$this->assertSuperAdmin($user)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $email = $request->email;
        $name = $request->name ?? explode('@', $email)[0];

        // generate a temporary password
        $tempPassword = Str::random(10);

        // create or update User with role admin
        $newUser = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'first_name' => $name,
                'last_name' => '',
                'email' => $email,
                'password' => Hash::make($tempPassword),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );

        // mark newly invited admins as "admin_temp" to force password change on first login
        Admin::updateOrCreate(
            ['username' => $email],
            ['role_level' => 'admin_temp']
        );

        // send email with temporary password (reuse simple Mail::raw pattern)
        try {
            Mail::raw("You have been invited as an admin. Temporary password: {$tempPassword}\nPlease log in and change your password immediately.", function ($message) use ($email) {
                $message->to($email)
                        ->subject('You are invited as Admin - Mushketplace');
            });
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to send email', 'error' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'message' => 'Admin invited, temporary password emailed.']);
    }

    /**
     * Return list of admins (username, role_level)
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if (!$this->assertSuperAdmin($user)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        // Return admins directly from admins table. The UI should reflect what is stored here.
        $admins = Admin::all();
        return response()->json($admins, 200);
    }

    // Permission management removed. No updatePermissions endpoint exists.
}
