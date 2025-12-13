<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\DeliveryRateController;
use App\Http\Controllers\Api\RiderReferralController;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\Auth\ForgotPasswordController;
use Illuminate\Support\Facades\Mail;


Route::post('/login', [\App\Http\Controllers\Api\Auth\AuthController::class, 'login'])->name('login');
Route::post('/register', [\App\Http\Controllers\Api\Auth\AuthController::class, 'register']);
Route::apiResource('users', App\Http\Controllers\Api\User\UserController::class);
Route::post('/registration', [\App\Http\Controllers\Api\Auth\AuthController::class, 'register']);

// Pre-validate email before sending OTP
Route::post('/check-email', [\App\Http\Controllers\Api\Auth\EmailVerificationController::class, 'checkEmail']);

// Make final registration public to allow creating the user after accepting terms
Route::post('/final-register-consumer', [\App\Http\Controllers\Api\Auth\AuthController::class, 'finalRegisterConsumer']);
Route::post('/final-register-rider', [\App\Http\Controllers\Api\Auth\AuthController::class, 'finalRegisterRider']);

// Public debug endpoint (moved out of auth group)
Route::post('/debug/distance', [\App\Http\Controllers\Api\Auth\AuthController::class, 'debugDistance']);

Route::post('/final-register', [App\Http\Controllers\Api\User\UserController::class, 'store']);
Route::post('/send-otp', [\App\Http\Controllers\Api\Auth\EmailVerificationController::class, 'sendOTP']);
Route::post('/verify-otp', [\App\Http\Controllers\Api\Auth\EmailVerificationController::class, 'verifyOTP']);
Route::apiResource('stocks', App\Http\Controllers\Api\Stock\StockController::class);
 
 Route::get('rider-referrals/check', [RiderReferralController::class, 'check']);

//requires user to login first, to not access any data without authentication
Route::middleware(['auth:sanctum'])->group(function () {
    // Define your authenticated routes here

    
    Route::get('/user', function (Request $request) {
        return $request->user();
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
  // GCash endpoints
  Route::post('/gcash/upload', [App\Http\Controllers\Api\Gcash\GcashController::class, 'uploadQr']);
  Route::post('/gcash/send', [App\Http\Controllers\Api\Gcash\GcashController::class, 'sendQr']);

  Route::post('/gcash/request', [App\Http\Controllers\Api\Gcash\GcashController::class, 'createRequest']);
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
  Route::post('/consumer/upload-proof', [\App\Http\Controllers\Api\Order\OrderController::class, 'uploadProof']);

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
    Route::post('/rider/orders/{id}/accept', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderAccept']);
    Route::post('/rider/orders/{id}/decline', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderDecline']);
    Route::post('/rider/orders/{id}/dropped-off', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderDroppedOff']);
    Route::post('/rider/orders/{id}/delivery-proof', [\App\Http\Controllers\Api\Order\OrderController::class, 'uploadDeliveryProof']);
    // NEW: Rider upload proof of payment (COD at delivery)
    Route::post('/rider/orders/{id}/payment-proof', [\App\Http\Controllers\Api\Order\OrderController::class, 'uploadRiderPaymentProof']);
    Route::post('/rider/orders/{id}/delivered', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderDelivered']);
    Route::post('/rider/orders/{id}/not-delivered', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderNotDelivered']);
    // Consumer refund request
    Route::post('/consumer/orders/{id}/refund', [\App\Http\Controllers\Api\Order\OrderController::class, 'consumerRefundRequest']);
    
    // NEW: Feedback route (added to existing OrderController)
    Route::post('/consumer/orders/{id}/feedback', [\App\Http\Controllers\Api\Order\OrderController::class, 'submitFeedback']);

    // Admin refund decision
    Route::post('/admin/orders/{id}/refund-decision', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefundDecision']);
    Route::post('/admin/orders/{id}/refund-revert', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefundRevert']);

    // NEW: Admin refunds endpoints (list + counts)
    Route::get('/admin/refunds', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefunds']);
    Route::get('/admin/refunds/count', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefundCounts']);
    Route::get('/admin/orders', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminAllOrders']);
    Route::post('/admin/orders/{id}/status', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminUpdateStatus']);
    Route::post('/gcash/orders/{id}/verify', [\App\Http\Controllers\Api\Gcash\GcashController::class, 'verifyOrderProof']);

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
});

// Password reset routes
Route::prefix('forgot-password')->group(function () {
    Route::post('/send-otp', [ForgotPasswordController::class, 'sendOtp']);
    Route::post('/verify-otp', [ForgotPasswordController::class, 'verifyOtp']);
    Route::post('/reset', [ForgotPasswordController::class, 'reset']);
});
