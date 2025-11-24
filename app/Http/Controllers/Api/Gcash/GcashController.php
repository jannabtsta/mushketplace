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
        $path = $file->store('gcash_qr', 'public');

        $setting = Setting::first();
        if (!$setting) {
            $setting = new Setting();
            $setting->name = 'Default Setting (auto)';
            $setting->save();
        }
        $setting->gcash_qr = $path;
        $setting->save();

        return response()->json(['success' => true, 'path' => $path, 'url' => asset('storage/' . $path)], 200);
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
        // Ensure any expired payment windows are processed so admin list is current
        try {
            $orderCtrl = app(\App\Http\Controllers\Api\Order\OrderController::class);
            if (method_exists($orderCtrl, 'processExpiredPayments')) {
                $orderCtrl->processExpiredPayments();
            }
        } catch (\Throwable $e) {
            logger()->error('Failed to run processExpiredPayments from GcashController: ' . $e->getMessage());
        }
        $user = $request->user();
        if (!$this->assertSuperAdmin($user)) return response()->json(['message' => 'Forbidden'], 403);

        // NEW: cleanup orphaned gcash_requests whose order was removed
        try {
            $orphanIds = DB::table('gcash_requests as gr')
                ->leftJoin('orders as o', 'o.id', '=', 'gr.order_id')
                ->whereNotNull('gr.order_id')
                ->whereNull('o.id')
                ->pluck('gr.id');

            if ($orphanIds->count() > 0) {
                DB::table('gcash_requests')->whereIn('id', $orphanIds)->delete();
            }
        } catch (\Throwable $e) {
            logger()->warning('Failed to cleanup orphaned GCash requests: ' . $e->getMessage());
        }

        // Existing: load gcash_requests (pending)
        $rowsReq = DB::table('gcash_requests as gr')
            ->leftJoin('orders as o', 'o.id', '=', 'gr.order_id')
            ->leftJoin('users as u', 'u.id', '=', 'gr.user_id')
            ->leftJoin('consumers as c', 'c.user_id', '=', 'u.id')
            ->where('gr.status', 'pending')
            // NEW: exclude any rows whose order_id points to a non-existent order
            ->where(function ($q) {
                $q->whereNull('gr.order_id')->orWhereNotNull('o.id');
            })
            ->orderBy('gr.created_at')
            ->select(
                'gr.*',
                'o.total_amount',
                'o.delivery_charge',
                'o.items',
                DB::raw('o.created_at as order_created_at'),
                'u.name as consumer_name',
                'u.address as consumer_address',
                'u.delivery_fee as user_delivery_fee',
                'c.delivery_address as consumer_delivery_address'
            )
            ->get()
            ->map(function ($r) {
                if (isset($r->items) && is_string($r->items)) {
                    $decoded = json_decode($r->items, true);
                    $r->items = $decoded ?: [];
                }
                $charge = (isset($r->delivery_charge) && (float)$r->delivery_charge > 0)
                    ? (float)$r->delivery_charge
                    : (float)($r->user_delivery_fee ?? 0);
                $r->delivery_charge = $charge;
                $r->delivery_address = $r->consumer_delivery_address ?? $r->consumer_address;
                $r->type = 'request'; // mark type for frontend

                // normalize created_at/order_created_at to Asia/Manila ISO
                if (isset($r->order_created_at) && $r->order_created_at) {
                    try { $r->order_created_at = Carbon::parse($r->order_created_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
                }
                if (isset($r->created_at) && $r->created_at) {
                    try { $r->created_at = Carbon::parse($r->created_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
                }

                return $r;
            });

        // NEW: load orders that have consumer uploaded proof and awaiting admin verification
        $rowsOrders = DB::table('orders as o')
            ->leftJoin('users as u', 'u.id', '=', 'o.consumer_id')
            ->where('o.status', 'awaiting_verification')
            ->where('o.payment_method', 'gcash')
            ->orderBy('o.created_at', 'asc')
            ->select(
                'o.id as order_id',
                'o.total_amount',
                'o.delivery_charge',
                'o.items',
                'o.created_at',
                'o.proof_of_payment_path',
                'o.proof_reference', // NEW: include stored reference
                'u.email',
                'u.name as consumer_name',
                'u.address as consumer_address',
                'u.delivery_fee as user_delivery_fee'
            )
            ->get()
            ->map(function ($o) {
                // normalize to same shape as gcash_requests rows for frontend
                if (isset($o->items) && is_string($o->items)) {
                    $decoded = json_decode($o->items, true);
                    $o->items = $decoded ?: [];
                }
                $o->delivery_address = $o->consumer_address ?? null;
                $o->delivery_charge = (isset($o->delivery_charge) && (float)$o->delivery_charge > 0)
                    ? (float)$o->delivery_charge
                    : (float)($o->user_delivery_fee ?? 0);
                // surface the proof path as an attachment/url for admin preview
                $o->attachment = $o->proof_of_payment_path ? (str_starts_with($o->proof_of_payment_path, 'http') ? $o->proof_of_payment_path : asset($o->proof_of_payment_path)) : null;
                $o->proof_reference = $o->proof_reference ?? null; // NEW: include reference for frontend
                $o->type = 'order'; // mark type
                // keep id unique for frontend binding (prefix with "order-")
                $o->id = 'order-' . $o->order_id;

                // normalize timestamps and attachment/proof url already handled earlier
                if (isset($o->created_at) && $o->created_at) {
                    try { $o->created_at = Carbon::parse($o->created_at)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
                }
                // normalize payment_expiry if present (some flows include it)
                if (isset($o->payment_expiry) && $o->payment_expiry) {
                    try { $o->payment_expiry = Carbon::parse($o->payment_expiry)->setTimezone('Asia/Manila')->toIso8601String(); } catch (\Throwable $e) {}
                }

                return $o;
            });

        // Merge requests and orders into a single array
        $combined = $rowsReq->concat($rowsOrders)->values();

        return response()->json($combined, 200);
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
     * Superadmin: upload QR for a pending request, attach it, send email to requester and mark sent.
     * POST /api/gcash/requests/{id}/upload
     */
    public function uploadRequestQr(Request $request, $id)
    {
        $user = $request->user();
        if (!$this->assertSuperAdmin($user)) return response()->json(['message' => 'Forbidden'], 403);

        $request->validate(['qr' => 'required|image|max:4096']);
        $gr = \App\Models\GcashRequest::findOrFail($id);
        $file = $request->file('qr');
        $path = $file->store('gcash_request_qr', 'public');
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
        } catch (\Exception $e) {
            logger()->error('Failed to send GCash QR for request ' . $gr->id . ': ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to send email', 'error' => $e->getMessage()], 500);
        }

        // NEW: if this gcash_request is associated with an order, start the payment expiry countdown
        $paymentExpiry = null;
        if (!empty($gr->order_id)) {
            try {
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
