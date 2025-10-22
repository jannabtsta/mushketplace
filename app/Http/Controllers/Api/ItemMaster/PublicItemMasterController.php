<?php

namespace App\Http\Controllers\Api\ItemMaster;

use App\Http\Controllers\Controller;
use App\Models\ItemMaster;

class PublicItemMasterController extends Controller
{
    public function index()
    {
        return response()->json(ItemMaster::all(), 200);
    }
}
