<?php

namespace App\Http\Controllers\Api\Gcash;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class GcashController extends Controller
{
    protected function assertSuperAdmin($user)
    {
        if (!$user) return false;
        $admin = \App\Models\Admin::where('username', $user->email)->first();
        return $admin && $admin->role_level === 'superadmin';
    }

    /**
     * Admin uploads GCash QR image and we store the path in settings.
     * POST /api/gcash/upload (multipart/form-data) { qr: file }
     */
    public function uploadQr(Request $request)
    {
        $user = $request->user();
        if (!$this->assertSuperAdmin($user)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $request->validate([
            'qr' => 'required|image|max:2048'
        ]);

        $file = $request->file('qr');
        $path = $file->store('public/gcash_qr', 'public');

        $setting = Setting::first();
        if (!$setting) {
            $setting = new Setting();
            $setting->name = 'Default Setting (auto)';
            $setting->save();
        }
        $setting->gcash_qr = $path;
        $setting->save();

        return response()->json(['success' => true, 'path' => $path, 'url' => asset('storage/public/' . $path)], 200);
    }

    /**
     * Send the configured GCash QR to the authenticated user's email.
     * POST /api/gcash/send { order_id: optional }
     */
    public function sendQr(Request $request)
    {
        // Legacy immediate-send method: keep for backward compatibility.
        $user = $request->user();
        if (!$user || !$user->email) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $setting = Setting::first();
        if (!$setting || !$setting->gcash_qr) {
            return response()->json(['message' => 'GCash QR not configured. Please contact admin.'], 404);
        }

        $email = $user->email;
        $path = storage_path('app/public/' . $setting->gcash_qr);

        if (!file_exists($path)) {
            return response()->json(['message' => 'GCash QR file missing on server.'], 500);
        }

        try {
            Mail::send('emails.gcash_qr', ['user' => $user], function ($message) use ($email, $path) {
                $message->to($email)
                    ->subject('GCash QR Code - Please scan to pay');

                $message->attach($path, [
                    'as' => 'gcash-qr.png',
                    'mime' => mime_content_type($path)
                ]);
            });
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to send email', 'error' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'message' => 'GCash QR was sent to your email. Please check your inbox.'], 200);
    }

    /**
     * Consumer creates a pending GCash request. Always returns success message telling the user to wait.
     * POST /api/gcash/request
     */
    public function createRequest(Request $request)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthenticated'], 401);

        try {
            $req = \App\Models\GcashRequest::create([
                'user_id' => $user->id,
                'email' => $user->email,
                'order_id' => $request->input('order_id') ?? null,
                'status' => 'pending'
            ]);
        } catch (\Exception $e) {
            // Per UX request, do not show fail to user — log and return the same wait message
            logger()->error('Failed to create GCash request: ' . $e->getMessage());
        }

        return response()->json(['success' => true, 'message' => 'Request received. Please wait for the QR code to be emailed to you.' ], 200);
    }

    /**
     * Superadmin: list pending GCash requests
     */
    public function listRequests(Request $request)
    {
        $user = $request->user();
        if (!$user || !in_array($user->role, ['admin', 'superadmin'])) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        // 1. Get pending QR requests from gcash_requests table
        $qr_requests = DB::table('gcash_requests as gr')
            ->join('users as u', 'gr.user_id', '=', 'u.id')
            ->leftJoin('orders as o', 'gr.order_id', '=', 'o.id')
            ->where('gr.status', 'pending')
            ->select(
                'gr.id',
                'gr.order_id',
                'u.email',
                'u.name as consumer_name',
                'o.total_amount',
                'o.delivery_charge',
                'o.delivery_address',
                'o.items',
                'gr.created_at',
                DB::raw("'request' as type")
            )
            ->get();

        // 2. Get orders awaiting verification (proof already uploaded by consumer)
        $verification_requests = DB::table('orders as o')
            ->join('users as u', 'o.consumer_id', '=', 'u.id')
            ->where('o.status', 'awaiting_verification')
            ->where('o.payment_method', 'gcash')
            ->select(
                'o.id as request_id', // alias for consistency
                'o.id as order_id',
                'o.id', // Ensure ID is present for keying
                'u.email',
                'u.name as consumer_name',
                'o.total_amount',
                'o.delivery_charge',
                'o.delivery_address',
                'o.items',
                'o.proof_of_payment_path as attachment',
                'o.proof_reference',
                'o.created_at as order_created_at',
                'o.updated_at',
                DB::raw("'order' as type")
            )
            ->get();

        // 3. NEW: Get GCash orders awaiting payment (admin needs to provide QR)
        // CHANGED: Exclude orders that already have a gcash_request to avoid duplicates
        $payment_requests = DB::table('orders as o')
            ->join('users as u', 'o.consumer_id', '=', 'u.id')
            ->where('o.status', 'awaiting_payment')
            ->where('o.payment_method', 'gcash')
            ->whereNull('o.qr_code_url') // Only show if QR is not yet uploaded
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                      ->from('gcash_requests')
                      ->whereRaw('gcash_requests.order_id = o.id');
            })
            ->select(
                'o.id', // CHANGED: Added ID so frontend has a key
                'o.id as request_id',
                'o.id as order_id',
                'u.email',
                'u.name as consumer_name',
                'o.total_amount',
                'o.delivery_charge',
                'o.delivery_address',
                'o.items',
                'o.created_at as order_created_at',
                DB::raw("'payment_order' as type") // CHANGED: Distinct type to avoid key collision with 'request'
            )
            ->get();

        // Merge all requests and sort by creation date
        $all_requests = $qr_requests
            ->merge($verification_requests)
            ->merge($payment_requests) // NEW: merge payment requests
            ->map(function ($r) {
                // Normalize items
                if (isset($r->items) && is_string($r->items)) {
                    $r->items = json_decode($r->items, true) ?: [];
                }
                // Normalize attachment URL
                if (isset($r->attachment) && $r->attachment && !str_starts_with($r->attachment, 'http')) {
                    $r->attachment = asset($r->attachment);
                }
                // Normalize created_at for sorting
                $r->sort_date = $r->created_at ?? $r->order_created_at ?? $r->updated_at;
                // Use a unique key for Vue
                $r->unique_key = ($r->type ?? 'req') . '-' . ($r->id ?? $r->order_id);
                return $r;
            })
            ->sortByDesc('sort_date')
            ->values();

        return response()->json($all_requests);
    }

    /**
     * Superadmin: verify an order's uploaded proof (mark order as paid so it can be assigned).
     * POST /api/gcash/orders/{id}/verify
     */
    public function verifyOrderProof(Request $request, $id)
    {
        $user = $request->user();
        if (!$this->assertSuperAdmin($user)) return response()->json(['message' => 'Forbidden'], 403);

        $order = \App\Models\Order::find($id);
        if (!$order) return response()->json(['message' => 'Order not found'], 404);

        if ($order->status !== 'awaiting_verification' || $order->payment_method !== 'gcash') {
            return response()->json(['message' => 'Order is not awaiting verification or not GCash'], 422);
        }

        // mark paid so admin assignment flow can continue
        $order->status = 'paid';
        $order->updated_at = now();
        $order->save();

        return response()->json(['success' => true, 'message' => 'Proof verified; order marked as paid', 'order_id' => $order->id], 200);
    }

    /**
     * Superadmin: reject an order's uploaded proof (request consumer to re-upload).
     * POST /api/gcash/orders/{id}/reject
     */
    public function rejectOrderProof(Request $request, $id)
    {
        $user = $request->user();
        if (!$this->assertSuperAdmin($user)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $order = \App\Models\Order::find($id);
        if (!$order) {
            return response()->json(['message' => 'Order not found'], 404);
        }
        if ($order->payment_method !== 'gcash') {
            return response()->json(['message' => 'Only GCash orders can be rejected'], 422);
        }
        if ($order->status !== 'awaiting_verification') {
            return response()->json(['message' => 'Order is not awaiting verification'], 422);
        }

        // Clear existing proof and mark as rejected (sentinel in proof_reference)
        $order->proof_of_payment_path = null;
        $order->proof_reference = 'REJECTED'; // sentinel for frontend message
        $order->status = 'awaiting_payment';
        $order->updated_at = Carbon::now();
        $order->save();

        // Restart the 15-minute expiry window
        try {
            $orderController = app(\App\Http\Controllers\Api\Order\OrderController::class);
            $orderController->startPaymentExpiry($request, $order->id);
        } catch (\Throwable $e) {
            // Silent fail; expiry will be handled later if needed
        }

        // Notify consumer via email (minimal)
        try {
            $consumer = \App\Models\User::find($order->consumer_id);
            if ($consumer && $consumer->email) {
                Mail::raw(
                    "Your GCash payment proof was rejected. Please upload another proof and include the correct reference number within 15 minutes.",
                    function ($m) use ($consumer) {
                        $m->to($consumer->email)->subject('GCash Payment Proof Rejected');
                    }
                );
            }
        } catch (\Throwable $e) {
            // Silent fail
        }

        return response()->json(['success' => true, 'message' => 'Payment proof rejected; consumer may re-upload within 15 minutes'], 200);
    }

    /**
     * Superadmin: upload QR for a pending request, attach it, send email to requester and mark sent.
     * POST /api/gcash/requests/{id}/upload
     */
    public function uploadRequestQr(Request $request, $id)
    {
        $user = $request->user();
        if (!$this->assertSuperAdmin($user)) return response()->json(['message' => 'Forbidden'], 403);

        $request->validate(['qr' => 'required|image|max:4096']);

        // CHANGED: Handle both existing GcashRequest IDs and Order IDs passed as ID
        $gr = \App\Models\GcashRequest::find($id);

        // If no GcashRequest found, treat the ID as an order_id and create a request
        if (!$gr) {
            $order = \App\Models\Order::find($id);
            if ($order && $order->payment_method === 'gcash' && $order->status === 'awaiting_payment') {
                $consumer = \App\Models\User::find($order->consumer_id);
                if ($consumer) {
                    $gr = \App\Models\GcashRequest::create([
                        'user_id' => $consumer->id,
                        'email' => $consumer->email,
                        'order_id' => $order->id,
                        'status' => 'pending', // Will be updated to 'sent' below
                    ]);
                }
            }
        }

        // If after all checks, we still don't have a request, fail.
        if (!$gr) {
            return response()->json(['message' => 'No pending GCash request or valid order found for this ID.'], 404);
        }

        $file = $request->file('qr');
        $path = $file->store('public/gcash_request_qr', 'public');
        $gr->attachment = $path;
        $gr->status = 'sent';
        $gr->save();

        $email = $gr->email;
        $fullpath = storage_path('app/public/' . $path);
        try {
            Mail::send('emails.gcash_qr', ['user' => (object)['name' => $gr->email, 'email' => $gr->email]], function ($message) use ($email, $fullpath) {
                $message->to($email)
                    ->subject('GCash QR Code - Please scan to pay');

                $message->attach($fullpath, [
                    'as' => 'gcash-qr.png',
                    'mime' => mime_content_type($fullpath)
                ]);
            });

            // NEW: Send a simple instruction email (scan QR and upload reference)
            try {
                $subject2 = 'GCash QR Received - Next Steps';
                $body2 = "Hello,\n\n"
                    . "We have sent your GCash QR code. Please scan it using the GCash app to complete your payment.\n\n"
                    . "Order ID: " . ($gr->order_id ?? 'N/A') . "\n"
                    . "After payment, upload your proof of payment and the reference number in My Orders within 15 minutes.\n\n"
                    . "Thank you.";
                Mail::raw($body2, function ($m) use ($email, $subject2) {
                    $m->to($email)->subject($subject2);
                });
            } catch (\Throwable $e) {
                // Silent fail — do not interrupt flow
                // logger()->warning('Instruction email failed: ' . $e->getMessage());
            }
        } catch (\Exception $e) {
            logger()->error('Failed to send GCash QR for request ' . $gr->id . ': ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to send email', 'error' => $e->getMessage()], 500);
        }

        // NEW: if this gcash_request is associated with an order, start the payment expiry countdown
        // AND save the QR code URL to the order itself.
        $paymentExpiry = null;
        if (!empty($gr->order_id)) {
            try {
                // Store the public URL of the QR code on the order record
                $qrUrl = asset('storage/' . $path);
                DB::table('orders')->where('id', $gr->order_id)->update(['qr_code_url' => $qrUrl]);

                // Resolve OrderController via the container (ensures any DI is honored)
                $orderController = app(\App\Http\Controllers\Api\Order\OrderController::class);
                $startResp = $orderController->startPaymentExpiry($request, $gr->order_id);

                // If controller returned a JsonResponse with payment_expiry, extract it
                if ($startResp instanceof \Illuminate\Http\JsonResponse) {
                    $startData = $startResp->getData(true);
                    $paymentExpiry = $startData['payment_expiry'] ?? null;
                }
            } catch (\Throwable $e) {
                // Do not fail the email upload if expiry start fails; log for debugging
                logger()->error('Failed to start payment expiry for order ' . $gr->order_id . ': ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'QR uploaded and emailed to user.',
            'payment_expiry' => $paymentExpiry
        ], 200);
    }
}
