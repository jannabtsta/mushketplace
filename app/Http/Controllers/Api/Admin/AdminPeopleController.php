<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminPeopleController extends Controller
{
    /**
     * Return grouped people data for admin: users, consumers, riders, farmers.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        // role guard: only admin or superadmin
        if (! in_array($user->role, ['admin', 'superadmin'])) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        // users basic info
        $users = DB::table('users')
            ->select('id','name','email','role','contact_no','created_at')
            ->orderBy('created_at','desc')
            ->get();

        // consumers joined with users (if consumers table exists)
        $consumers = [];
        if (Schema::hasTable('consumers')) {
            $consumers = DB::table('consumers')
                ->leftJoin('users', 'consumers.user_id', '=', 'users.id')
                ->select('consumers.*', 'users.name as user_name', 'users.email as user_email', 'users.contact_no as user_contact')
                ->orderBy('consumers.created_at', 'desc')
                ->get();
        }

        // riders joined with users (if riders table exists)
        $riders = [];
        if (Schema::hasTable('riders')) {
            $riders = DB::table('riders')
                ->leftJoin('users', 'riders.user_id', '=', 'users.id')
                ->select('riders.*', 'users.name as user_name', 'users.email as user_email', 'users.contact_no as user_contact')
                ->orderBy('riders.created_at', 'desc')
                ->get();
        }

        // farmers from farmer_details
        $farmers = [];
        if (Schema::hasTable('farmer_details')) {
            $farmers = DB::table('farmer_details')
                ->select('*')
                ->orderBy('created_at', 'desc')
                ->get();
        }

        return response()->json([
            'users' => $users,
            'consumers' => $consumers,
            'riders' => $riders,
            'farmers' => $farmers,
        ], 200);
    }
}
