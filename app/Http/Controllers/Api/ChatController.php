<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Order;

class ChatController extends Controller
{
    // Get messages for an order
    public function getMessages(Request $request, $id)
    {
        $user = $request->user();
        $order = Order::findOrFail($id);

        // Security check: only order consumer or an admin/superadmin can view chat
        if ($user->id !== $order->consumer_id && !in_array($user->role, ['admin', 'superadmin'])) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $messages = DB::table('chat_messages as cm')
            ->join('users as u', 'cm.user_id', '=', 'u.id')
            ->where('cm.order_id', $id)
            ->orderBy('cm.created_at', 'asc')
            ->select('cm.id', 'cm.user_id', 'u.name as user_name', 'u.role', 'cm.message', 'cm.created_at')
            ->get()
            ->map(function ($msg) {
                // If the sender is an admin or superadmin, display their name as "Admin"
                if (in_array($msg->role, ['admin', 'superadmin'])) {
                    $msg->user_name = 'Admin';
                }
                $msg->created_at = Carbon::parse($msg->created_at)->toIso8601String();
                return $msg;
            });

        return response()->json($messages);
    }

    // Send a message for an order
    public function sendMessage(Request $request, $id)
    {
        $request->validate(['message' => 'required|string|max:1000']);
        $user = $request->user();
        $order = Order::findOrFail($id);

        // Security check: only order consumer or an admin/superadmin can send messages
        if ($user->id !== $order->consumer_id && !in_array($user->role, ['admin', 'superadmin'])) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $messageId = DB::table('chat_messages')->insertGetId([
            'order_id' => $id,
            'user_id' => $user->id,
            'message' => $request->input('message'),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        $newMessage = [
            'id' => $messageId,
            'user_id' => $user->id,
            'user_name' => in_array($user->role, ['admin', 'superadmin']) ? 'Admin' : $user->name,
            'role' => $user->role,
            'message' => $request->input('message'),
            'created_at' => Carbon::now()->toIso8601String()
        ];

        return response()->json($newMessage, 201);
    }

    // NEW: Get orders that have chat messages
    public function getConversations(Request $request)
    {
        $user = $request->user();
        
        // Join orders with chat_messages to find active conversations
        $query = DB::table('orders')
            ->join('chat_messages', 'orders.id', '=', 'chat_messages.order_id')
            ->join('users', 'orders.consumer_id', '=', 'users.id')
            ->select('orders.*', 'users.name as consumer_name')
            ->distinct();

        if ($user->role === 'consumer') {
            $query->where('orders.consumer_id', $user->id);
        }

        $orders = $query->get();
        
        return response()->json($orders);
    }

    // NEW: Get single order details for chat list
    public function getOrderDetails(Request $request, $id)
    {
        $order = DB::table('orders')
            ->join('users', 'orders.consumer_id', '=', 'users.id')
            ->where('orders.id', $id)
            ->select('orders.*', 'users.name as consumer_name')
            ->first();
            
        if (!$order) {
            return response()->json(['message' => 'Order not found'], 404);
        }
        
        return response()->json($order);
    }
}
