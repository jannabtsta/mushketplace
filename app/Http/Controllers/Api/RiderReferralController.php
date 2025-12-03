<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\RiderReferral;
use App\Models\Rider;
use Illuminate\Support\Facades\Validator;

class RiderReferralController extends Controller
{
    // store a new referral code (admin only)
    public function store(Request $request)
    {
        // ensure user is admin
        $user = $request->user();
        if (!$user || ! in_array(($user->role ?? null), ['admin', 'superadmin'])) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }
        // basic validation
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|max:255|unique:rider_referrals,code',
            'name' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

    $ref = RiderReferral::create(['code' => $request->code, 'name' => $request->name ?? null]);

        return response()->json(['status' => 'success', 'data' => $ref], 201);
    }

    // list referral codes (admins)
    public function index(Request $request)
    {
        // allow admin or superadmin
        $user = $request->user();
        if (!$user || ! in_array(($user->role ?? ''), ['admin','superadmin'])) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        // return all referral codes with usage info
        $list = RiderReferral::orderBy('created_at', 'desc')->get()->map(function($ref) {
            // find rider who used this code WITH user relationship
            $rider = Rider::with('user')->where('ref_code', $ref->code)->first();
            
            return [
                'id' => $ref->id,
                'code' => $ref->code,
                'name' => $ref->name,
                'created_at' => $ref->created_at,
                'used' => $rider ? true : false,
                'used_by' => $rider && $rider->user ? [
                    'id' => $rider->id,
                    'name' => $rider->user->name ?? '-',
                    'email' => $rider->user->email ?? '-',
                    'contact' => $rider->user->contact_no ?? '-',
                    'registered_at' => $rider->created_at
                ] : null
            ];
        });
        
        return response()->json(['status' => 'success', 'data' => $list]);
    }

    // NEW: public check endpoint — no auth; verifies code exists and is not used
    public function check(Request $request)
    {
        $code = trim((string)$request->query('code', ''));
        if ($code === '') {
            return response()->json(['available' => false, 'message' => 'Code is required'], 422);
        }

        // code exists in referrals and not used by any rider
        $existsInPool = RiderReferral::where('code', $code)->exists();
        $usedByRider = \App\Models\Rider::where('ref_code', $code)->exists();

        return response()->json([
            'available' => $existsInPool && !$usedByRider
        ], 200);
    }
}
