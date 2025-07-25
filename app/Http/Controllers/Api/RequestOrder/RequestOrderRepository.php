<?php

namespace App\Http\Controllers\Api\RequestOrder;

use App\Models\Setting;
use App\Models\RequestOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;

class RequestOrderRepository extends Controller
{
    public function index()
    {
        //if error occurs it will direct to catch and not go through the function in try
        try {
            return DB::transaction(function () {

                return RequestOrder::all();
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
                return RequestOrder::findOrFail($id);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }

    public function store($data)
    {

        //CONDITION: Before saving the order, determines the total price (qty/qty*selling_price)
        try {
            return DB::transaction(function () use ($data) {

                $setting = Setting::first();

                $data['total_price'] = ($data['qty'] / $setting->qty) * $setting->sell_price;

                return RequestOrder::create($data);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }

    public function update($data, $id)
    {
        //CONDITION: Update qty of order – allowing to edit the qty within just a certain hour, after that, user cant edit the qty
        try {
            return DB::transaction(function () use ($id, $data) {
                $res =  RequestOrder::findOrFail($id);

                return $res->update($data);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }

    public function delete($id)
    {
        //CONDITION: CANCEL order – allowing to CANCEL within just a certain hour, after that, user cant cancel the order
        try {
            return DB::transaction(function () use ($id) {
                $res =  RequestOrder::findOrFail($id);

                return $res->delete($id);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }
}
