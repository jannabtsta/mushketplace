<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class OrderController extends Controller
{
    /**
     * Return orders for the authenticated consumer.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $orders = DB::table('orders')
            ->where('consumer_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($o) {
                if (isset($o->items) && is_string($o->items)) {
                    $decoded = json_decode($o->items, true);
                    $o->items = $decoded ?? [];
                }
                return $o;
            });

        return response()->json($orders, 200);
    }

    /**
     * Store a newly created order (consumer pre-order / COD or GCash request).
     */
    public function store(Request $request)
    {
        $data = $request->all();

        $validator = Validator::make($data, [
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.price' => 'nullable|numeric|min:0',
            'payment_method' => 'required|string|in:cod,gcash',
            'total_amount' => 'required|numeric|min:0',
            'delivery_charge' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $consumer_id = $request->user()->id ?? null;
        $now = Carbon::now();

        // 1) If COD, ensure stock is sufficient for each ordered item
        if (($data['payment_method'] ?? '') === 'cod') {
            foreach ($data['items'] as $it) {
                $itemId = $it['item_id'] ?? null;
                $needed = (float) ($it['quantity'] ?? 0);
                if (!$itemId) {
                    return response()->json(['message' => 'Invalid item identifier'], 422);
                }
                $totalAvailable = DB::table('stocks')
                    ->where('item_id', $itemId)
                    ->where('qty', '>', 0)
                    ->sum('qty');

                if ($totalAvailable < $needed) {
                    return response()->json(['message' => "Insufficient stock for item_id {$itemId}. Available: {$totalAvailable}, requested: {$needed}"], 422);
                }
            }
        }

        // Wrap order creation and stock mutation in a transaction
        DB::beginTransaction();
        try {
            $orderData = [
                'consumer_id' => $consumer_id,
                'payment_method' => $data['payment_method'],
                'total_amount' => $data['total_amount'],
                'delivery_charge' => $data['delivery_charge'] ?? 0,
                'status' => ($data['payment_method'] === 'gcash') ? 'awaiting_payment' : 'pending',
                'items' => json_encode($data['items']),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $id = DB::table('orders')->insertGetId($orderData);

            // If COD, deduct stocks (FIFO: oldest stock entries first)
            if ($data['payment_method'] === 'cod') {
                foreach ($data['items'] as $it) {
                    $itemId = $it['item_id'];
                    $needed = (float) $it['quantity'];

                    // get stock rows with positive qty ordered by oldest first
                    $stocks = DB::table('stocks')
                        ->where('item_id', $itemId)
                        ->where('qty', '>', 0)
                        ->orderBy('created_at', 'asc')
                        ->get();

                    foreach ($stocks as $s) {
                        if ($needed <= 0) break;

                        $avail = (float) $s->qty;
                        $take = min($avail, $needed);

                        // compute unit price for this stock row to adjust total_sales proportionally
                        $unit_price = 0.0;
                        if (isset($s->total_sales) && (float)$s->qty > 0) {
                            $unit_price = ((float)$s->total_sales) / ((float)$s->qty);
                        }

                        $newQty = $avail - $take;
                        $newTotalSales = null;
                        if (isset($s->total_sales)) {
                            $newTotalSales = max(0, ((float)$s->total_sales) - ($unit_price * $take));
                        }

                        // update stock row
                        $updateData = [
                            'qty' => $newQty,
                            'updated_at' => Carbon::now(),
                        ];
                        if (!is_null($newTotalSales)) {
                            $updateData['total_sales'] = $newTotalSales;
                        }

                        DB::table('stocks')->where('id', $s->id)->update($updateData);

                        $needed -= $take;
                    }

                    // At this point, needed should be zero because we validated availability earlier
                    if ($needed > 0) {
                        // Should not happen, but guard in case of race conditions
                        DB::rollBack();
                        return response()->json(['message' => "Failed to deduct full quantity for item_id {$itemId} due to concurrent updates"], 409);
                    }
                }
            }

            DB::commit();

            $order = DB::table('orders')->where('id', $id)->first();
            if ($order && isset($order->items) && is_string($order->items)) {
                $order->items = json_decode($order->items, true) ?? [];
            }

            return response()->json($order, 201);
        } catch (\Exception $e) {
            DB::rollBack();
            // Log exception as needed
            return response()->json(['message' => 'Failed to place order', 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Display a single order (only allow owner or admin depending on your auth logic).
     */
    public function show(Request $request, $id)
    {
        $order = DB::table('orders')->where('id', $id)->first();
        if (! $order) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        // optional: ensure the requester owns the order (consumer) or has privilege
        $user = $request->user();
        if ($user && $order->consumer_id && $order->consumer_id != $user->id) {
            // adjust logic if admins need to access
            return response()->json(['message' => 'Forbidden'], 403);
        }

        if (isset($order->items) && is_string($order->items)) {
            $order->items = json_decode($order->items, true) ?? [];
        }

        return response()->json($order, 200);
    }

    /**
     * Upload proof of payment (consumer).
     */
    public function uploadProof(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'proof_of_payment' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'order_id' => 'required|integer|exists:orders,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $order = DB::table('orders')->where('id', $request->order_id)->first();
        if (! $order) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        $user = $request->user();
        if ($user && $order->consumer_id && $order->consumer_id != $user->id) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $file = $request->file('proof_of_payment');
        // store under storage/app/public/order_proofs
        $path = $file->store('public/order_proofs');

        // Convert to public storage path (requires php artisan storage:link)
        $publicPath = str_replace('public/', 'storage/', $path);

        DB::table('orders')->where('id', $order->id)->update([
            'proof_of_payment_path' => $publicPath,
            'status' => 'awaiting_verification',
            'updated_at' => Carbon::now(),
        ]);

        return response()->json(['message' => 'Proof uploaded successfully', 'path' => $publicPath], 200);
    }
}
