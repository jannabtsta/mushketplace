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
        return response()->json($this->repo->index(), 200);
    }

    public function show($id)
    {
        return response()->json($this->repo->show($id), 200);
    }
    
    public function store(Request $request)
    {
        //variable to get the data without repeating the code
        $data = $request->all();

        // Capitalize first letter
        if (!empty($data['name']) && is_string($data['name'])) $data['name'] = ucfirst($data['name']);
        if (!empty($data['variant']) && is_string($data['variant'])) $data['variant'] = ucfirst($data['variant']);

        \Log::info('ItemMaster store request:', $data); // DEBUG

        //validation of the data
        $validator = Validator::make($data, [
            'name' => 'nullable|string|max:255',            // CHANGED: now nullable
            'variant' => 'required|string|max:255',         // CHANGED: now required
            'farmer_price' => 'required|numeric',
            'selling_price' => 'nullable|numeric',
        ]);
        if ($validator->fails()) {
            \Log::error('Validation failed:', $validator->errors()->toArray()); // DEBUG
            return response()->json(['errors' => $validator->errors()], 422);
        }
        //to filter what the system will get only
        $input = Arr::only($data, ['name', 'variant', 'farmer_price', 'selling_price']);
        
        \Log::info('Filtered input:', $input); // DEBUG

        try {
            $created = $this->repo->store($input);
            // NEW: auto-generate name if not supplied
            if (empty($created->name) && !empty($created->variant)) {
                $created->name = $created->variant . ' - ' . $created->id;
                $created->save();
            }
            \Log::info('Created item:', (array)$created); // DEBUG
            return response()->json($created, 201);
        } catch (\Exception $e) {
            \Log::error('Store failed:', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]); // DEBUG
            return response()->json(['message' => 'Failed to create item', 'error' => $e->getMessage()], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $data = $request->all();

        // Capitalize first letter
        if (!empty($data['name']) && is_string($data['name'])) $data['name'] = ucfirst($data['name']);
        if (!empty($data['variant']) && is_string($data['variant'])) $data['variant'] = ucfirst($data['variant']);

        // OPTIONAL: allow nullable name during update
        $validator = Validator::make($data, [
            'name' => 'nullable|string|max:255',            // CHANGED
            'variant' => 'nullable|string|max:255',
            'farmer_price' => 'required|numeric',
            'selling_price' => 'nullable|numeric',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        //to filter what the system will get only
        $input = Arr::only($data, ['name', 'variant', 'farmer_price', 'selling_price']);

        return response()->json($this->repo->update($input, $id), 200);
    }

    public function destroy($id)
    {
        return response()->json($this->repo->delete($id), 200);
    }
}
