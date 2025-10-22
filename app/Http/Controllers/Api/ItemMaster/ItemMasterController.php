<?php

namespace App\Http\Controllers\Api\ItemMaster;

use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;

class ItemMasterController extends Controller
{
    private $repo;

    public function __construct(ItemMasterRepository $repo)
    {
        $this->repo = $repo;
    }

    public function index()
    {
        return response()->json(['message' => $this->repo->index()], 200);
    }

    public function show($id)
    {
        return response()->json(['message' => $this->repo->show($id)], 200);
    }
    public function store(Request $request)
    {
        //variable to get the data without repeating the code
        $data = $request->all();

        //validation of the data
        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'variant' => 'nullable|string|max:255',
            'farmer_price' => 'required|numeric',
            'selling_price' => 'nullable|numeric',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        //to filter what the system will get only
        $input = Arr::only($data, ['name', 'variant', 'farmer_price', 'selling_price']);

        return response()->json(['message' => $this->repo->store($input)], 200);
    }

    public function update(Request $request, $id)
    {
        //variable to get the data without repeating the code
        $data = $request->all();

        //validation of the data
        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'variant' => 'nullable|string|max:255',
            'farmer_price' => 'required|numeric',
            'selling_price' => 'nullable|numeric',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        //to filter what the system will get only
        $input = Arr::only($data, ['name', 'variant', 'farmer_price', 'selling_price']);

        return response()->json(['message' => $this->repo->update($input, $id)], 200);
    }

    public function destroy($id)
    {
        return response()->json(['message' => $this->repo->delete($id)], 200);
    }
}
