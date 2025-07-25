<?php

namespace App\Http\Controllers\Api\ItemMaster;

use App\Models\User;
use App\Models\ItemMaster;
use Illuminate\Http\Request;
use App\Models\Maintenance\Status;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;

class ItemMasterRepository extends Controller
{
    public function index()
    {
        //if error occurs it will direct to catch and not go through the function in try
        try {
            return DB::transaction(function () {

                return ItemMaster::all();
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
                return ItemMaster::findOrFail($id);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }

    public function store($data)
    {
        //if error occurs it will direct to catch and not go through the function in try
        try {
            return DB::transaction(function () use ($data) {

                return ItemMaster::create($data);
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
                $res =  ItemMaster::findOrFail($id);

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
                $res =  ItemMaster::findOrFail($id);

                return $res->delete($id);
            });
        } catch (\Throwable $th) {
            return 'Error: ' . $th->getMessage();
        }
        return $data;
    }
}
