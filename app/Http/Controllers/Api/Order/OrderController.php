<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Arr;

class OrderController extends Controller
{
    private $repo;

    public function __construct(OrderRepository $repo)
    {
        $this->repo = $repo;
    }
    public function index()
    {
        $harvests = Order::all();
         return response()->json($harvests, 200);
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
            'qty' => 'required|numeric|max:255', 
            'variant' => 'required|string|max:255',
            'total_sales' => 'required|numeric|max:1000000',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        //to filter what the system will get only
        $input = Arr::only($data, ['qty', 'variant','total_sales']);

        return response()->json(['message' => $this->repo->store($input)], 200);
    }
    
    public function update(Request $request, $id)
    {
        //variable to get the data without repeating the code
        $data = $request->all();

        //validation of the data
        $validator = Validator::make($data, [
             'qty' => 'required|numeric|max:255', 
            'variant' => 'required|string|max:255',
            'total_sales' => 'required|numeric|max:1000000',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        //to filter what the system will get only
        $input = Arr::only($data, ['qty', 'variant', 'total_sales']);

        return response()->json(['message' => $this->repo->update($input, $id)], 200);
    }
  
    public function show($id)
    {
         // Find the harvest or fail with 404
    $harvest = Order::findOrFail($id);

    // Return as JSON
    return response()->json($harvest);
    }

 

    public function destroy(string $id)
    {
        //
    }
}
