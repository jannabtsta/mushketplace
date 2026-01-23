<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\DeliveryRateController;
use App\Http\Controllers\Api\RiderReferralController;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\Auth\ForgotPasswordController;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema; // <-- ADD


Route::post('/login', [\App\Http\Controllers\Api\Auth\AuthController::class, 'login'])->name('login');
Route::post('/register', [\App\Http\Controllers\Api\Auth\AuthController::class, 'register']);
Route::apiResource('users', App\Http\Controllers\Api\User\UserController::class);
Route::post('/registration', [\App\Http\Controllers\Api\Auth\AuthController::class, 'register']);

// Pre-validate email before sending OTP
Route::post('/check-email', [\App\Http\Controllers\Api\Auth\EmailVerificationController::class, 'checkEmail']);

// Make final registration public to allow creating the user after accepting terms
Route::post('/final-register-consumer', [\App\Http\Controllers\Api\Auth\AuthController::class, 'finalRegisterConsumer']);

// Public debug endpoint (moved out of auth group)
Route::post('/debug/distance', [\App\Http\Controllers\Api\Auth\AuthController::class, 'debugDistance']);

Route::post('/final-register', [App\Http\Controllers\Api\User\UserController::class, 'store']);
Route::post('/send-otp', [\App\Http\Controllers\Api\Auth\EmailVerificationController::class, 'sendOTP']);
Route::post('/verify-otp', [\App\Http\Controllers\Api\Auth\EmailVerificationController::class, 'verifyOTP']);
Route::apiResource('stocks', App\Http\Controllers\Api\Stock\StockController::class);

// NEW: Public endpoint to fetch available stocks for landing page (no auth required)
Route::get('/public/stocks', function () {
    // Fetch totals grouped by item
    $totals = DB::table('stocks')
        ->join('item_masters', 'stocks.item_id', '=', 'item_masters.id')
        ->select(
            'item_masters.id as item_id',
            'item_masters.name as item_name',
            'item_masters.variant as item_variant',
            'item_masters.selling_price',
            'item_masters.variant_image_path',
            DB::raw('SUM(stocks.qty) as total_qty')
        )
        ->groupBy('item_masters.id', 'item_masters.name', 'item_masters.variant', 'item_masters.selling_price', 'item_masters.variant_image_path')
        ->having(DB::raw('SUM(stocks.qty)'), '>=', 5) // Only show items with at least 5kg stock
        ->get();

    // Add full image URL
    $totals = $totals->map(function ($item) {
        $item->variant_image_url = $item->variant_image_path
            ? url('storage/' . $item->variant_image_path)
            : null;
        return $item;
    });

    return response()->json($totals);
});

//requires user to login first, to not access any data without authentication
Route::middleware(['auth:sanctum'])->group(function () {
    // Define your authenticated routes here

    
    Route::get('/user', function (Request $request) {
        $user = $request->user();
        // If user is a rider, join rider details
        if ($user && $user->role === 'rider') {
            $rider = \DB::table('riders')->where('user_id', $user->id)->first();
            if ($rider) {
                // Attach rider fields (flat, not nested)
                foreach ($rider as $key => $val) {
                    if (!in_array($key, ['id', 'user_id', 'created_at', 'updated_at'])) {
                        $user->$key = $val;
                    }
                }
            }
        }
        return $user;
    });
  //  Route::apiResource('users', App\Http\Controllers\Api\User\UserController::class);
    Route::apiResource('user/profile', App\Http\Controllers\Api\Profile\ProfileController::class)->only(['show', 'update', 'delete']);
    Route::apiResource('status', App\Http\Controllers\Api\Maintenance\Status\StatusController::class);
    

    Route::apiResource('item-masters', App\Http\Controllers\Api\ItemMaster\ItemMasterController::class);
    Route::get('/farmers', [App\Http\Controllers\Api\Farmer\FarmerDetailController::class, 'index']);
  Route::get('/farmer-details', [App\Http\Controllers\Api\Farmer\FarmerDetailController::class, 'index']);
  Route::post('/farmer-details', [App\Http\Controllers\Api\Farmer\FarmerDetailController::class, 'store']);
    
  
  Route::post('/auth/decline-terms', [\App\Http\Controllers\Api\Auth\AuthController::class, 'declineTerms']);


  Route::post('/rider-referrals', [\App\Http\Controllers\Api\RiderReferralController::class, 'store']);
  Route::get('/rider-referrals', [\App\Http\Controllers\Api\RiderReferralController::class, 'index']);


  Route::post('/user/change-password', [App\Http\Controllers\Api\Profile\ProfileController::class, 'changePassword']);


  Route::get('/admins', [App\Http\Controllers\Api\Admin\AdminManagementController::class, 'index']);
  Route::post('/admins/invite', [App\Http\Controllers\Api\Admin\AdminManagementController::class, 'invite']);

  // NEW: Manage Riders (Superadmin) - mirrors admin invite flow
  Route::get('/riders', [App\Http\Controllers\Api\Admin\AdminManagementController::class, 'ridersIndex']);
  Route::post('/riders/invite', [App\Http\Controllers\Api\Admin\AdminManagementController::class, 'inviteRider']);

  // GCash endpoints
  Route::post('/gcash/upload', [App\Http\Controllers\Api\Gcash\GcashController::class, 'uploadQr']);
  Route::post('/gcash/send', [App\Http\Controllers\Api\Gcash\GcashController::class, 'sendQr']);

  Route::post('/gcash/request', function (Request $request) {
        $controller = app()->make(\App\Http\Controllers\Api\Gcash\GcashController::class);
        $response = app()->call([$controller, 'createRequest'], ['request' => $request]);

        try {
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            if ($status !== 200) {
                return $response;
            }

            // Gather minimal context if order_id provided
            $orderId = (int) $request->input('order_id');
            $order = null;
            if ($orderId > 0) {
                $order = DB::table('orders as o')
                    ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                    ->select('o.id', 'o.total_amount', 'o.delivery_charge', 'uc.name as consumer_name', 'uc.contact_no as consumer_contact')
                    ->where('o.id', $orderId)
                    ->first();
            }

            // Fetch admin emails
            $emails = DB::table('users')
                ->whereIn('role', ['admin', 'superadmin'])
                ->whereNotNull('email')
                ->pluck('email')
                ->filter()
                ->unique()
                ->all();

            if (!empty($emails)) {
                $subject = 'New Pending GCash Request';
                $body = "A consumer has requested a GCash QR.\n\n"
                    . "Order ID: " . ($order->id ?? ($orderId ?: 'N/A')) . "\n"
                    . "Consumer: " . ($order->consumer_name ?? 'N/A') . "\n"
                    . "Contact: " . ($order->consumer_contact ?? 'N/A') . "\n"
                    . "Total Amount: ₱" . (isset($order->total_amount) ? number_format((float)$order->total_amount, 2) : 'N/A') . "\n"
                    . "Delivery Charge: ₱" . (isset($order->delivery_charge) ? number_format((float)$order->delivery_charge, 2) : 'N/A') . "\n";

                foreach ($emails as $email) {
                    Mail::raw($body, function ($m) use ($email, $subject) {
                        $m->to($email)->subject($subject);
                    });
                }
            }
        } catch (\Throwable $e) {
            // Silent fail — do not interrupt the original response
            // \Log::error('Admin gcash-request alert failed: '.$e->getMessage());
        }

        return $response;
    });

  Route::get('/gcash/requests', [App\Http\Controllers\Api\Gcash\GcashController::class, 'listRequests']);
  Route::post('/gcash/requests/{id}/upload', [App\Http\Controllers\Api\Gcash\GcashController::class, 'uploadRequestQr']);

    // Consumer orders (MyOrders / PreOrder)
    Route::get('/consumer/orders', [\App\Http\Controllers\Api\Order\OrderController::class, 'index']);
  // CHANGED: wrap order creation to send admin alerts
  Route::post('/consumer/orders', function (Request $request) {
        // Create the order via existing controller
        $controller = app()->make(\App\Http\Controllers\Api\Order\OrderController::class);
        $response = app()->call([$controller, 'store'], ['request' => $request]);

        // Extract order data from JSON response
        try {
            $data = method_exists($response, 'getData') ? $response->getData(true) : null;
            $orderId = is_array($data) ? ($data['id'] ?? null) : null;
            $total = is_array($data) ? ($data['total_amount'] ?? null) : null;
            $pm = is_array($data) ? ($data['payment_method'] ?? null) : null;
            $consumerName = is_array($data) ? ($data['consumer']['name'] ?? $data['user']['name'] ?? null) : null;

            // Fetch admin emails
            $emails = DB::table('users')
                ->whereIn('role', ['admin', 'superadmin'])
                ->whereNotNull('email')
                ->pluck('email')
                ->filter()
                ->unique()
                ->all();

            if (!empty($emails)) {
                $subject = 'New Order Alert';
                $body = "A new order has been placed.\n\n"
                    . "Order ID: " . ($orderId ?? 'N/A') . "\n"
                    . "Consumer: " . ($consumerName ?? 'N/A') . "\n"
                    . "Payment Method: " . (strtoupper((string)$pm) ?: 'N/A') . "\n"
                    . "Total Amount: ₱" . (is_null($total) ? 'N/A' : number_format((float)$total, 2)) . "\n";
                    // . "View Orders: http://127.0.0.1:8000/admin/order-status\n"

                foreach ($emails as $email) {
                    // Send a simple text email
                    Mail::raw($body, function ($m) use ($email, $subject) {
                        $m->to($email)->subject($subject);
                    });
                }
            }
        } catch (\Throwable $e) {
            // Silent fail — do not interrupt order creation response
            // Optionally log: \Log::error('Admin order alert failed: '.$e->getMessage());
        }

        return $response;
    });
  Route::get('/consumer/orders/{id}', [\App\Http\Controllers\Api\Order\OrderController::class, 'show']);
  // Upload proof of payment (used by MyOrders.vue)
  // Route::post('/consumer/upload-proof', [\App\Http\Controllers\Api\Order\OrderController::class, 'uploadProof']);
  Route::post('/consumer/upload-proof', function (Request $request) {
        $controller = app()->make(\App\Http\Controllers\Api\Order\OrderController::class);
        $response = app()->call([$controller, 'uploadProof'], ['request' => $request]);

        try {
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            if ($status !== 200) {
                return $response;
            }

            $orderId = (int) $request->input('order_id');
            if ($orderId <= 0) {
                return $response;
            }

            // Fetch order + consumer context
            $order = DB::table('orders as o')
                ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
                ->where('o.id', $orderId)
                ->select(
                    'o.id',
                    'o.items',
                    'o.total_amount',
                    'o.delivery_charge',
                    'o.proof_reference',
                    'o.payment_method',
                    'uc.name as consumer_name',
                    'uc.contact_no as consumer_contact',
                    'c.delivery_address as consumer_delivery_address'
                )
                ->first();

            if (!$order) {
                return $response;
            }

            // Compute total kg from items for context
            $totalKg = 0;
            if (isset($order->items)) {
                $items = is_string($order->items) ? (json_decode($order->items, true) ?: []) : ($order->items ?: []);
                foreach ($items as $it) {
                    $totalKg += (float) ($it['quantity'] ?? 0);
                }
            }

            // Fetch admin emails
            $emails = DB::table('users')
                ->whereIn('role', ['admin', 'superadmin'])
                ->whereNotNull('email')
                ->pluck('email')
                ->filter()
                ->unique()
                ->all();

            if (!empty($emails)) {
                $subject = 'Proof of Payment Uploaded - Review Required';
                $body = "A customer uploaded a proof of payment and is awaiting admin verification.\n\n"
                    . "Order ID: " . $order->id . "\n"
                    . "Payment Method: " . strtoupper((string)$order->payment_method) . "\n"
                    . "Consumer: " . ($order->consumer_name ?? 'N/A') . "\n"
                    . "Consumer Contact: " . ($order->consumer_contact ?? 'N/A') . "\n"
                    . "Delivery Address: " . ($order->consumer_delivery_address ?? 'N/A') . "\n"
                    . "Total KG: " . number_format($totalKg, 2) . " kg\n"
                    . "Total Amount: ₱" . (is_null($order->total_amount) ? 'N/A' : number_format((float)$order->total_amount, 2)) . "\n"
                    . "Delivery Charge: ₱" . (is_null($order->delivery_charge) ? 'N/A' : number_format((float)$order->delivery_charge, 2)) . "\n"
                    . "Reference: " . ($order->proof_reference ?? 'N/A') . "\n";

                foreach ($emails as $email) {
                    Mail::raw($body, function ($m) use ($email, $subject) {
                        $m->to($email)->subject($subject);
                    });
                }
            }
        } catch (\Throwable $e) {
            // Silent fail — do not interrupt the original response
            // \Log::error('Admin proof-upload alert failed: '.$e->getMessage());
        }

        return $response;
    });

  // NEW: Consumer orders enriched with rider name and contact
  Route::get('/consumer/orders/enriched', function (Request $request) {
    $user = $request->user();
    $rows = DB::table('orders')
        ->where('orders.consumer_id', $user->id) // FIXED: user_id -> consumer_id
        ->leftJoin('riders', 'orders.rider_id', '=', 'riders.rider_id')
        ->leftJoin('users as ru', 'riders.user_id', '=', 'ru.id')
        ->select('orders.*', 'ru.name as rider_name', 'ru.contact_no as rider_contact')
        ->orderByDesc('orders.created_at')
        ->get();
    return response()->json($rows);
});
  // NEW: Admin - orders assignment endpoints

  Route::get('/admin/people', [\App\Http\Controllers\Api\Admin\AdminPeopleController::class, 'index']);

  Route::get('/admin/orders-to-assign', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminOrdersToAssign']);
  Route::get('/admin/riders', [\App\Http\Controllers\Api\Order\OrderController::class, 'listRiders']);

  // CHANGED: wrap rider assignment to send email to rider
  Route::post('/admin/orders/{id}/assign', function (Request $request, $id) {
        // Call existing controller method
        $controller = app()->make(\App\Http\Controllers\Api\Order\OrderController::class);
        $response = app()->call([$controller, 'assignRider'], ['request' => $request, 'id' => $id]);

        // After successful assignment, notify rider via email
        try {
            // Determine if assignRider succeeded (HTTP 200)
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            if ($status !== 200) {
                return $response;
            }

            $riderId = (int) ($request->input('rider_id'));
            if ($riderId <= 0) {
                return $response;
            }

            // Fetch rider user's email and name
            $riderUser = DB::table('riders as r')
                ->join('users as u', 'u.id', '=', 'r.user_id')
                ->where('r.rider_id', $riderId)
                ->select('u.email', 'u.name', 'u.contact_no')
                ->first();

            if (!$riderUser || empty($riderUser->email)) {
                return $response;
            }

            // Fetch order info for context
            $order = DB::table('orders as o')
                ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
                ->where('o.id', (int)$id)
                ->select(
                    'o.id',
                    'o.items',
                    'o.delivery_address',
                    'o.total_amount',
                    'o.delivery_charge',
                    'uc.name as consumer_name',
                    'uc.contact_no as consumer_contact',
                    'c.delivery_address as consumer_delivery_address'
                )
                ->first();

            // Compute total kg from items (if available)
            $totalKg = 0;
            if ($order && isset($order->items)) {
                $items = is_string($order->items) ? (json_decode($order->items, true) ?: []) : ($order->items ?: []);
                foreach ($items as $it) {
                    $totalKg += (float) ($it['quantity'] ?? 0);
                }
            }

            $subject = 'New Assigned Order';
            $body = "Hello " . ($riderUser->name ?: 'Rider') . ",\n\n"
                . "You have been assigned a new order.\n\n"
                . "Order ID: " . $id . "\n"
                . "Consumer: " . ($order->consumer_name ?? 'N/A') . "\n"
                . "Consumer Contact: " . ($order->consumer_contact ?? 'N/A') . "\n"
                . "Delivery Address: " . ($order->consumer_delivery_address ?? $order->delivery_address ?? 'N/A') . "\n"
                . "Total KG: " . (number_format($totalKg, 2)) . " kg\n"
                . "Total Amount: ₱" . (is_null($order->total_amount) ? 'N/A' : number_format((float)$order->total_amount, 2)) . "\n"
                . "Delivery Charge: ₱" . (is_null($order->delivery_charge) ? 'N/A' : number_format((float)$order->delivery_charge, 2)) . "\n\n"
                . "Please prepare for delivery.\n";

            Mail::raw($body, function ($m) use ($riderUser, $subject) {
                $m->to($riderUser->email)->subject($subject);
            });
        } catch (\Throwable $e) {
            // Silent fail to avoid interrupting the assignment flow
            // \Log::error('Rider assignment email failed: '.$e->getMessage());
        }

        return $response;
    });

    // Rider endpoints
    Route::get('/rider/orders', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderOrders']);

    // CHANGED: wrap rider accept to notify admins
    Route::post('/rider/orders/{id}/accept', function (Request $request, $id) {
        // Call existing controller logic
        $controller = app()->make(\App\Http\Controllers\Api\Order\OrderController::class);
        $response = app()->call([$controller, 'riderAccept'], ['request' => $request, 'id' => $id]);

        // After successful acceptance, notify admins
        try {
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            if ($status !== 200) {
                return $response;
            }

            // Current user is rider; fetch rider + order context
            $user = $request->user();
            $rider = DB::table('riders as r')
                ->join('users as u', 'u.id', '=', 'r.user_id')
                ->where('u.id', $user->id)
                ->select('r.rider_id', 'u.name as rider_name', 'u.email as rider_email', 'u.contact_no as rider_contact')
                ->first();

            $order = DB::table('orders as o')
                ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
                ->where('o.id', (int)$id)
                ->select(
                    'o.id',
                    'o.items',
                    'o.delivery_address',
                    'uc.name as consumer_name',
                    'uc.contact_no as consumer_contact',
                    'c.delivery_address as consumer_delivery_address'
                )
                ->first();

            // Compute total kg from items
            $totalKg = 0;
            if ($order && isset($order->items)) {
                $items = is_string($order->items) ? (json_decode($order->items, true) ?: []) : ($order->items ?: []);
                foreach ($items as $it) {
                    $totalKg += (float) ($it['quantity'] ?? 0);
                }
            }

            // Fetch admin emails
            $emails = DB::table('users')
                ->whereIn('role', ['admin', 'superadmin'])
                ->whereNotNull('email')
                ->pluck('email')
                ->filter()
                ->unique()
                ->all();

            if (!empty($emails)) {
                $subject = 'Rider Accepted Order';
                $body = "A rider has accepted an order.\n\n"
                    . "Order ID: " . ($order->id ?? $id) . "\n"
                    . "Rider: " . ($rider->rider_name ?? 'N/A') . "\n"
                    . "Rider Contact: " . ($rider->rider_contact ?? 'N/A') . "\n"
                    . "Consumer: " . ($order->consumer_name ?? 'N/A') . "\n"
                    . "Consumer Contact: " . ($order->consumer_contact ?? 'N/A') . "\n"
                    . "Delivery Address: " . ($order->consumer_delivery_address ?? $order->delivery_address ?? 'N/A') . "\n"
                    . "Total KG: " . number_format($totalKg, 2) . " kg\n";

                foreach ($emails as $email) {
                    Mail::raw($body, function ($m) use ($email, $subject) {
                        $m->to($email)->subject($subject);
                    });
                }
            }
        } catch (\Throwable $e) {
            // Silent fail — do not interrupt the original response
            // \Log::error('Admin rider-accept alert failed: '.$e->getMessage());
        }

        return $response;
    });
    Route::post('/rider/orders/{id}/decline', function (Request $request, $id) {
        $controller = app()->make(\App\Http\Controllers\Api\Order\OrderController::class);
        $response = app()->call([$controller, 'riderDecline'], ['request' => $request, 'id' => $id]);

        try {
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            if ($status !== 200) {
                return $response;
            }

            // Current user is rider; fetch rider + order context
            $user = $request->user();
            $rider = DB::table('riders as r')
                ->join('users as u', 'u.id', '=', 'r.user_id')
                ->where('u.id', $user->id)
                ->select('r.rider_id', 'u.name as rider_name', 'u.contact_no as rider_contact')
                ->first();

            $order = DB::table('orders as o')
                ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
                ->where('o.id', (int)$id)
                ->select(
                    'o.id',
                    'o.items',
                    'o.delivery_address',
                    'uc.name as consumer_name',
                    'uc.contact_no as consumer_contact',
                    'c.delivery_address as consumer_delivery_address'
                )
                ->first();

            if (!$order) {
                return $response;
            }

            // Compute total kg from items for context
            $totalKg = 0;
            if (isset($order->items)) {
                $items = is_string($order->items) ? (json_decode($order->items, true) ?: []) : ($order->items ?: []);
                foreach ($items as $it) {
                    $totalKg += (float) ($it['quantity'] ?? 0);
                }
            }

            // Fetch admin emails
            $emails = DB::table('users')
                ->whereIn('role', ['admin', 'superadmin'])
                ->whereNotNull('email')
                ->pluck('email')
                ->filter()
                ->unique()
                ->all();

            if (!empty($emails)) {
                $subject = 'Rider Declined Order — Reassignment Needed';
                $body = "A rider has declined an order and it has been returned to the pool.\n\n"
                    . "Order ID: " . ($order->id ?? $id) . "\n"
                    . "Rider: " . ($rider->rider_name ?? 'N/A') . "\n"
                    . "Rider Contact: " . ($rider->rider_contact ?? 'N/A') . "\n"
                    . "Consumer: " . ($order->consumer_name ?? 'N/A') . "\n"
                    . "Consumer Contact: " . ($order->consumer_contact ?? 'N/A') . "\n"
                    . "Delivery Address: " . ($order->consumer_delivery_address ?? $order->delivery_address ?? 'N/A') . "\n"
                    . "Total KG: " . number_format($totalKg, 2) . " kg\n\n"
                    . "Please review and assign a rider again.";

                foreach ($emails as $email) {
                    Mail::raw($body, function ($m) use ($email, $subject) {
                        $m->to($email)->subject($subject);
                    });
                }
            }
        } catch (\Throwable $e) {
            // Silent fail — do not interrupt the original response
            // \Log::error('Admin rider-decline alert failed: '.$e->getMessage());
        }

        return $response;
    });
    Route::post('/rider/orders/{id}/dropped-off', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderDroppedOff']);
    Route::post('/rider/orders/{id}/delivery-proof', [\App\Http\Controllers\Api\Order\OrderController::class, 'uploadDeliveryProof']);
    // NEW: Rider upload proof of payment (COD at delivery)
    Route::post('/rider/orders/{id}/payment-proof', [\App\Http\Controllers\Api\Order\OrderController::class, 'uploadRiderPaymentProof']);
    Route::post('/rider/orders/{id}/delivered', function (Request $request, $id) {
        $controller = app()->make(\App\Http\Controllers\Api\Order\OrderController::class);
        $response = app()->call([$controller, 'riderDelivered'], ['request' => $request, 'id' => $id]);

        try {
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            if ($status !== 200) {
                return $response;
            }

            // Fetch order + consumer + rider context
            $order = DB::table('orders as o')
                ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
                ->leftJoin('riders as r', 'r.rider_id', '=', 'o.rider_id')
                ->leftJoin('users as ru', 'ru.id', '=', 'r.user_id')
                ->where('o.id', (int)$id)
                ->select(
                    'o.id',
                    'o.items',
                    'o.delivery_address',
                    'uc.email as consumer_email',
                    'uc.name as consumer_name',
                    'uc.contact_no as consumer_contact',
                    'c.delivery_address as consumer_delivery_address',
                    'ru.name as rider_name',
                    'ru.contact_no as rider_contact'
                )
                ->first();

            if (!$order) {
                return $response;
            }

            // Compute total kg for context
            $totalKg = 0;
            if (isset($order->items)) {
                $items = is_string($order->items) ? (json_decode($order->items, true) ?: []) : ($order->items ?: []);
                foreach ($items as $it) {
                    $totalKg += (float) ($it['quantity'] ?? 0);
                }
            }

            $subject = 'Order Delivered';
            $body = "Good day,\n\n"
                . "Your order has been delivered.\n\n"
                . "Order ID: " . $order->id . "\n"
                . "Rider: " . ($order->rider_name ?? 'N/A') . "\n"
                . "Rider Contact: " . ($order->rider_contact ?? 'N/A') . "\n"
                . "Delivery Address: " . ($order->consumer_delivery_address ?? $order->delivery_address ?? 'N/A') . "\n"
                . "Total KG: " . number_format($totalKg, 2) . " kg\n\n"
                . "Thank you for ordering with Mushketplace.";

            // Send to consumer (if email exists)
            if (!empty($order->consumer_email)) {
                Mail::raw($body, function ($m) use ($order, $subject) {
                    $m->to($order->consumer_email)->subject($subject);
                });
            }

            // Fetch admin emails and send the same message
            $adminEmails = DB::table('users')
                ->whereIn('role', ['admin', 'superadmin'])
                ->whereNotNull('email')
                ->pluck('email')
                ->filter()
                ->unique()
                ->all();

            foreach ($adminEmails as $email) {
                Mail::raw($body, function ($m) use ($email, $subject) {
                    $m->to($email)->subject($subject);
                });
            }
        } catch (\Throwable $e) {
            // Silent fail — do not interrupt original response
            // \Log::error('Delivery email failed: '.$e->getMessage());
        }

        return $response;
    });
    Route::post('/rider/orders/{id}/not-delivered', function (Request $request, $id) {
        $controller = app()->make(\App\Http\Controllers\Api\Order\OrderController::class);
        $response = app()->call([$controller, 'riderNotDelivered'], ['request' => $request, 'id' => $id]);

        try {
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            if ($status !== 200) {
                return $response;
            }

            // Fetch order + consumer + rider context
            $order = DB::table('orders as o')
                ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
                ->leftJoin('riders as r', 'r.rider_id', '=', 'o.rider_id')
                ->leftJoin('users as ru', 'ru.id', '=', 'r.user_id')
                ->where('o.id', (int)$id)
                ->select(
                    'o.id',
                    'o.items',
                    'o.delivery_address',
                    'o.delivery_charge',
                    'o.total_amount',
                    'uc.email as consumer_email',
                    'uc.name as consumer_name',
                    'uc.contact_no as consumer_contact',
                    'c.delivery_address as consumer_delivery_address',
                    'ru.name as rider_name',
                    'ru.contact_no as rider_contact'
                )
                ->first();

            if (!$order) {
                return $response;
            }

            // Compute total kg
            $totalKg = 0;
            if (isset($order->items)) {
                $items = is_string($order->items) ? (json_decode($order->items, true) ?: []) : ($order->items ?: []);
                foreach ($items as $it) {
                    $totalKg += (float) ($it['quantity'] ?? 0);
                }
            }

            // Email consumer
            if (!empty($order->consumer_email)) {
                $subjectC = 'Delivery Failed — Please Check My Orders';
                $bodyC = "Hello " . ($order->consumer_name ?: 'Customer') . ",\n\n"
                    . "Unfortunately, your delivery attempt has failed.\n\n"
                    . "Order ID: " . $order->id . "\n"
                    . "Total KG: " . number_format($totalKg, 2) . " kg\n"
                    . "Total Amount: ₱" . (is_null($order->total_amount) ? 'N/A' : number_format((float)$order->total_amount, 2)) . "\n"
                    . "Delivery Charge: ₱" . (is_null($order->delivery_charge) ? 'N/A' : number_format((float)$order->delivery_charge, 2)) . "\n\n"
                    . "Please check the status of your order in My Orders. You can also communicate with the seller by pressing the Chat button.";
                Mail::raw($bodyC, function ($m) use ($order, $subjectC) {
                    $m->to($order->consumer_email)->subject($subjectC);
                });
            }

            // Email admins
            $adminEmails = DB::table('users')
                ->whereIn('role', ['admin', 'superadmin'])
                ->whereNotNull('email')
                ->pluck('email')
                ->filter()
                ->unique()
                ->all();

            if (!empty($adminEmails)) {
                $subjectA = 'Delivery Failed — Action Required';
                $bodyA = "A rider has marked an order as delivery failed.\n\n"
                    . "Order ID: " . $order->id . "\n"
                    . "Rider: " . ($order->rider_name ?? 'N/A') . "\n"
                    . "Rider Contact: " . ($order->rider_contact ?? 'N/A') . "\n"
                    . "Consumer: " . ($order->consumer_name ?? 'N/A') . "\n"
                    . "Consumer Contact: " . ($order->consumer_contact ?? 'N/A') . "\n"
                    . "Delivery Address: " . ($order->consumer_delivery_address ?? $order->delivery_address ?? 'N/A') . "\n"
                    . "Total KG: " . number_format($totalKg, 2) . " kg\n"
                    . "Total Amount: ₱" . (is_null($order->total_amount) ? 'N/A' : number_format((float)$order->total_amount, 2)) . "\n"
                    . "Delivery Charge: ₱" . (is_null($order->delivery_charge) ? 'N/A' : number_format((float)$order->delivery_charge, 2)) . "\n\n"
                    . "Please check Order #" . $order->id . " and reach out to the customer via clicking the Chat button.";
                foreach ($adminEmails as $email) {
                    Mail::raw($bodyA, function ($m) use ($email, $subjectA) {
                        $m->to($email)->subject($subjectA);
                    });
                }
            }
        } catch (\Throwable $e) {
            // Silent fail — do not interrupt original response
            // \Log::error('Delivery failed email notifications error: '.$e->getMessage());
        }

        return $response;
    });

    // Consumer refund request
    Route::post('/consumer/orders/{id}/refund', function (Request $request, $id) {
        // FIXED: correct namespace so refund_status='pending' is actually saved
        $controller = app()->make(\App\Http\Controllers\Api\Order\OrderController::class);
        $response = app()->call([$controller, 'consumerRefundRequest'], ['request' => $request, 'id' => $id]);

        // Notify admins on successful refund creation (201)
        try {
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            if ($status !== 201) {
                return $response;
            }

            // Fetch order + consumer context
            $order = DB::table('orders as o')
                ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
                ->leftJoin('riders as r', 'r.rider_id', '=', 'o.rider_id')
                ->leftJoin('users as ru', 'ru.id', '=', 'r.user_id')
                ->where('o.id', (int)$id)
                ->select(
                    'o.id',
                    'o.items',
                    'o.total_amount',
                    'o.delivery_charge',
                    'o.refund_reason',
                    'uc.name as consumer_name',
                    'uc.email as consumer_email',
                    'uc.contact_no as consumer_contact',
                    'c.delivery_address as consumer_delivery_address',
                    'ru.name as rider_name',
                    'ru.contact_no as rider_contact'
                )
                ->first();

            if (!$order) {
                return $response;
            }

            // Compute total kg from items
            $totalKg = 0;
            if (isset($order->items)) {
                $items = is_string($order->items) ? (json_decode($order->items, true) ?: []) : ($order->items ?: []);
                foreach ($items as $it) {
                    $totalKg += (float) ($it['quantity'] ?? 0);
                }
            }

            // Fetch admin emails
            $emails = DB::table('users')
                ->whereIn('role', ['admin', 'superadmin'])
                ->whereNotNull('email')
                ->pluck('email')
                ->filter()
                ->unique()
                ->all();

            if (!empty($emails)) {
                $subject = 'Revert Order Request';
                $body = "A consumer has requested to revert an order.\n\n"
                    . "Order ID: " . $order->id . "\n"
                    . "Consumer: " . ($order->consumer_name ?? 'N/A') . "\n"
                    . "Consumer Contact: " . ($order->consumer_contact ?? 'N/A') . "\n"
                    . "Delivery Address: " . ($order->consumer_delivery_address ?? 'N/A') . "\n"
                    . "Total KG: " . number_format($totalKg, 2) . " kg\n"
                    . "Total Amount: ₱" . (is_null($order->total_amount) ? 'N/A' : number_format((float)$order->total_amount, 2)) . "\n"
                    . "Delivery Charge: ₱" . (is_null($order->delivery_charge) ? 'N/A' : number_format((float)$order->delivery_charge, 2)) . "\n"
                    . "Reason: " . ($order->refund_reason ?? 'N/A') . "\n";

                foreach ($emails as $email) {
                    Mail::raw($body, function ($m) use ($email, $subject) {
                        $m->to($email)->subject($subject);
                    });
                }
            }
        } catch (\Throwable $e) {
            // Silent fail — do not interrupt the original response
            // \Log::error('Admin revert-order alert failed: '.$e->getMessage());
        }

        return $response;
    });

    // NEW: Admin refund revert endpoint (AdminRefunds.vue calls this after approve)
    Route::post('/admin/orders/{id}/refund-revert', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefundRevert']);

    // NEW: Feedback route (added to existing OrderController)
    Route::post('/consumer/orders/{id}/feedback', [\App\Http\Controllers\Api\Order\OrderController::class, 'submitFeedback']);

    // Admin refund decision
    // Route::post('/admin/orders/{id}/refund-decision', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefundDecision']);
    Route::post('/admin/orders/{id}/refund-decision', function (Request $request, $id) {
        $controller = app()->make(\App\Http\Controllers\Api\Order\OrderController::class);
        $response = app()->call([$controller, 'adminRefundDecision'], ['request' => $request, 'id' => $id]);

        try {
            $statusCode = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            if ($statusCode !== 200) {
                return $response;
            }

            $decision = strtolower((string)$request->input('decision', ''));
            if (!in_array($decision, ['approve', 'deny'], true)) {
                return $response;
            }

            // Fetch order + consumer info
            $order = DB::table('orders as o')
                ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
                ->where('o.id', (int)$id)
                ->select(
                    'o.id',
                    'o.items',
                    'o.status',
                    'uc.email as consumer_email',
                    'uc.name as consumer_name',
                    'uc.contact_no as consumer_contact',
                    'c.delivery_address as consumer_delivery_address'
                )
                ->first();

            if (!$order || empty($order->consumer_email)) {
                return $response;
            }

            // Compute total kg (optional context)
            $totalKg = 0;
            if (isset($order->items)) {
                $items = is_string($order->items) ? (json_decode($order->items, true) ?: []) : ($order->items ?: []);
                foreach ($items as $it) {
                    $totalKg += (float) ($it['quantity'] ?? 0);
                }
            }

            if ($decision === 'approve') {
                $subject = 'Your Order Will Be Reverted to Pending';
                $body = "Hello " . ($order->consumer_name ?: 'Customer') . ",\n\n"
                    . "Your Revert Order Request has been approved. The order will return to Pending status and re-enter processing.\n\n"
                    . "Order ID: " . $order->id . "\n"
                    . "Delivery Address: " . ($order->consumer_delivery_address ?? 'N/A') . "\n"
                    . "Total KG: " . number_format($totalKg, 2) . " kg\n\n"
                    . "You will be notified of further updates.";
            } else {
                $subject = 'Revert Order Request Denied';
                $body = "Hello " . ($order->consumer_name ?: 'Customer') . ",\n\n"
                    . "Your Revert Order Request has been denied. The order will still go through.\n\n"
                    . "Order ID: " . $order->id . "\n"
                    . "Delivery Address: " . ($order->consumer_delivery_address ?? 'N/A') . "\n"
                    . "Total KG: " . number_format($totalKg, 2) . " kg\n\n"
                    . "Thank you for your understanding.";
            }

            Mail::raw($body, function ($m) use ($order, $subject) {
                $m->to($order->consumer_email)->subject($subject);
            });
        } catch (\Throwable $e) {
            // Silent fail — do not interrupt admin flow
            // \Log::error('Refund decision email failed: '.$e->getMessage());
        }

        return $response;
    });

    // NEW: Admin refunds endpoints (list + counts)
    Route::get('/admin/refunds', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefunds']);
    Route::get('/admin/refunds/count', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefundCounts']);
    Route::get('/admin/orders', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminAllOrders']);
    Route::post('/admin/orders/{id}/status', function (Request $request, $id) {
        $target = strtolower(trim((string)$request->input('status', '')));
        $controller = app()->make(\App\Http\Controllers\Api\Order\OrderController::class);
        $response = app()->call([$controller, 'adminUpdateStatus'], ['request' => $request, 'id' => $id]);

        // Notify rider when 'packed' (already added)
        try {
            $statusCode = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            if ($statusCode !== 200) {
                return $response;
            }

            if ($target === 'packed') {
                // existing packed notification block
                // Fetch order + rider user info
                $order = DB::table('orders as o')
                    ->leftJoin('riders as r', 'r.rider_id', '=', 'o.rider_id')
                    ->leftJoin('users as ru', 'ru.id', '=', 'r.user_id')
                    ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                    ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
                    ->where('o.id', (int)$id)
                    ->select(
                        'o.id',
                        'o.items',
                        'o.delivery_address',
                        'uc.name as consumer_name',
                        'uc.contact_no as consumer_contact',
                        'c.delivery_address as consumer_delivery_address',
                        'ru.email as rider_email',
                        'ru.name as rider_name'
                    )
                    ->first();

                if (!$order || empty($order->rider_email)) {
                    return $response;
                }

                // Compute total kg from items
                $totalKg = 0;
                if (isset($order->items)) {
                    $items = is_string($order->items) ? (json_decode($order->items, true) ?: []) : ($order->items ?: []);
                    foreach ($items as $it) {
                        $totalKg += (float) ($it['quantity'] ?? 0);
                    }
                }

                $subject = 'Package Ready for Pickup';
                $body = "Hello " . ($order->rider_name ?: 'Rider') . ",\n\n"
                    . "The package for your assigned order is now packed and ready for pickup.\n\n"
                    . "Order ID: " . $order->id . "\n"
                    . "Consumer: " . ($order->consumer_name ?? 'N/A') . "\n"
                    . "Consumer Contact: " . ($order->consumer_contact ?? 'N/A') . "\n"
                    . "Pickup/Delivery Address: " . ($order->consumer_delivery_address ?? $order->delivery_address ?? 'N/A') . "\n"
                    . "Total KG: " . number_format($totalKg, 2) . " kg\n\n"
                    . "Please proceed to pick up the package.";

                Mail::raw($body, function ($m) use ($order, $subject) {
                    $m->to($order->rider_email)->subject($subject);
                });
            }

            // NEW: notify consumer when marked 'out_for_delivery'
            if ($target === 'out_for_delivery') {
                // Fetch order + consumer info
                $order = DB::table('orders as o')
                    ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                    ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
                    ->leftJoin('riders as r', 'r.rider_id', '=', 'o.rider_id')
                    ->leftJoin('users as ru', 'ru.id', '=', 'r.user_id')
                    ->where('o.id', (int)$id)
                    ->select(
                        'o.id',
                        'o.items',
                        'o.delivery_address',
                        'uc.email as consumer_email',
                        'uc.name as consumer_name',
                        'uc.contact_no as consumer_contact',
                        'c.delivery_address as consumer_delivery_address',
                        'ru.name as rider_name',
                        'ru.contact_no as rider_contact'
                    )
                    ->first();

                if ($order && !empty($order->consumer_email)) {
                    // Compute total kg
                    $totalKg = 0;
                    if (isset($order->items)) {
                        $items = is_string($order->items) ? (json_decode($order->items, true) ?: []) : ($order->items ?: []);
                        foreach ($items as $it) {
                            $totalKg += (float) ($it['quantity'] ?? 0);
                        }
                    }

                    $subject = 'Your Order Is Out for Delivery';
                    $body = "Hello " . ($order->consumer_name ?: 'Customer') . ",\n\n"
                        . "Your order is now out for delivery.\n\n"
                        . "Order ID: " . $order->id . "\n"
                        . "Rider: " . ($order->rider_name ?? 'N/A') . "\n"
                        . "Rider Contact: " . ($order->rider_contact ?? 'N/A') . "\n"
                        . "Delivery Address: " . ($order->consumer_delivery_address ?? $order->delivery_address ?? 'N/A') . "\n"
                        . "Total KG: " . number_format($totalKg, 2) . " kg\n\n"
                        . "Please keep your phone available for coordination.";

                    Mail::raw($body, function ($m) use ($order, $subject) {
                        $m->to($order->consumer_email)->subject($subject);
                    });
                }
            }
        } catch (\Throwable $e) {
            // Silent fail — do not interrupt status update flow
            // \Log::error('Out-for-delivery email failed: '.$e->getMessage());
        }

        return $response;
    });
    Route::post('/gcash/orders/{id}/verify', function (Request $request, $id) {
        $controller = app()->make(\App\Http\Controllers\Api\Gcash\GcashController::class);
        $response = app()->call([$controller, 'verifyOrderProof'], ['request' => $request, 'id' => $id]);

        try {
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
            if ($status !== 200) {
                return $response;
            }

            // Fetch order + consumer context
            $order = DB::table('orders as o')
                ->leftJoin('users as uc', 'uc.id', '=', 'o.consumer_id')
                ->leftJoin('consumers as c', 'c.user_id', '=', 'o.consumer_id')
                ->where('o.id', (int)$id)
                ->select(
                    'o.id',
                    'o.items',
                    'o.delivery_charge',
                    'uc.email as consumer_email',
                    'uc.name as consumer_name',
                    'uc.contact_no as consumer_contact',
                    'c.delivery_address as consumer_delivery_address',
                    'o.total_amount'
                )
                ->first();

            if (!$order || empty($order->consumer_email)) {
                return $response;
            }

            // Compute total kg (optional context)
            $totalKg = 0;
            if (isset($order->items)) {
                $items = is_string($order->items) ? (json_decode($order->items, true) ?: []) : ($order->items ?: []);
                foreach ($items as $it) {
                    $totalKg += (float) ($it['quantity'] ?? 0);
                }
            }

            $subject = 'Payment Verified — Order Processing';
            $body = "Hello " . ($order->consumer_name ?: 'Customer') . ",\n\n"
                . "We have verified your GCash payment. Your order is now processing.\n\n"
                . "Order ID: " . $order->id . "\n"
                . "Delivery Address: " . ($order->consumer_delivery_address ?? 'N/A') . "\n"
                . "Total KG: " . number_format($totalKg, 2) . " kg\n"
                . "Total Amount: ₱" . (is_null($order->total_amount) ? 'N/A' : number_format((float)$order->total_amount, 2)) . "\n"
                . "Delivery Charge: ₱" . (is_null($order->delivery_charge) ? 'N/A' : number_format((float)$order->delivery_charge, 2)) . "\n\n"
                . "We will update you once a rider is assigned.";

            Mail::raw($body, function ($m) use ($order, $subject) {
                $m->to($order->consumer_email)->subject($subject);
            });
        } catch (\Throwable $e) {
            // Silent fail — do not interrupt admin flow
            // \Log::error('Verify proof consumer email failed: '.$e->getMessage());
        }

        return $response;
    });

    // NEW: Register missing reject route to fix 404
    Route::post('/gcash/orders/{id}/reject', [\App\Http\Controllers\Api\Gcash\GcashController::class, 'rejectOrderProof']);

    // NEW: Chat routes for orders
    Route::get('/orders/{id}/chat', [\App\Http\Controllers\Api\ChatController::class, 'getMessages']);
    Route::post('/orders/{id}/chat', [\App\Http\Controllers\Api\ChatController::class, 'sendMessage']);
    
    // NEW: Fetch list of orders that have active conversations
    Route::get('/chat/conversations', [\App\Http\Controllers\Api\ChatController::class, 'getConversations']);
    // NEW: Fetch details of a specific order for chat (when starting new chat)
    Route::get('/chat/orders/{id}', [\App\Http\Controllers\Api\ChatController::class, 'getOrderDetails']);

    Route::get('/admin/delivery-rates', [DeliveryRateController::class, 'show']);
    Route::put('/admin/delivery-rates', [DeliveryRateController::class, 'update']);

    // NEW: authenticated user update via UserController::update
    Route::put('/users/{id}', [\App\Http\Controllers\Api\User\UserController::class, 'update']);

    // NEW: Admin fee removal routes
    Route::post('/admin/orders/{id}/remove-quality-fee', function (Request $request, $id) {
        $user = $request->user();
        if (!$user || !in_array(($user->role ?? ''), ['admin', 'superadmin'], true)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order) return response()->json(['message' => 'Order not found'], 404);

        if (strtolower((string)($order->status ?? '')) !== 'delivery_failed') {
            return response()->json(['message' => 'Quality fee can be removed only for delivery_failed orders'], 422);
        }

        DB::table('orders')->where('id', (int)$id)->update([
            'quality_fee' => 0,
            'quality_fee_applies' => false,
            'updated_at' => \Carbon\Carbon::now(),
        ]);

        return response()->json(['message' => 'Quality fee removed'], 200);
    });

    Route::post('/admin/orders/{id}/remove-delivery-charge', function (Request $request, $id) {
        $user = $request->user();
        if (!$user || !in_array(($user->role ?? ''), ['admin', 'superadmin'], true)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $order = DB::table('orders')->where('id', (int)$id)->first();
        if (!$order) return response()->json(['message' => 'Order not found'], 404);

        if (strtolower((string)($order->status ?? '')) !== 'delivery_failed') {
            return response()->json(['message' => 'Delivery charge can be removed only for delivery_failed orders'], 422);
        }

        DB::table('orders')->where('id', (int)$id)->update([
            'delivery_charge' => 0,
            'updated_at' => \Carbon\Carbon::now(),
        ]);

        return response()->json(['message' => 'Delivery charge removed'], 200);
    });

    // (optional) If these exist below, remove/comment them to avoid duplicates:
    // Route::post('/admin/orders/{id}/remove-quality-fee', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRemoveQualityFee']);
    // Route::post('/admin/orders/{id}/remove-delivery-charge', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRemoveDeliveryCharge']);

    // NEW: Rider onboarding - complete rider details after invited login
    Route::post('/rider/profile/complete', function (Request $request) {
        $user = $request->user();
        if (!$user || ($user->role ?? null) !== 'rider') {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        if (!Schema::hasTable('riders')) {
            return response()->json(['message' => 'Riders table not found'], 500);
        }

        $data = $request->validate([
            'vehicle_type' => 'required|string|max:255',
            'vehicle_model' => 'required|string|max:255',
            'vehicle_color' => 'required|string|max:255',
            'license_no' => 'required|string|max:255',
            'vehicle_capacity_kilo' => 'required|numeric|min:0.001',
        ]);

        $now = now();

        // Build payload only with columns that exist to prevent SQL 500
        $payload = [];
        if (Schema::hasColumn('riders', 'user_id')) $payload['user_id'] = $user->id;

        if (Schema::hasColumn('riders', 'vehicle_type')) $payload['vehicle_type'] = $data['vehicle_type'];
        if (Schema::hasColumn('riders', 'vehicle_model')) $payload['vehicle_model'] = $data['vehicle_model'];
        if (Schema::hasColumn('riders', 'vehicle_color')) $payload['vehicle_color'] = $data['vehicle_color'];

        // some schemas may use license_no instead of license_no; keep your current
        if (Schema::hasColumn('riders', 'license_no')) $payload['license_no'] = $data['license_no'];

        if (Schema::hasColumn('riders', 'vehicle_capacity_kilo')) $payload['vehicle_capacity_kilo'] = $data['vehicle_capacity_kilo'];

        // keep available_capacity in sync if column exists
        if (Schema::hasColumn('riders', 'available_capacity_kilo')) {
            $payload['available_capacity_kilo'] = $data['vehicle_capacity_kilo'];
        }

        // ensure numeric status default if column exists
        if (Schema::hasColumn('riders', 'status')) $payload['status'] = 0;

        if (Schema::hasColumn('riders', 'updated_at')) $payload['updated_at'] = $now;

        $exists = Schema::hasColumn('riders', 'user_id')
            ? DB::table('riders')->where('user_id', $user->id)->exists()
            : false;

        if ($exists) {
            // Don't update user_id field in update query
            $update = $payload;
            unset($update['user_id']);
            DB::table('riders')->where('user_id', $user->id)->update($update);
        } else {
            if (Schema::hasColumn('riders', 'created_at')) $payload['created_at'] = $now;
            DB::table('riders')->insert($payload);
        }

        return response()->json([
            'message' => 'Rider details saved',
            'warn_password_change' => true
        ], 200);
    });
});

// Password reset routes
Route::prefix('forgot-password')->group(function () {
    Route::post('/send-otp', [ForgotPasswordController::class, 'sendOtp']);
    Route::post('/verify-otp', [ForgotPasswordController::class, 'verifyOtp']);
    Route::post('/reset', [ForgotPasswordController::class, 'reset']);
});

// NEW: Public endpoint for delivery rates (consumers can view)
Route::get('/delivery-rates', function () {
    $rate = \App\Models\DeliveryRate::first();
    if (!$rate) {
        return response()->json([
            'base_rate' => 49,
            'per_km_rate' => 6
        ]);
    }
    return response()->json([
        'base_rate' => $rate->base_rate,
        'per_km_rate' => $rate->per_km_rate
    ]);
});
