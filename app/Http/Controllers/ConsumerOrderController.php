<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Order;

class ConsumerOrderController extends Controller
{
    // ...existing methods...

    public function requestRefund(Request $request, $id)
    {
        // ...existing code...
    }

    // NEW: Handle feedback submission
    public function submitFeedback(Request $request, $id)
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
        ]);

        // Find order belonging to this user
        $order = Order::where('id', $id)
                      ->where('user_id', auth()->id())
                      ->firstOrFail();

        if ($order->status !== 'delivered') {
            return response()->json(['message' => 'Only delivered orders can be rated.'], 403);
        }

        $order->update([
            'rating' => $request->rating,
            'feedback_comment' => $request->comment,
        ]);

        return response()->json([
            'message' => 'Feedback submitted successfully',
            'order' => $order
        ]);
    }
}