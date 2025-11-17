<?php

namespace App\Http\Controllers\Api\Gcash;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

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
        $user = $request->user();
        if (!$this->assertSuperAdmin($user)) return response()->json(['message' => 'Forbidden'], 403);

        $rows = DB::table('gcash_requests as gr')
            ->leftJoin('orders as o', 'o.id', '=', 'gr.order_id')
            ->leftJoin('users as u', 'u.id', '=', 'gr.user_id')
            ->leftJoin('consumers as c', 'c.user_id', '=', 'u.id')
            ->where('gr.status', 'pending')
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
                // decode items if JSON string
                if (isset($r->items) && is_string($r->items)) {
                    $decoded = json_decode($r->items, true);
                    $r->items = $decoded ?: [];
                }

                // effective delivery charge: order.delivery_charge fallback to user's delivery_fee
                $charge = (isset($r->delivery_charge) && (float)$r->delivery_charge > 0)
                    ? (float)$r->delivery_charge
                    : (float)($r->user_delivery_fee ?? 0);
                $r->delivery_charge = $charge;

                // delivery address: prefer consumer.delivery_address, fallback to user.address
                $r->delivery_address = $r->consumer_delivery_address ?? $r->consumer_address;

                return $r;
            });

        return response()->json($rows, 200);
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

        return response()->json(['success' => true, 'message' => 'QR uploaded and emailed to user.'], 200);
    }
}
