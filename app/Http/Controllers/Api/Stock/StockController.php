<?php

namespace App\Http\Controllers\Api\Stock;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Arr;
use App\Models\Stock;
use App\Models\ItemMaster;

class StockController extends Controller
{
    private $repo;

    public function __construct(StockRepository $repo)
    {
        $this->repo = $repo;
    }

    public function index()
    {
        // totals grouped by item (name/variant) — sums qty and total_sales
        $totals = \DB::table('stocks')
            ->leftJoin('item_masters', 'stocks.item_id', '=', 'item_masters.id')
            ->select(
                'stocks.item_id',
                'item_masters.name as item_name',
                'item_masters.variant as item_variant',
                \DB::raw('MIN(item_masters.variant_image_path) as variant_image_path'),
                \DB::raw('SUM(stocks.qty) as total_qty'),
                \DB::raw('SUM(stocks.total_sales) as total_sales')
            )
            ->groupBy('stocks.item_id', 'item_masters.name', 'item_masters.variant')
            ->get();
    $totals = $totals->map(function ($t) {
    $path = $t->variant_image_path ?? null;
    $t->variant_image_url = $path
        ? asset(str_replace('public/', 'storage/public/', $path))
        : null;
    return $t;
});

        // full history of stock entries with related item and farmer details
        $history = Stock::with(['itemMaster', 'farmer'])
            ->orderBy('created_at', 'desc')
            ->get();
    // Add and link image URL for each item in history
    $history = $history->map(function ($h) {
    if ($h->relationLoaded('itemMaster') && $h->itemMaster) {
        $path = $h->itemMaster->variant_image_path;
        $h->itemMaster->variant_image_url = $path
            ? asset(str_replace('public/', 'storage/public/', $path))
            : null;
    }
    return $h;

    
});
        // return with no-cache headers to prevent stale responses
        return response()
            ->json([
                'totals' => $totals,
                'history' => $history,
            ], 200)
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //variable to get the data without repeating the code
        $data = $request->all();


        //validation of the data
        $validator = Validator::make($data, [
            'qty' => 'required|numeric|min:0.001', 
            'item_id' => 'required|integer|exists:item_masters,id',
            // farmer_id will reference the farmer_details table id
            'farmer_id' => 'nullable|integer|exists:farmer_details,id',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        // compute total_sales using item_master.farmer_price
        $item = \App\Models\ItemMaster::findOrFail($data['item_id']);
        $qty = (float) $data['qty'];
        $total_sales = $qty * (float) $item->farmer_price;

        $input = Arr::only($data, ['qty', 'farmer_id', 'item_id']);
        $input['total_sales'] = $total_sales;
        $input['variant'] = $item->variant ?? $item->name ?? ($data['variant'] ?? null);

        return response()->json(['message' => $this->repo->store($input)], 200);
    }
    
    public function update(Request $request, $id)
    {
        $data = $request->all();

        $validator = Validator::make($data, [
            'qty' => 'required|numeric|min:0.001',
            'item_id' => 'required|integer|exists:item_masters,id',
            'farmer_id' => 'nullable|integer|exists:farmer_details,id',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $item = ItemMaster::findOrFail($data['item_id']);
        $qty = (float) $data['qty'];

        $input = [
            'qty' => $qty,
            'item_id' => $data['item_id'],
            'farmer_id' => $data['farmer_id'] ?? null,
            'total_sales' => $qty * (float) $item->farmer_price,
            'variant' => $item->variant ?? $item->name,
        ];

        return response()->json(['message' => $this->repo->update($input, $id)], 200);
    }
  
    public function show($id)
    {
         // Find the harvest or fail with 404
    $harvest = Stock::findOrFail($id);

    // Return as JSON
    return response()->json($harvest);
    }

    public function destroy(string $id)
    {
        return response()->json(['message' => $this->repo->destroy($id)], 200);
    }
}
