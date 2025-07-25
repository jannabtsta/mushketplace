<?php

namespace App\Http\Controllers\Api\PostOrder;

use App\Models\Setting;
use App\Models\PostOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;

class PostOrderRepository extends Controller
{
    public function index()
    {
        //if error occurs it will direct to catch and not go through the function in try
        try {
            return DB::transaction(function () {

                return PostOrder::all();
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }

    public function show($id)
    {
        //if error occurs it will direct to catch and not go through the function in try
        try {
            return DB::transaction(function () use ($id) {
                return PostOrder::findOrFail($id);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }

    public function store($data)
    {
//CONDITION: Before saving the order, determines the total price (qty/qty*getting_price(admin price to farmer))
try {
            return DB::transaction(function () use ($data) {

                $setting = Setting::first();
                $data['total_price'] = ($data['qty'] / $setting->qty) * $setting->get_price;

                return PostOrder::create($data);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }

    public function update($data, $id)
    {
        // CONDITION/note: UPDATE - Only Admin can edit the requested qty to farmer, if he wants to add stocks to the warehouse (must make sure the stock will not be wasted)
        try {
            return DB::transaction(function () use ($id, $data) {
                $res =  PostOrder::findOrFail($id);

                return $res->update($data);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }

    public function delete($id)
    {
        //if error occurs it will direct to catch and not go through the function in try
        try {
            return DB::transaction(function () use ($id) {
                $res =  PostOrder::findOrFail($id);

                return $res->delete($id);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }
}
