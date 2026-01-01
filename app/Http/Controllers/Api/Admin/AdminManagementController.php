<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    /**
     * Return list of riders (for Manage Riders UI).
     */
    public function ridersIndex(Request $request)
    {
        $user = $request->user();
        if (!$this->assertSuperAdmin($user)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        // Prefer joining riders table (so UI can show rider_id/status).
        if (Schema::hasTable('riders')) {
            $q = DB::table('riders as r')
                ->join('users as u', 'u.id', '=', 'r.user_id')
                ->select(
                    'r.rider_id',
                    'u.name',
                    'u.email',
                    'u.contact_no',
                    // status may not exist on some schemas
                    ...(Schema::hasColumn('riders', 'status') ? ['r.status'] : [DB::raw("'active' as status")])
                )
                ->orderByDesc('r.rider_id');

            return response()->json($q->get(), 200);
        }

        // Fallback: just list users with rider role
        $rows = User::query()
            ->where('role', 'rider')
            ->select('id', 'name', 'email', 'contact_no')
            ->orderByDesc('id')
            ->get();

        return response()->json($rows, 200);
    }

    /**
     * Invite (create) a rider user and email a temporary password.
     * Request fields:
     * - email (required)
     * - name (optional)
     */
    public function inviteRider(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'name'  => 'nullable|string|max:255',
        ]);

        $user = $request->user();
        if (!$this->assertSuperAdmin($user)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $email = $request->email;
        $name  = $request->name ?? explode('@', $email)[0];

        $tempPassword = Str::random(10);

        $newUser = User::updateOrCreate(
            ['email' => $email],
            [
                'name'              => $name,
                'first_name'        => $name,
                'last_name'         => '',
                'email'             => $email,
                'password'          => Hash::make($tempPassword),
                'role'              => 'rider',
                'email_verified_at' => now(),
            ]
        );

        // ensure riders row exists (so it is a "rider account" in DB)
        if (Schema::hasTable('riders')) {
            $exists = DB::table('riders')->where('user_id', $newUser->id)->exists();
            if (!$exists) {
                $insert = ['user_id' => $newUser->id];

                // match your registration flow: status is numeric
                if (Schema::hasColumn('riders', 'status')) $insert['status'] = 0;

                // keep these non-null-safe defaults if columns exist
                if (Schema::hasColumn('riders', 'vehicle_type')) $insert['vehicle_type'] = '';
                if (Schema::hasColumn('riders', 'vehicle_model')) $insert['vehicle_model'] = '';
                if (Schema::hasColumn('riders', 'vehicle_color')) $insert['vehicle_color'] = '';
                if (Schema::hasColumn('riders', 'license_no')) $insert['license_no'] = '';
                if (Schema::hasColumn('riders', 'vehicle_capacity_kilo')) $insert['vehicle_capacity_kilo'] = 0;
                if (Schema::hasColumn('riders', 'available_capacity_kilo')) $insert['available_capacity_kilo'] = 0;

                if (Schema::hasColumn('riders', 'created_at')) $insert['created_at'] = now();
                if (Schema::hasColumn('riders', 'updated_at')) $insert['updated_at'] = now();

                DB::table('riders')->insert($insert);
            }
        }

        try {
            Mail::raw(
                "You have been invited as a rider. Temporary password: {$tempPassword}\nPlease log in and change your password immediately.",
                function ($message) use ($email) {
                    $message->to($email)->subject('You are invited as Rider - Mushketplace');
                }
            );
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to send email', 'error' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'message' => 'Rider invited, temporary password emailed.']);
    }

    // ...existing code...
}
