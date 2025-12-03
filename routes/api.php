<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\DeliveryRateController;
use App\Http\Controllers\Api\RiderReferralController;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\Auth\ForgotPasswordController;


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
    
    // FIXED: Unified item-masters endpoint (removed user/itemmaster)
    Route::apiResource('item-masters', App\Http\Controllers\Api\ItemMaster\ItemMasterController::class);
    
    // Public endpoints for dropdowns
    Route::get('/farmers', [App\Http\Controllers\Api\Farmer\FarmerController::class, 'index']);
  Route::get('/farmer-details', [App\Http\Controllers\Api\Farmer\FarmerDetailController::class, 'index']);
  Route::post('/farmer-details', [App\Http\Controllers\Api\Farmer\FarmerDetailController::class, 'store']);
    
    Route::apiResource('request-order', App\Http\Controllers\Api\RequestOrder\RequestOrderController::class);

    //FINAL REGISTRATION ROUTES
    // Removed from here; now public above
    // Route::post('/final-register-consumer', [\App\Http\Controllers\Api\Auth\AuthController::class, 'finalRegisterConsumer']);
    // Route::post('/final-register-rider', [\App\Http\Controllers\Api\Auth\AuthController::class, 'finalRegisterRider']);

  // Decline terms: delete the incomplete user account
  Route::post('/auth/decline-terms', [\App\Http\Controllers\Api\Auth\AuthController::class, 'declineTerms']);

  // Admin-created rider referral codes
  Route::post('/rider-referrals', [\App\Http\Controllers\Api\RiderReferralController::class, 'store']);
  Route::get('/rider-referrals', [\App\Http\Controllers\Api\RiderReferralController::class, 'index']);

  // Public: check if rider referral code is available (exists and not used)
 // Route::get('rider-referrals/check', [RiderReferralController::class, 'check']);

  // User profile password change
  Route::post('/user/change-password', [App\Http\Controllers\Api\Profile\ProfileController::class, 'changePassword']);

    // Add more routes that require authentication
  // Superadmin admin management
  Route::get('/admins', [App\Http\Controllers\Api\Admin\AdminManagementController::class, 'index']);
  Route::post('/admins/invite', [App\Http\Controllers\Api\Admin\AdminManagementController::class, 'invite']);
  // GCash endpoints
  Route::post('/gcash/upload', [App\Http\Controllers\Api\Gcash\GcashController::class, 'uploadQr']);
  Route::post('/gcash/send', [App\Http\Controllers\Api\Gcash\GcashController::class, 'sendQr']);
  // New endpoints for pending-request workflow
  // FIXED: Added missing backslash in namespace (App\Http\Controllers)
  Route::post('/gcash/request', [App\Http\Controllers\Api\Gcash\GcashController::class, 'createRequest']);
  Route::get('/gcash/requests', [App\Http\Controllers\Api\Gcash\GcashController::class, 'listRequests']);
  Route::post('/gcash/requests/{id}/upload', [App\Http\Controllers\Api\Gcash\GcashController::class, 'uploadRequestQr']);

  // Consumer orders (MyOrders / PreOrder)
  Route::get('/consumer/orders', [\App\Http\Controllers\Api\Order\OrderController::class, 'index']);
  Route::post('/consumer/orders', [\App\Http\Controllers\Api\Order\OrderController::class, 'store']);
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

  // Admin: aggregated people data (consumers, riders, farmers, users)
  Route::get('/admin/people', [\App\Http\Controllers\Api\Admin\AdminPeopleController::class, 'index']);

  // Debug: distance/fee test without creating a user
  // Route::post('/debug/distance', [\App\Http\Controllers\Api\Auth\AuthController::class, 'debugDistance']);

  // NEW: Admin - orders assignment endpoints
  Route::get('/admin/orders-to-assign', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminOrdersToAssign']);
  Route::get('/admin/riders', [\App\Http\Controllers\Api\Order\OrderController::class, 'listRiders']);
  Route::post('/admin/orders/{id}/assign', [\App\Http\Controllers\Api\Order\OrderController::class, 'assignRider']);

    // Rider endpoints
    Route::get('/rider/orders', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderOrders']);
    Route::post('/rider/orders/{id}/accept', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderAccept']);
    Route::post('/rider/orders/{id}/decline', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderDecline']);
    Route::post('/rider/orders/{id}/dropped-off', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderDroppedOff']);
    Route::post('/rider/orders/{id}/delivery-proof', [\App\Http\Controllers\Api\Order\OrderController::class, 'uploadDeliveryProof']);
    Route::post('/rider/orders/{id}/delivered', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderDelivered']);
    Route::post('/rider/orders/{id}/not-delivered', [\App\Http\Controllers\Api\Order\OrderController::class, 'riderNotDelivered']);
    // Consumer refund request
    Route::post('/consumer/orders/{id}/refund', [\App\Http\Controllers\Api\Order\OrderController::class, 'consumerRefundRequest']);
    
    // NEW: Feedback route (added to existing OrderController)
    Route::post('/consumer/orders/{id}/feedback', [\App\Http\Controllers\Api\Order\OrderController::class, 'submitFeedback']);

    // Admin refund decision
    Route::post('/admin/orders/{id}/refund-decision', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefundDecision']);
    // NEW: Admin refund revert
    Route::post('/admin/orders/{id}/refund-revert', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefundRevert']);

    // NEW: Admin refunds endpoints (list + counts)
    Route::get('/admin/refunds', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefunds']);
    Route::get('/admin/refunds/count', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminRefundCounts']);
    // NEW: all orders listing for admin
    Route::get('/admin/orders', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminAllOrders']);
    // NEW: admin update order status (packed -> out_for_delivery -> delivered)
    Route::post('/admin/orders/{id}/status', [\App\Http\Controllers\Api\Order\OrderController::class, 'adminUpdateStatus']);
    // Superadmin: verify uploaded proof for an order (mark as paid)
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
});

// Password reset routes
Route::prefix('forgot-password')->group(function () {
    Route::post('/send-otp', [ForgotPasswordController::class, 'sendOtp']);
    Route::post('/verify-otp', [ForgotPasswordController::class, 'verifyOtp']);
    Route::post('/reset', [ForgotPasswordController::class, 'reset']);
});
