<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema; // NEW

class OrderController extends Controller
{
    private const MAX_DELIVERY_FEE = 280.0;
    private const MAX_DELIVERY_DISTANCE_KM = 50;

    // NEW: central evidence path normalizer
    private function normalizeEvidencePaths($raw)
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) return [];
        return array_map(function ($p) {
            if (!$p) return $p;
            // legacy stored: "storage/refund_evidence/..." or new: "refund_evidence/..."
            if (str_starts_with($p, 'http')) return $p;
            if (str_starts_with($p, 'storage/')) {
                return asset($p); // already has storage/
            }
            if (str_starts_with($p, 'refund_evidence/')) {
                // convert to /storage/refund_evidence/...
                return asset('storage/' . $p);
            }
            return asset($p);
        }, $raw);
    }

    // NEW: expire due GCASH orders and return quantities to stock
    public function processExpiredPayments(): void
    {
        $now = Carbon::now();
        $expiredOrders = DB::table('orders')
            ->whereNotNull('payment_expiry')
            ->where('payment_expiry', '<=', $now)
            ->whereIn('status', ['awaiting_payment'])
            ->get();

        foreach ($expiredOrders as $ord) {
            DB::beginTransaction();
            try {
                // decode items
                $items = [];
                if (isset($ord->items) && is_string($ord->items)) {
                    $items = json_decode($ord->items, true) ?: [];
                } elseif (is_array($ord->items)) {
                    $items = $ord->items;
                }

                // For each line, insert returned qty as new stock record (simple restock)
                foreach ($items as $it) {
                    $itemId = $it['item_id'] ?? ($it['id'] ?? null);
                    $qty = (float) ($it['quantity'] ?? 0);
                    if (!$itemId || $qty <= 0) continue;

                    // Attempt to insert as a new available stock row to make quantity available again
                    try {
                        DB::table('stocks')->insert([
                            'item_id' => $itemId,
                            'qty' => $qty,
                            'total_sales' => 0,
                            'created_at' => Carbon::now(),
                            'updated_at' => Carbon::now(),
                        ]);
                    } catch (\Throwable $e) {
                        // If insert fails (schema mismatch), log and continue
                        logger()->error("Failed to restock item {$itemId} for expired order {$ord->id}: " . $e->getMessage());
                    }
                }

                // mark order cancelled and clear expiry to avoid reprocessing
                DB::table('orders')->where('id', $ord->id)->update([
                    'status' => 'cancelled',
                    'payment_expiry' => null,
                    'updated_at' => Carbon::now(),
                ]);

                // NEW: remove any related GCash requests tied to this order
                DB::table('gcash_requests')
                    ->where('order_id', $ord->id)
                    ->delete();

                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                logger()->error("Failed to expire order {$ord->id}: " . $e->getMessage());
            }
        }
    }

    /**
     * Return orders for the authenticated consumer.
     */
    public function index(Request $request)
    {
        // Ensure expired GCash requests are handled before returning orders
        $this->processExpiredPayments();
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $orders = DB::table('orders')
            ->leftJoin('users', 'users.id', '=', 'orders.consumer_id')
            ->leftJoin('consumers', 'consumers.user_id', '=', 'orders.consumer_id')
            // NEW: Join rider info
            ->leftJoin('riders', 'riders.rider_id', '=', 'orders.rider_id')
            ->leftJoin('users as rider_user', 'rider_user.id', '=', 'riders.user_id')
            ->where('orders.consumer_id', $user->id)
            ->orderBy('orders.created_at', 'desc')
            ->select(
                DB::raw('orders.*, COALESCE(orders.delivery_charge, users.delivery_fee, 0) as delivery_charge'),
                'users.delivery_fee as user_delivery_fee',
                'users.delivery_distance_km',
                'users.name as consumer_name',
                'users.address as consumer_address',
                'consumers.delivery_address as consumer_delivery_address',
                // NEW: Select rider fields
                'rider_user.name as rider_name',
                'rider_user.contact_no as rider_contact',
                'riders.vehicle_type as rider_vehicle_type'
            )
            ->get()
            ->map(function ($o) {
                if (isset($o->items) && is_string($o->items)) {
                    $decoded = json_decode($o->items, true);
                    $o->items = $decoded ?? [];
                }

                // NEW: Decode and normalize feedback images for consumer list
                if (isset($o->feedback_images) && is_string($o->feedback_images)) {
                    $paths = json_decode($o->feedback_images, true) ?: [];
                    $o->feedback_images = array_map(function($p) {
                        return str_starts_with($p, 'http') ? $p : asset('storage/' . $p);
                    }, $paths);
                } else {
                    $o->feedback_images = [];
                }

                // delivery_charge is already coalesced by SQL above, but keep defensive fallback
                if (!isset($o->delivery_charge) || (float)$o->delivery_charge <= 0) {
                    $o->delivery_charge = (float) ($o->user_delivery_fee ?? 0);
                }
                
                // NEW: Attach rider object
                if ($o->rider_id) {
                    $o->rider = [
                        'name' => $o->rider_name,
                        'contact' => $o->rider_contact,
                        'vehicle_type' => $o->rider_vehicle_type,
                    ];
                } else {
                    $o->rider = null;
                }

                // Attach minimal consumer info (optional for UI)
                $o->consumer = [
                    'name' => $o->consumer_name ?? null,
                    'address' => $o->consumer_address ?? null,
                    'delivery_address' => $o->consumer_delivery_address ?? null,
                    'delivery_fee' => $o->user_delivery_fee ?? null,
                    'delivery_distance_km' => $o->delivery_distance_km ?? null,
                ];
                $o->delivery_address = $o->consumer_delivery_address ?? $o->consumer_address ?? null;
                // Attach refund fields (ensure proper types)
                if (isset($o->refund_evidence) && is_string($o->refund_evidence)) {
                    $decoded = json_decode($o->refund_evidence, true);
                    // CHANGED: ensure full URLs
                    if (is_array($decoded)) {
                        $o->refund_evidence = array_map(function ($p) {
                            return str_starts_with($p, 'http')
                                ? $p
                                : asset($p); // assumes $p like storage/refund_evidence/abc.jpg
                        }, $decoded);
                    } else {
                        $o->refund_evidence = [];
                    }
                }
                // NEW: normalize proof_of_payment_path to an absolute URL for client use
                if (isset($o->proof_of_payment_path) && $o->proof_of_payment_path) {
                    $o->proof_of_payment_path = str_starts_with($o->proof_of_payment_path, 'http')
                        ? $o->proof_of_payment_path
                        : asset($o->proof_of_payment_path);
                }

                // NEW: normalize qr_code_url to an absolute URL
                if (isset($o->qr_code_url) && $o->qr_code_url) {
                    $o->qr_code_url = str_starts_with($o->qr_code_url, 'http')
                        ? $o->qr_code_url
                        : asset($o->qr_code_url);
                }

                // NORMALIZE: ensure payment_expiry is ISO-8601 (browser-friendly) in PH time
                if (isset($o->payment_expiry) && $o->payment_expiry) {
                    try {
                        $o->payment_expiry = Carbon::parse($o->payment_expiry)->setTimezone('Asia/Manila')->toIso8601String();
                    } catch (\Throwable $e) {
                        // leave original value if parsing fails
                    }
                }

                // NORMALIZE: created_at / updated_at to ISO-8601 Asia/Manila
                if (isset($o->created_at) && $o->created_at) {
                    try { $o->created_at = Carbon::parse($o->created_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
                }
                if (isset($o->updated_at) && $o->updated_at) {
                    try { $o->updated_at = Carbon::parse($o->updated_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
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
            'note_to_seller' => 'nullable|string|max:250', // NEW
            'delivery_instructions' => 'nullable|string|max:250', // NEW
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

            $totalAvailable = DB::table('stocks')
                ->where('item_id', $itemId)
                ->where('qty', '>', 0)
                ->sum('qty');

            if ($totalAvailable < $needed) {
                return response()->json(['message' => "Insufficient stock for item_id {$itemId}. Available: {$totalAvailable}, requested: {$needed}"], 422);
            }
        }

        // Wrap order creation and stock mutation in a transaction
        DB::beginTransaction();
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
                // Do not set payment_expiry here. Expiry will start when admin uploads/sends the QR.
                'status' => ($data['payment_method'] === 'gcash') ? 'awaiting_payment' : 'pending',
                'items' => json_encode($data['items']),
                'note_to_seller' => $data['note_to_seller'] ?? null, // NEW
                'delivery_instructions' => $data['delivery_instructions'] ?? null, // NEW
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $id = DB::table('orders')->insertGetId($orderData);

            // Deduct stocks (FIFO: oldest stock entries first) for both COD and GCash
            foreach ($data['items'] as $it) {
                $itemId = is_numeric($it['item_id']) ? (int) $it['item_id'] : $it['item_id'];
                $needed = (float) $it['quantity'];

                $stocks = DB::table('stocks')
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

                    DB::table('stocks')->where('id', $s->id)->update($updateData);

                    $needed -= $take;
                }

                if ($needed > 0) {
                    DB::rollBack();
                    return response()->json(['message' => "Failed to deduct full quantity for item_id {$itemId} due to concurrent updates"], 409);
                }
            }

            DB::commit();

            $order = DB::table('orders')
                ->leftJoin('users', 'users.id', '=', 'orders.consumer_id')
                ->leftJoin('consumers', 'consumers.user_id', '=', 'orders.consumer_id')
                ->where('orders.id', $id)
                ->select(
                    'orders.*',
                    'users.delivery_fee as user_delivery_fee',
                    'users.delivery_distance_km',
                    'users.name as consumer_name',
                    'users.address as consumer_address',
                    'consumers.delivery_address as consumer_delivery_address'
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
                    'delivery_address' => $order->consumer_delivery_address ?? null,
                    'delivery_fee' => $order->user_delivery_fee ?? null,
                    'delivery_distance_km' => $order->delivery_distance_km ?? null,
                ];
                $order->delivery_address = $order->consumer_delivery_address ?? $order->consumer_address ?? null;
                if (isset($order->proof_of_delivery_path) && $order->proof_of_delivery_path) {
                    $order->proof_of_delivery_path = str_starts_with($order->proof_of_delivery_path, 'http')
                        ? $order->proof_of_delivery_path
                        : asset($order->proof_of_delivery_path);
                }
            }

            return response()->json($order, 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'Failed to place order', 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Display a single order (only allow owner or admin depending on your auth logic).
     */
    public function show(Request $request, $id)
    {
        // ensure expirations applied before showing an order
        $this->processExpiredPayments();
        $order = DB::table('orders')
            ->leftJoin('users', 'users.id', '=', 'orders.consumer_id')
            ->leftJoin('consumers', 'consumers.user_id', '=', 'orders.consumer_id')
            // NEW: Join rider info
            ->leftJoin('riders', 'riders.rider_id', '=', 'orders.rider_id')
            ->leftJoin('users as rider_user', 'rider_user.id', '=', 'riders.user_id')
            ->where('orders.id', $id)
            ->select(
                DB::raw('orders.*, COALESCE(orders.delivery_charge, users.delivery_fee, 0) as delivery_charge'),
                'users.delivery_fee as user_delivery_fee',
                'users.delivery_distance_km',
                'users.name as consumer_name',
                'users.address as consumer_address',
                'consumers.delivery_address as consumer_delivery_address',
                // NEW: Select rider fields
                'rider_user.name as rider_name',
                'rider_user.contact_no as rider_contact',
                'riders.vehicle_type as rider_vehicle_type'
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

        // NEW: Attach rider object
        if ($order->rider_id) {
            $order->rider = [
                'name' => $order->rider_name,
                'contact' => $order->rider_contact,
                'vehicle_type' => $order->rider_vehicle_type,
            ];
        } else {
            $order->rider = null;
        }

        if (isset($order->items) && is_string($order->items)) {
            $order->items = json_decode($order->items, true) ?? [];
        }

        // NEW: Decode and normalize feedback images for single view
        if (isset($order->feedback_images) && is_string($order->feedback_images)) {
            $paths = json_decode($order->feedback_images, true) ?: [];
            $order->feedback_images = array_map(function($p) {
                return str_starts_with($p, 'http') ? $p : asset('storage/' . $p);
            }, $paths);
        } else {
            $order->feedback_images = [];
        }

        if (!isset($order->delivery_charge) || (float)$order->delivery_charge <= 0) {
            $order->delivery_charge = (float) ($order->user_delivery_fee ?? 0);
        }
        // NEW: normalize proof_of_payment_path to an absolute URL for single order view
        if (isset($order->proof_of_payment_path) && $order->proof_of_payment_path) {
            $order->proof_of_payment_path = str_starts_with($order->proof_of_payment_path, 'http')
                ? $order->proof_of_payment_path
                : asset($order->proof_of_payment_path);
        }
        // NEW: normalize qr_code_url to an absolute URL for single order view
        if (isset($order->qr_code_url) && $order->qr_code_url) {
            $order->qr_code_url = str_starts_with($order->qr_code_url, 'http')
                ? $order->qr_code_url
                : asset($order->qr_code_url);
        }
        if (isset($order->refund_evidence) && is_string($order->refund_evidence)) {
            $decoded = json_decode($order->refund_evidence, true);
            $order->refund_evidence = is_array($decoded)
                ? array_map(fn($p) => str_starts_with($p,'http') ? $p : asset($p), $decoded)
                : [];
        }
        // NORMALIZE: payment_expiry to ISO-8601 (browser-friendly)
        if (isset($order->payment_expiry) && $order->payment_expiry) {
            try {
                $order->payment_expiry = Carbon::parse($order->payment_expiry)->setTimezone('Asia/Manila')->toIso8601String();
            } catch (\Throwable $e) { }
        }
        // NORMALIZE: created_at / updated_at to ISO-8601 Asia/Manila
        if (isset($order->created_at) && $order->created_at) {
            try { $order->created_at = Carbon::parse($order->created_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
        }
        if (isset($order->updated_at) && $order->updated_at) {
            try { $order->updated_at = Carbon::parse($order->updated_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
        }
        $order->consumer = [
            'name' => $order->consumer_name ?? null,
            'address' => $order->consumer_address ?? null,
            'delivery_address' => $order->consumer_delivery_address ?? null,
            'delivery_fee' => $order->user_delivery_fee ?? null,
            'delivery_distance_km' => $order->delivery_distance_km ?? null,
        ];
        $order->delivery_address = $order->consumer_delivery_address ?? $order->consumer_address ?? null;

        return response()->json($order, 200);
    }

    /**
     * Upload proof of payment (consumer).
     */
    public function uploadProof(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // CHANGED: allow array of files
            'proof_of_payment' => 'required',
            'proof_of_payment.*' => 'file|mimes:jpg,jpeg,png,pdf|max:5120',
            'order_id' => 'required|integer|exists:orders,id',
            'reference' => 'required|string|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $order = DB::table('orders')->where('id', $request->order_id)->first();
        if (!$order) {
            return response()->json(['message' => 'Order not found'], 404);
        }
        $user = $request->user();
        if ($user && $order->consumer_id && $order->consumer_id != $user->id) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $files = $request->file('proof_of_payment');
        if (!is_array($files)) {
            // Single file fallback
            $files = [$files];
        }

        $storedPaths = [];
        foreach ($files as $file) {
            if (!$file) continue;
            // store on public disk under order_proofs
            $path = $file->store('public/order_proofs', 'public');
            // keep relative storage path in DB column
            $publicPath = str_replace('public/', 'storage/public/', $path);
            $storedPaths[] = $publicPath;
        }
        $primary = $storedPaths[0] ?? null;

        $updateData = [
            // CHANGED: ensure proof is stored in orders.proof_of_payment_path
            'proof_of_payment_path' => $primary,
            'proof_reference' => $request->input('reference'),
            'status' => 'awaiting_verification',
            'updated_at' => Carbon::now(),
        ];
        // Optional extra column if exists
        if (Schema::hasColumn('orders', 'proof_of_payment_paths')) {
            $updateData['proof_of_payment_paths'] = json_encode($storedPaths);
        }

        DB::table('orders')->where('id', $order->id)->update($updateData);

        return response()->json([
            'message' => 'Proof(s) uploaded successfully',
            'path' => $primary ? asset($primary) : null,
            'paths' => array_map(fn($p) => asset($p), $storedPaths),
            'reference' => $request->input('reference')
        ], 200);
    }

    /**
     * Admin: list orders that need rider assignment.
     * Criteria: status pending or paid with no rider.
     */
    public function adminOrdersToAssign(Request $request)
    {
        // expire due payments so admin sees correct pool
        $this->processExpiredPayments();
        $rows = DB::table('orders as o')
            ->leftJoin('users as u', 'u.id', '=', 'o.consumer_id')
            ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
            ->whereNull('o.rider_id')
            ->whereIn('o.status', ['pending', 'paid', 'delivery_failed'])
            ->orderBy('o.created_at', 'desc')
            ->select(
                // coalesce here as well
                DB::raw('o.*, COALESCE(o.delivery_charge, u.delivery_fee, 0) as delivery_charge'),
                'u.name as consumer_name',
                'u.address as consumer_address',
                'c.delivery_address as delivery_address',
                // NEW: include permanent fee flag
                'o.quality_fee_applies'
            )
            ->get()
            ->map(function ($o) {
                // decode items
                if (isset($o->items) && is_string($o->items)) {
                    $decoded = json_decode($o->items, true);
                    $o->items = $decoded ?? [];
                }
                // compute total kg from order items
                $totalKg = 0;
                if (is_array($o->items)) {
                    foreach ($o->items as $it) {
                        $qty = isset($it['quantity']) ? (float)$it['quantity'] : 0;
                        $totalKg += $qty;
                    }
                }
                $o->total_kg = round($totalKg, 3);
                if (!isset($o->delivery_charge) || (float)$o->delivery_charge <= 0) {
                    $o->delivery_charge = (float) ($o->user_delivery_fee ?? 0);
                }
                // NORMALIZE: ensure payment_expiry returned as ISO-8601
                if (isset($o->payment_expiry) && $o->payment_expiry) {
                    try {
                        $o->payment_expiry = Carbon::parse($o->payment_expiry)->setTimezone('Asia/Manila')->toIso8601String();
                    } catch (\Throwable $e) { }
                }
                if (isset($o->created_at) && $o->created_at) {
                    try { $o->created_at = Carbon::parse($o->created_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
                }
                if (isset($o->updated_at) && $o->updated_at) {
                    try { $o->updated_at = Carbon::parse($o->updated_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
                }
                return $o;
            });

        return response()->json($rows, 200);
    }

    /**
     * Admin: list all orders with consumer and rider info.
     */
    public function adminAllOrders(Request $request)
    {
        // expire due payments so admin listing is consistent
        $this->processExpiredPayments();
        $user = $request->user();
        if (!$user || !in_array(($user->role ?? ''), ['admin','superadmin'])) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $rows = DB::table('orders as o')
            ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
            ->leftJoin('riders as r', 'r.rider_id', '=', 'o.rider_id')
            ->leftJoin('users as ur', 'ur.id', '=', 'r.user_id')
            ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
            ->orderBy('o.created_at', 'desc')
            ->select(
                'o.id',
                'o.consumer_id',
                'o.rider_id',
                'o.status',
                'o.payment_method',
                'o.total_amount',
                'o.delivery_charge',
                'o.quality_fee', // NEW: include quality fee
                'o.quality_fee_applies', // NEW: include permanent flag
                'o.items',
                'o.rating',            // ADDED: rating for admin
                'o.feedback_comment',   // ADDED: comment for admin
                'o.feedback_images',    // ADDED: images for admin
                'o.refund_status',
                'o.refund_reason',
                'o.created_at',
                'o.updated_at',
                'o.note_to_seller', // NEW
                'o.delivery_instructions', // NEW
                'o.proof_of_delivery_path', // NEW
                'o.proof_of_payment_path', // NEW
                'uc.name as consumer_name',
                'uc.contact_no as consumer_contact_no', // ADDED: Consumer contact number
                'uc.address as consumer_address',
                'c.delivery_address as delivery_address',
                'uc.delivery_fee as user_delivery_fee',
                'uc.delivery_distance_km as user_delivery_distance_km',
                'ur.name as rider_name',
                'ur.contact_no as rider_contact'
            )
            ->get()
            ->map(function ($o) {
                if (isset($o->items) && is_string($o->items)) {
                    $decoded = json_decode($o->items, true);
                    $o->items = is_array($decoded) ? $decoded : [];
                }

                // NEW: Normalize feedback images
                if (isset($o->feedback_images) && is_string($o->feedback_images)) {
                    $paths = json_decode($o->feedback_images, true) ?: [];
                    $o->feedback_images = array_map(function($p) {
                        return str_starts_with($p, 'http') ? $p : asset('storage/' . $p);
                    }, $paths);
                } else {
                    $o->feedback_images = [];
                }

                $totalKg = 0;
                foreach ($o->items as $it) {
                    $totalKg += (float)($it['quantity'] ?? 0);
                }
                $o->total_kg = round($totalKg, 3);
                // NORMALIZE created_at/updated_at for admin listing
                if (isset($o->created_at) && $o->created_at) {
                    try { $o->created_at = Carbon::parse($o->created_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
                }
                if (isset($o->updated_at) && $o->updated_at) {
                    try { $o->updated_at = Carbon::parse($o->updated_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
                }
                // NEW: Normalize proof paths to be absolute URLs
                if (isset($o->proof_of_delivery_path) && $o->proof_of_delivery_path) {
                    $o->proof_of_delivery_path = str_starts_with($o->proof_of_delivery_path, 'http')
                        ? $o->proof_of_delivery_path
                        : url($o->proof_of_delivery_path);
                }
                if (isset($o->proof_of_payment_path) && $o->proof_of_payment_path) {
                    $o->proof_of_payment_path = str_starts_with($o->proof_of_payment_path, 'http')
                        ? $o->proof_of_payment_path
                        : url($o->proof_of_payment_path);
                }
                return $o;
            });

        return response()->json($rows, 200);
    }

    /**
     * Admin: list riders with capacity info.
     */
    public function listRiders(Request $request)
    {
        $rows = DB::table('riders as r')
            ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->orderBy('u.name')
            ->select(
                'r.rider_id',
                'r.user_id',
                'r.vehicle_type',
                'r.vehicle_model',
                'r.vehicle_color',
                'r.vehicle_capacity_kilo',
                'u.name',
                'u.contact_no'
            )
            ->get()
            ->map(function ($r) {
                // NEW: compute used capacity from active orders
                $activeOrders = DB::table('orders')
                    ->where('rider_id', $r->rider_id)
                    ->whereIn('status', ['assigned','accepted','out_for_delivery'])
                    ->get();

                $used = 0.0;
                foreach ($activeOrders as $o) {
                    if (isset($o->items) && is_string($o->items)) {
                        $items = json_decode($o->items, true) ?: [];
                    } else {
                        $items = is_array($o->items) ? $o->items : [];
                    }
                    foreach ($items as $it) {
                        $used += (float) ($it['quantity'] ?? 0);
                    }
                }
                $capacity = (float) ($r->vehicle_capacity_kilo ?? 0);
                $r->used_capacity_kilo = round($used, 3);
                $r->available_capacity_kilo = round(max($capacity - $used, 0), 3);
                return $r;
            });

        return response()->json($rows, 200);
    }

    /**
     * Admin: assign rider to order with capacity validation.
     */
    public function assignRider(Request $request, $id)
    {
        $data = $request->all();
        $validator = Validator::make($data, [
            'rider_id' => 'required|integer'
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $order = DB::table('orders')->where('id', $id)->first();
        if (!$order) {
            return response()->json(['message' => 'Order not found'], 404);
        }
        if (!in_array($order->status, ['pending', 'paid', 'delivery_failed'], true)) {
            return response()->json(['message' => 'Order must be pending, paid, or delivery_failed before assignment'], 422);
        }
        // CHANGED: allow reassignment only if status is delivery_failed
        if (!is_null($order->rider_id) && $order->status !== 'delivery_failed') {
            return response()->json(['message' => 'Order already assigned'], 409);
        }

        // decode items & compute order kg
        $items = [];
        if (isset($order->items) && is_string($order->items)) {
            $items = json_decode($order->items, true) ?: [];
        } elseif (is_array($order->items)) {
            $items = $order->items;
        }
        $totalKg = 0;
        foreach ($items as $it) {
            $totalKg += (float) ($it['quantity'] ?? 0);
        }

        $rider = DB::table('riders')->where('rider_id', (int)$data['rider_id'])->first();
        if (!$rider) {
            return response()->json(['message' => 'Rider not found'], 404);
        }

        $capacity = (float) ($rider->vehicle_capacity_kilo ?? 0);

        // NEW: compute rider current used capacity
        $activeOrders = DB::table('orders')
            ->where('rider_id', $rider->rider_id)
            ->whereIn('status', ['assigned','accepted','out_for_delivery'])
            ->get();

        $used = 0.0;
        foreach ($activeOrders as $oActive) {
            $oItems = [];
            if (isset($oActive->items) && is_string($oActive->items)) {
                $oItems = json_decode($oActive->items, true) ?: [];
            } elseif (is_array($oActive->items)) {
                $oItems = $oActive->items;
            }
            foreach ($oItems as $itA) {
                $used += (float) ($itA['quantity'] ?? 0);
            }
        }

        $remaining = $capacity - $used;

        if ($capacity > 0 && $totalKg > $remaining) {
            return response()->json([
                'message' => 'Selected rider capacity exceeded',
                'order_required_kg' => round($totalKg, 3),
                'rider_capacity_kg' => round($capacity, 3),
                'rider_used_kg' => round($used, 3),
                'rider_available_kg' => round(max($remaining, 0), 3)
            ], 422);
        }

        DB::table('orders')->where('id', $id)->update([
            'rider_id' => (int)$data['rider_id'],
            'status' => 'assigned',
            'updated_at' => Carbon::now(),
        ]);

        return response()->json([
            'message' => 'Rider assigned successfully',
            'rider_capacity_kg' => round($capacity, 3),
            'rider_used_kg' => round($used + $totalKg, 3),
            'rider_available_kg' => round(max($capacity - ($used + $totalKg), 0), 3)
        ], 200);
    }

    /**
     * Rider: list orders assigned to authenticated rider
     */
    public function riderOrders(Request $request)
    {
        // expire due payments before rider views assigned orders
        $this->processExpiredPayments();
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);

        $rider = DB::table('riders')->where('user_id', $user->id)->first();
        if (!$rider) return response()->json(['message' => 'Rider profile not found'], 404);

        $rows = DB::table('orders as o')
            ->leftJoin('users as u', 'u.id', '=', 'o.consumer_id')
            ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
            ->where('o.rider_id', $rider->rider_id)
            ->orderBy('o.created_at', 'desc')
            ->select(
                DB::raw('o.*, COALESCE(o.delivery_charge, u.delivery_fee, 0) as delivery_charge'),
                'u.name as consumer_name',
                'u.contact_no as consumer_contact',
                'u.address as consumer_address',
                'c.delivery_address as consumer_delivery_address',
                // NEW: include permanent fee flag for rider invoice
                'o.quality_fee_applies'
            )
            ->get()
            ->map(function ($o) {
                if (isset($o->items) && is_string($o->items)) {
                    $decoded = json_decode($o->items, true);
                    $o->items = $decoded ?? [];
                }
                $totalKg = 0;
                if (is_array($o->items)) {
                    foreach ($o->items as $it) {
                        $qty = isset($it['quantity']) ? (float)$it['quantity'] : 0;
                        $totalKg += $qty;
                    }
                }
                $o->total_kg = round($totalKg, 3);
                $o->consumer = [
                    'name' => $o->consumer_name ?? null,
                    'contact' => $o->consumer_contact ?? null,
                    'address' => $o->consumer_delivery_address ?? $o->consumer_address ?? null,
                ];
                if (isset($o->proof_of_delivery_path) && $o->proof_of_delivery_path) {
                    $o->proof_of_delivery_path = str_starts_with($o->proof_of_delivery_path, 'http')
                        ? $o->proof_of_delivery_path
                        : asset($o->proof_of_delivery_path);
                }
                // NEW: normalize payment proof path to absolute URL to avoid /rider/ prefix
                if (isset($o->proof_of_payment_path) && $o->proof_of_payment_path) {
                    $o->proof_of_payment_path = str_starts_with($o->proof_of_payment_path, 'http')
                        ? $o->proof_of_payment_path
                        : asset($o->proof_of_payment_path);
                }
                if (!isset($o->delivery_charge) || (float)$o->delivery_charge <= 0) {
                    $o->delivery_charge = (float) ($o->user_delivery_fee ?? 0);
                }
                // NORMALIZE: ensure payment_expiry returned as ISO-8601
                if (isset($o->payment_expiry) && $o->payment_expiry) {
                    try {
                        $o->payment_expiry = Carbon::parse($o->payment_expiry)->setTimezone('Asia/Manila')->toIso8601String();
                    } catch (\Throwable $e) { }
                }
                if (isset($o->created_at) && $o->created_at) {
                    try { $o->created_at = Carbon::parse($o->created_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
                }
                if (isset($o->updated_at) && $o->updated_at) {
                    try { $o->updated_at = Carbon::parse($o->updated_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
                }
                return $o;
            });

        return response()->json($rows, 200);
    }

    /**
     * Rider: accept an assigned order
     */
    public function riderAccept(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);
        $rider = DB::table('riders')->where('user_id', $user->id)->first();
        if (!$rider) return response()->json(['message' => 'Rider profile not found'], 404);

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order) return response()->json(['message' => 'Order not found'], 404);
        if ((int)$order->rider_id !== (int)$rider->rider_id) return response()->json(['message' => 'Forbidden'], 403);
        if (($order->status ?? '') !== 'assigned') return response()->json(['message' => 'Order cannot be accepted now'], 422);

        DB::table('orders')->where('id', $order->id)->update([
            'status' => 'accepted',
            'updated_at' => Carbon::now(),
        ]);

        return response()->json(['message' => 'Order accepted'], 200);
    }

    /**
     * Rider: decline an assigned order (return to pool)
     */
    public function riderDecline(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);
        $rider = DB::table('riders')->where('user_id', $user->id)->first();
        if (!$rider) return response()->json(['message' => 'Rider profile not found'], 404);

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order) return response()->json(['message' => 'Order not found'], 404);
        if ((int)$order->rider_id !== (int)$rider->rider_id) return response()->json(['message' => 'Forbidden'], 403);
        if (($order->status ?? '') !== 'assigned') return response()->json(['message' => 'Order cannot be declined now'], 422);

        DB::table('orders')->where('id', $order->id)->update([
            'rider_id' => null,
            'status' => 'pending',
            'updated_at' => Carbon::now(),
        ]);

        return response()->json(['message' => 'Order declined and returned to admin pool'], 200);
    }

    /**
     * Rider marks order as dropped off (before uploading proof)
     */
    public function riderDroppedOff(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);
        $rider = DB::table('riders')->where('user_id', $user->id)->first();
        if (!$rider) return response()->json(['message' => 'Rider profile not found'], 404);

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order || (int)$order->rider_id !== (int)$rider->rider_id) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        if (strtolower((string)$order->status) !== 'out_for_delivery') {
            return response()->json(['message' => 'Order must be out_for_delivery first'], 422);
        }

        DB::table('orders')->where('id', $order->id)->update([
            'status' => 'dropped_off',
            'updated_at' => Carbon::now(),
        ]);

        return response()->json(['message' => 'Order marked as dropped off'], 200);
    }

    /**
     * Rider uploads proof of delivery (after dropping off)
     */
    public function uploadDeliveryProof(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);
        $rider = DB::table('riders')->where('user_id', $user->id)->first();
        if (!$rider) return response()->json(['message' => 'Rider profile not found'], 404);

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order || (int)$order->rider_id !== (int)$rider->rider_id) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        if (!in_array(strtolower((string)$order->status), ['out_for_delivery', 'dropped_off'])) {
            return response()->json(['message' => 'Upload allowed only after drop-off'], 422);
        }

        $request->validate([
            'proof' => 'required|array',
            'proof.*' => 'file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $files = $request->file('proof') ?? [];
        $storedPaths = [];
        foreach ($files as $f) {
            if (!$f) continue;
            $path = $f->store('public/delivery_proofs', 'public');
            // CHANGED: match ItemMasterController index logic (public -> storage/public)
            $publicPath = str_replace('public/', 'storage/public/', $path);
            $storedPaths[] = $publicPath;
        }

        $primary = $storedPaths[0] ?? null;

        DB::table('orders')->where('id', $order->id)->update([
            'proof_of_delivery_path' => $primary,
            'proof_of_delivery_uploaded_at' => Carbon::now(),
            'status' => 'dropped_off',
            'updated_at' => Carbon::now(),
        ]);

        return response()->json([
            'message' => 'Proof of delivery uploaded',
            'path' => $primary ? asset($primary) : null,
            'paths' => array_map(fn($p) => asset($p), $storedPaths),
        ], 200);
    }

    /**
     * Rider: marks order as delivered (after uploading proof)
     */
    public function riderDelivered(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);

        $rider = DB::table('riders')->where('user_id', $user->id)->first();
        if (!$rider) return response()->json(['message' => 'Rider profile not found'], 404);

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order) return response()->json(['message' => 'Order not found'], 404);
        if ((int)($order->rider_id ?? 0) !== (int)$rider->rider_id) return response()->json(['message' => 'Forbidden'], 403);

        if (strtolower((string)$order->status) !== 'dropped_off') {
            return response()->json(['message' => 'Mark dropped-off first'], 422);
        }
        if (empty($order->proof_of_delivery_path)) {
            return response()->json(['message' => 'Upload proof of delivery before completing'], 422);
        }
        // NEW: For COD, require payment proof too
        if (strtolower((string)$order->payment_method) === 'cod' && empty($order->proof_of_payment_path)) {
            return response()->json(['message' => 'Upload proof of payment for COD before completing'], 422);
        }

        DB::table('orders')->where('id', $order->id)->update([
            'status' => 'delivered',
            'updated_at' => Carbon::now(),
        ]);

        return response()->json(['message' => 'Order marked as delivered'], 200);
    }

    /**
     * Rider marks order as not delivered
     */
    public function riderNotDelivered(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);

        $rider = DB::table('riders')->where('user_id', $user->id)->first();
        if (!$rider) return response()->json(['message' => 'Rider profile not found'], 404);

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order) return response()->json(['message' => 'Order not found'], 404);
        if ((int)($order->rider_id ?? 0) !== (int)$rider->rider_id) return response()->json(['message' => 'Forbidden'], 403);

        if (strtolower((string)$order->status) !== 'dropped_off') {
            return response()->json(['message' => 'Order must be dropped off first'], 422);
        }
        // NEW: For COD, require payment proof too (as requested parity)
        if (strtolower((string)$order->payment_method) === 'cod' && empty($order->proof_of_payment_path)) {
            return response()->json(['message' => 'Upload proof of payment for COD before marking not delivered'], 422);
        }

        // Compute quality fee: 15% of (subtotal + delivery_charge)
        $items = json_decode($order->items, true) ?: [];
        $subtotal = 0;
        foreach ($items as $it) {
            $subtotal += (float)($it['price'] ?? 0) * (float)($it['quantity'] ?? 0);
        }
        // SAFEGUARD: ensure delivery_charge is set (fallback to user's delivery_fee)
        $userFee = DB::table('users')->where('id', $order->consumer_id)->value('delivery_fee');
        $deliveryCharge = (float)($order->delivery_charge ?? 0);
        if ($deliveryCharge <= 0 && $userFee !== null) {
            $deliveryCharge = (float)$userFee;
        }
        $qualityFee = round(0.15 * ($subtotal + $deliveryCharge), 2);

        DB::table('orders')->where('id', $order->id)->update([
            'status' => 'delivery_failed',
            // REMOVED: 'rider_id' => null (keep rider for history)
            'quality_fee' => $qualityFee,
            'quality_fee_applies' => true, // NEW: permanently mark
            'delivery_charge' => $deliveryCharge, // NEW: persist non-zero delivery charge
            'updated_at' => Carbon::now(),
        ]);

        return response()->json(['message' => 'Order marked as delivery failed; quality fee applied and returned to queue'], 200);
    }

    /**
     * Consumer: submit a refund request (only once, only if delivered).
     * POST /consumer/orders/{id}/refund
     * Fields: reason (string, required), evidence[] (optional files)
     */
    public function consumerRefundRequest(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order) return response()->json(['message' => 'Order not found'], 404);
        if ((int)$order->consumer_id !== (int)$user->id) return response()->json(['message' => 'Forbidden'], 403);
        if (($order->status ?? '') !== 'delivered') return response()->json(['message' => 'Refund allowed only after delivery'], 422);
        if (!empty($order->refund_status)) return response()->json(['message' => 'Refund already requested'], 409);

        // NEW: block refund requests beyond 3 days from drop-off/delivery (or created_at as fallback)
        try {
            $startTs = $order->proof_of_delivery_uploaded_at ?? (($order->status === 'delivered') ? $order->updated_at : null) ?? $order->created_at;
            $start = Carbon::parse($startTs);
            if ($start->diffInHours(Carbon::now()) > 72) {
                return response()->json(['message' => 'Refund window expired (over 3 days from delivery)'], 422);
            }
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Refund window check failed'], 422);
        }

        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|min:5|max:2000',
            'evidence.*' => 'file|mimes:jpg,jpeg,png,pdf|max:4096'
        ]);
        if ($validator->fails()) return response()->json(['errors' => $validator->errors()], 422);

        $paths = [];
        if ($request->hasFile('evidence')) {
            foreach ($request->file('evidence') as $f) {
                $stored = $f->store('public/refund_evidence'); // storage/app/public/refund_evidence/filename
                // Store relative WITHOUT "public/" and WITHOUT "storage/" (new format)
                $relative = str_replace('public/', '', $stored); // refund_evidence/filename
                $paths[] = $relative;
            }
        }

        DB::table('orders')->where('id', $order->id)->update([
            'refund_status' => 'pending',
            'refund_reason' => $request->input('reason'),
            'refund_evidence' => json_encode($paths),
            'updated_at' => Carbon::now(),
        ]);

        return response()->json(['message' => 'Refund request submitted', 'refund_status' => 'pending'], 201);
    }

    // NEW: Submit Feedback
    public function submitFeedback(Request $request, $id)
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
            'images' => 'nullable|array',
            'images.*' => 'file|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);

        $order = Order::findOrFail($id);

        // Ensure the user owns this order
        if (($order->consumer_id ?? null) !== $user->id && ($order->user_id ?? null) !== $user->id) {
             return response()->json(['message' => 'Unauthorized'], 403);
        }

        if (($order->status ?? '') !== 'delivered') {
            return response()->json(['message' => 'Only delivered orders can be rated.'], 403);
        }

        $update = [
            'rating' => (int)$request->input('rating'),
            'feedback_comment' => $request->input('comment'),
            'updated_at' => Carbon::now(),
        ];

        // Save images only if column exists
        if (Schema::hasColumn('orders', 'feedback_images')) {
            $existing = [];
            try {
                $raw = $order->feedback_images ?? null;
                if (is_string($raw)) $existing = json_decode($raw, true) ?: [];
                elseif (is_array($raw)) $existing = $raw;
            } catch (\Throwable $e) {
                $existing = [];
            }

            $newPaths = [];
            if ($request->hasFile('images')) {
                foreach (($request->file('images') ?: []) as $f) {
                    if (!$f) continue;
                    // public disk => storage/feedback_images/...
                    $p = $f->store('feedback_images', 'public'); // feedback_images/filename
                    $newPaths[] = $p;
                }
            }

            // If user uploaded new images, merge (unique). If none uploaded, keep existing.
            if (!empty($newPaths)) {
                $merged = array_values(array_unique(array_merge($existing, $newPaths)));
                $update['feedback_images'] = json_encode($merged);
            } elseif (!empty($existing) && is_null($order->feedback_images)) {
                // no-op; keep whatever is already there (defensive)
                $update['feedback_images'] = json_encode($existing);
            }
        }

        // Use query builder to avoid fillable issues
        DB::table('orders')->where('id', (int)$order->id)->update($update);

        $fresh = DB::table('orders')->where('id', (int)$order->id)->first();

        return response()->json([
            'message' => 'Feedback submitted successfully',
            'order' => $fresh,
        ]);
    }

    public function adminRefundDecision(Request $request, $id)
    {
        $user = $request->user();
        if (!$user || !in_array($user->role, ['admin','superadmin'])) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order) return response()->json(['message' => 'Order not found'], 404);
        if (($order->refund_status ?? '') !== 'pending') return response()->json(['message' => 'No pending refund to decide'], 422);

        $validator = Validator::make($request->all(), [
            'decision' => 'required|in:approve,deny'
        ]);
        if ($validator->fails()) return response()->json(['errors' => $validator->errors()], 422);

        $newStatus = $request->decision === 'approve' ? 'approved' : 'denied';
        DB::table('orders')->where('id', $order->id)->update([
            'refund_status' => $newStatus,
            'updated_at' => Carbon::now(),
        ]);

        return response()->json(['message' => 'Refund '.$newStatus, 'refund_status' => $newStatus], 200);
    }

    /**
     * Admin: refund counts (for badges / polling).
     * GET /admin/refunds/count
     */
    public function adminRefundCounts(Request $request)
    {
        $user = $request->user();
        if (!$user || !in_array(($user->role ?? ''), ['admin','superadmin'])) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $agg = DB::table('orders')
            ->selectRaw("SUM(CASE WHEN refund_status='pending' THEN 1 ELSE 0 END) AS pending")
            ->selectRaw("SUM(CASE WHEN refund_status='approved' THEN 1 ELSE 0 END) AS approved")
            ->selectRaw("SUM(CASE WHEN refund_status='denied' THEN 1 ELSE 0 END) AS denied")
            ->whereNotNull('refund_status')
            ->first();

        return response()->json([
            'pending' => (int)($agg->pending ?? 0),
            'approved' => (int)($agg->approved ?? 0),
            'denied' => (int)($agg->denied ?? 0),
            'total' => (int)(($agg->pending ?? 0) + ($agg->approved ?? 0) + ($agg->denied ?? 0)),
        ], 200);
    }

    /**
     * Admin: list refund requests (default pending).
     * GET /admin/refunds?status=pending|approved|denied|all
     */
    public function adminRefunds(Request $request)
    {
        $user = $request->user();
        if (!$user || !in_array(($user->role ?? ''), ['admin','superadmin'])) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $status = strtolower((string)$request->query('status', 'pending'));
        $q = DB::table('orders as o')
            ->leftJoin('users as u', 'u.id', '=', 'o.consumer_id')
            ->orderBy('o.updated_at', 'desc')
            ->select(
                'o.id',
                'o.consumer_id',
                'o.status',
                'o.total_amount',
                'o.delivery_charge',
                'o.refund_status',
                'o.refund_reason',
                'o.refund_evidence',
                'o.created_at',
                'o.updated_at',
                'u.name as consumer_name',
                'u.email as consumer_email',
                'u.contact_no as consumer_contact_no',
                'u.address as consumer_address'
            )
            ->whereNotNull('o.refund_status')
            // NEW: Exclude reverted orders from this list
            ->where('o.refund_status', '!=', 'reverted');

        if (in_array($status, ['pending','approved','denied'])) {
            $q->where('o.refund_status', $status);
        }

        $rows = $q->get()->map(function ($o) {
            if (isset($o->refund_evidence)) {
                $o->refund_evidence = $this->normalizeEvidencePaths($o->refund_evidence);
            }
            // NORMALIZE timestamps to Asia/Manila ISO-8601
            if (isset($o->created_at) && $o->created_at) {
                try { $o->created_at = Carbon::parse($o->created_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
            }
            if (isset($o->updated_at) && $o->updated_at) {
                try { $o->updated_at = Carbon::parse($o->updated_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
            }
            return $o;
        });

        return response()->json($rows, 200);
    }

    /**
     * Admin: update order status with guarded transitions.
     * POST /admin/orders/{id}/status  { status: packed|out_for_delivery|delivered }
     */
    public function adminUpdateStatus(Request $request, $id)
    {
        $user = $request->user();
        if (!$user || !in_array(($user->role ?? ''), ['admin','superadmin'])) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $payloadStatus = strtolower(trim((string)$request->input('status', '')));
        if (!in_array($payloadStatus, ['packed', 'out_for_delivery', 'delivered'])) {
            return response()->json(['message' => 'Invalid target status'], 422);
        }

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order) return response()->json(['message' => 'Order not found'], 404);

        $current = strtolower((string)($order->status ?? ''));
        $allowed = [
            // CHANGED: packed only from initial states
            'packed' => ['accepted'],
            // CHANGED: out_for_delivery only after rider acceptance
            'out_for_delivery' => ['packed'],
            // CHANGED: delivered only after out_for_delivery
            'delivered' => ['out_for_delivery'],
        ];
        $can = in_array($current, $allowed[$payloadStatus] ?? [], true);

        if (!$can) {
            return response()->json([
                'message' => 'Transition not allowed',
                'from' => $current,
                'to' => $payloadStatus
            ], 422);
        }

        DB::table('orders')->where('id', $order->id)->update([
            'status' => $payloadStatus,
            'updated_at' => Carbon::now(),
        ]);

        // return minimal updated record
        $updated = DB::table('orders')->where('id', $order->id)->first();
        return response()->json($updated, 200);
    }

    /**
     * Admin: revert a refund request (clear refund fields).
     * POST /admin/orders/{id}/refund-revert
     */
    public function adminRefundRevert(Request $request, $id)
    {
        $user = $request->user();
        if (!$user || !in_array(($user->role ?? ''), ['admin','superadmin'])) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order) return response()->json(['message' => 'Order not found'], 404);
        if (is_null($order->refund_status)) {
            return response()->json(['message' => 'No refund to revert'], 422);
        }

        DB::table('orders')->where('id', $order->id)->update([
            // CHANGED: Set status to 'reverted' instead of null to flag it
            'refund_status' => 'reverted',
            'refund_reason' => null,
            'refund_evidence' => null,
            // CHANGED: also revert order status to pending and clear rider so it re-enters assignment pool
            'rider_id' => null,
            'status' => 'pending',
            'updated_at' => Carbon::now(),
        ]);

        return response()->json(['message' => 'Refund reverted; order set to pending and returned to queue'], 200);
    }

    /**
     * Start the payment expiry countdown for a GCash order.
     * Call this when the QR is generated/sent (e.g. admin uploads the QR and emails it).
     * Protected: only admin/superadmin (adjust as needed).
     */
    public function startPaymentExpiry(Request $request, $id)
    {
        $user = $request->user();
        if (!$user || !in_array(($user->role ?? ''), ['admin','superadmin'])) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (! $order) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        if (($order->payment_method ?? '') !== 'gcash') {
            return response()->json(['message' => 'Payment expiry only applies to gcash orders'], 422);
        }

        $expiry = Carbon::now()->addMinutes(15);

        DB::table('orders')->where('id', $order->id)->update([
            'payment_expiry' => $expiry,
            'updated_at' => Carbon::now(),
        ]);

        return response()->json([
            'message' => 'Payment expiry started',
            'order_id' => $order->id,
            // return Manila ISO-8601 with offset
            'payment_expiry' => $expiry->setTimezone('Asia/Manila')->toIso8601String()
        ], 200);
    }

    private static ?array $deliveryRatesCache = null;

    public static function clearDeliveryRateCache(): void
    {
        self::$deliveryRatesCache = null;
    }

    private function getDeliveryRates(): array
    {
        if (self::$deliveryRatesCache !== null) {
            return self::$deliveryRatesCache;
        }

        $row = DB::table('delivery_rates')->orderByDesc('id')->first();
        $base = isset($row->base_rate) ? (float) $row->base_rate : 49.00;
        $perKm = isset($row->per_km_rate) ? (float) $row->per_km_rate : 6.00;

        return self::$deliveryRatesCache = [
            'base_rate' => max($base, 0),
            'per_km_rate' => max($perKm, 0),
        ];
    }

    private function computeDeliveryFee(float $km): float
    {
        $rates = $this->getDeliveryRates();
        if ($km >= self::MAX_DELIVERY_DISTANCE_KM) {
            return self::MAX_DELIVERY_FEE;
        }
        $fee = $rates['base_rate'] + ($km * $rates['per_km_rate']);
        return round(min(max($fee, 0), self::MAX_DELIVERY_FEE), 2);
    }

    // NEW: Rider uploads proof of payment for COD at delivery site
    public function uploadRiderPaymentProof(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthorized'], 401);
        $rider = DB::table('riders')->where('user_id', $user->id)->first();
        if (!$rider) return response()->json(['message' => 'Rider profile not found'], 404);

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order || (int)$order->rider_id !== (int)$rider->rider_id) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        if (strtolower((string)$order->payment_method) !== 'cod') {
            return response()->json(['message' => 'Payment proof is only required for COD orders'], 422);
        }
        if (!in_array(strtolower((string)$order->status), ['out_for_delivery', 'dropped_off'])) {
            return response()->json(['message' => 'Upload allowed only during delivery'], 422);
        }

        $request->validate([
            'proof' => 'required|array',
            'proof.*' => 'file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $files = $request->file('proof') ?? [];
        $storedPaths = [];
        foreach ($files as $f) {
            if (!$f) continue;
            $path = $f->store('public/cod_payment_proofs', 'public');
            $publicPath = str_replace('public/', 'storage/public/', $path);
            $storedPaths[] = $publicPath;
        }
        $primary = $storedPaths[0] ?? null;

        // Store primary path in orders.proof_of_payment_path
        $update = [
            'proof_of_payment_path' => $primary,
            'updated_at' => Carbon::now(),
        ];
        // If multi-path column exists, store array
        if (\Illuminate\Support\Facades\Schema::hasColumn('orders', 'proof_of_payment_paths')) {
            $update['proof_of_payment_paths'] = json_encode($storedPaths);
        }

        DB::table('orders')->where('id', $order->id)->update($update);

        return response()->json([
            'message' => 'COD payment proof uploaded',
            'path' => $primary ? asset($primary) : null,
            'paths' => array_map(fn($p) => asset($p), $storedPaths),
        ], 200);
    }
}
