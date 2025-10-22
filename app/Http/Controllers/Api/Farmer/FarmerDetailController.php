<?php

namespace App\Http\Controllers\Api\Farmer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Models\FarmerDetail;

class FarmerDetailController extends Controller
{
    public function index()
    {
        return response()->json(FarmerDetail::all(), 200);
    }

    public function store(Request $request)
    {
        $data = $request->all();
        $validator = Validator::make($data, [
            'user_id' => 'nullable|integer|exists:users,id',
            'business_name' => 'required|string|max:255',
            'business_address' => 'required|string|max:500',
            'barangay' => 'nullable|string|max:255',
            'municipality' => 'nullable|string|max:255',
            'province' => 'nullable|string|max:255',
            'business_contact_no' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // create only a FarmerDetail record. Do not attempt to create a Farmer
        // row here because the `farmers` table requires additional fields
        // (for example `user_id`) and creating it without those will cause
        // a database constraint error which resulted in HTTP 500 earlier.
        $farmerDetail = FarmerDetail::create($data);

        return response()->json($farmerDetail, 201);
    }
}
