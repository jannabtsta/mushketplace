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
            ->leftJoin('users', 'users.id', '=', 'orders.consumer_id')
            ->where('orders.consumer_id', $user->id)
            ->orderBy('orders.created_at', 'desc')
            ->select(
                'orders.*',
                'users.delivery_fee as user_delivery_fee',
                'users.delivery_distance_km',
                'users.name as consumer_name',
                'users.address as consumer_address'
            )
            ->get()
            ->map(function ($o) {
                if (isset($o->items) && is_string($o->items)) {
                    $decoded = json_decode($o->items, true);
                    $o->items = $decoded ?? [];
                }
                // Fallback: if delivery_charge not set on order, use user's delivery_fee
                if (!isset($o->delivery_charge) || (float)$o->delivery_charge <= 0) {
                    $o->delivery_charge = (float) ($o->user_delivery_fee ?? 0);
                }
                // Attach minimal consumer info (optional for UI)
                $o->consumer = [
                    'name' => $o->consumer_name ?? null,
                    'address' => $o->consumer_address ?? null,
                    'delivery_fee' => $o->user_delivery_fee ?? null,
                    'delivery_distance_km' => $o->delivery_distance_km ?? null,
                ];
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

        // Always ensure stock is sufficient (for both COD and GCash)
        foreach ($data['items'] as $it) {
            $itemId = $it['item_id'] ?? null;
            $needed = (float) ($it['quantity'] ?? 0);
            if (!$itemId) {
                return response()->json(['message' => 'Invalid item identifier'], 422);
            }
            // force numeric to match DB
            $itemId = is_numeric($itemId) ? (int) $itemId : $itemId;

            $totalAvailable = \DB::table('stocks')
                ->where('item_id', $itemId)
                ->where('qty', '>', 0)
                ->sum('qty');

            if ($totalAvailable < $needed) {
                return response()->json(['message' => "Insufficient stock for item_id {$itemId}. Available: {$totalAvailable}, requested: {$needed}"], 422);
            }
        }

        // Wrap order creation and stock mutation in a transaction
        \DB::beginTransaction();
        try {
            // Prefer provided delivery_charge; fallback to authenticated user's delivery_fee
            $deliveryCharge = array_key_exists('delivery_charge', $data)
                ? (float) $data['delivery_charge']
                : (float) ($request->user()->delivery_fee ?? 0);

            $orderData = [
                'consumer_id' => $consumer_id,
                'payment_method' => $data['payment_method'],
                'total_amount' => $data['total_amount'],
                'delivery_charge' => $deliveryCharge,
                'status' => ($data['payment_method'] === 'gcash') ? 'awaiting_payment' : 'pending',
                'items' => json_encode($data['items']),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $id = \DB::table('orders')->insertGetId($orderData);

            // Deduct stocks (FIFO: oldest stock entries first) for both COD and GCash
            foreach ($data['items'] as $it) {
                $itemId = is_numeric($it['item_id']) ? (int) $it['item_id'] : $it['item_id'];
                $needed = (float) $it['quantity'];

                $stocks = \DB::table('stocks')
                    ->where('item_id', $itemId)
                    ->where('qty', '>', 0)
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($stocks as $s) {
                    if ($needed <= 0) break;

                    $avail = (float) $s->qty;
                    $take = min($avail, $needed);

                    $unit_price = 0.0;
                    if (isset($s->total_sales) && (float)$s->qty > 0) {
                        $unit_price = ((float)$s->total_sales) / ((float)$s->qty);
                    }

                    $newQty = $avail - $take;
                    $newTotalSales = null;
                    if (isset($s->total_sales)) {
                        $newTotalSales = max(0, ((float)$s->total_sales) - ($unit_price * $take));
                    }

                    $updateData = [
                        'qty' => $newQty,
                        'updated_at' => Carbon::now(),
                    ];
                    if (!is_null($newTotalSales)) {
                        $updateData['total_sales'] = $newTotalSales;
                    }

                    \DB::table('stocks')->where('id', $s->id)->update($updateData);

                    $needed -= $take;
                }

                if ($needed > 0) {
                    \DB::rollBack();
                    return response()->json(['message' => "Failed to deduct full quantity for item_id {$itemId} due to concurrent updates"], 409);
                }
            }

            \DB::commit();

            $order = \DB::table('orders')
                ->leftJoin('users', 'users.id', '=', 'orders.consumer_id')
                ->where('orders.id', $id)
                ->select(
                    'orders.*',
                    'users.delivery_fee as user_delivery_fee',
                    'users.delivery_distance_km',
                    'users.name as consumer_name',
                    'users.address as consumer_address'
                )
                ->first();

            if ($order && isset($order->items) && is_string($order->items)) {
                $order->items = json_decode($order->items, true) ?? [];
            }
            if ($order && (!isset($order->delivery_charge) || (float)$order->delivery_charge <= 0)) {
                $order->delivery_charge = (float) ($order->user_delivery_fee ?? 0);
            }
            if ($order) {
                $order->consumer = [
                    'name' => $order->consumer_name ?? null,
                    'address' => $order->consumer_address ?? null,
                    'delivery_fee' => $order->user_delivery_fee ?? null,
                    'delivery_distance_km' => $order->delivery_distance_km ?? null,
                ];
            }

            return response()->json($order, 201);
        } catch (\Exception $e) {
            \DB::rollBack();
            return response()->json(['message' => 'Failed to place order', 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Display a single order (only allow owner or admin depending on your auth logic).
     */
    public function show(Request $request, $id)
    {
        $order = DB::table('orders')
            ->leftJoin('users', 'users.id', '=', 'orders.consumer_id')
            ->where('orders.id', $id)
            ->select(
                'orders.*',
                'users.delivery_fee as user_delivery_fee',
                'users.delivery_distance_km',
                'users.name as consumer_name',
                'users.address as consumer_address'
            )
            ->first();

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
        if (!isset($order->delivery_charge) || (float)$order->delivery_charge <= 0) {
            $order->delivery_charge = (float) ($order->user_delivery_fee ?? 0);
        }
        $order->consumer = [
            'name' => $order->consumer_name ?? null,
            'address' => $order->consumer_address ?? null,
            'delivery_fee' => $order->user_delivery_fee ?? null,
            'delivery_distance_km' => $order->delivery_distance_km ?? null,
        ];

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
