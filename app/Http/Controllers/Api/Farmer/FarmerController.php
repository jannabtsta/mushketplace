<?php

namespace App\Http\Controllers\Api\Farmer;

use App\Http\Controllers\Controller;
use App\Models\Farmer;

class FarmerController extends Controller
{
    public function index()
    {
        return response()->json(Farmer::all(), 200);
    }
}
