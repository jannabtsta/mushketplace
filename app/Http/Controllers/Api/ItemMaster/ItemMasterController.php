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
        $items = $this->repo->index();
        // Add image URL for each item
        foreach ($items as $item) {
            $item->variant_image_url = $item->variant_image_path
                ? asset(str_replace('public/', 'storage/public/', $item->variant_image_path))
                : null;
        }
        return response()->json($items, 200);
    }

    public function show($id)
    {
        return response()->json($this->repo->show($id), 200);
    }
    
    public function store(Request $request)
    {
        $data = $request->all();

        // Capitalize first letter
        if (!empty($data['name']) && is_string($data['name'])) $data['name'] = ucfirst($data['name']);
        if (!empty($data['variant']) && is_string($data['variant'])) $data['variant'] = ucfirst($data['variant']);

        //validation of the data
        $validator = Validator::make($data, [
            'name' => 'nullable|string|max:255',
            'variant' => 'required|string|max:255',
            'farmer_price' => 'required|numeric',
            'selling_price' => 'nullable|numeric',
            'variant_image' => 'nullable|image|max:4096', // NEW: image validation
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $input = Arr::only($data, ['name', 'variant', 'farmer_price', 'selling_price']);

        // Handle image upload
        if ($request->hasFile('variant_image')) {
            $file = $request->file('variant_image');
            $path = $file->store('public/item_variants', 'public');
            $input['variant_image_path'] = $path;
        }

        try {
            $created = $this->repo->store($input);
            // NEW: auto-generate name if not supplied
            if (empty($created->name) && !empty($created->variant)) {
                $created->name = $created->variant . ' - ' . $created->id;
                $created->save();
            }
            // Add image URL to response
            $created->variant_image_url = $created->variant_image_path
                ? asset(str_replace('public/', 'storage/', $created->variant_image_path))
                : null;
            return response()->json($created, 201);
        } catch (\Exception $e) {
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
