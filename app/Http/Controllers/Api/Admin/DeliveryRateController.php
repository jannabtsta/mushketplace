<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Order\OrderController;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class DeliveryRateController extends Controller
{
    private function ensureAdmin(Request $request)
    {
        $user = $request->user();
        if (!$user || !in_array($user->role, ['admin', 'superadmin'])) {
            abort(403, 'Forbidden');
        }
    }

    public function show(Request $request)
    {
        $this->ensureAdmin($request);
        $row = DB::table('delivery_rates')->orderByDesc('id')->first();

        return response()->json([
            'base_rate' => isset($row->base_rate) ? (float) $row->base_rate : 49.00,
            'per_km_rate' => isset($row->per_km_rate) ? (float) $row->per_km_rate : 6.00,
            'updated_at' => $row->updated_at ?? null,
        ]);
    }

    public function update(Request $request)
    {
        $this->ensureAdmin($request);

        $validator = Validator::make($request->all(), [
            'base_rate' => 'required|numeric|min:0',
            'per_km_rate' => 'required|numeric|min:0',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $payload = [
            'base_rate' => round($request->base_rate, 2),
            'per_km_rate' => round($request->per_km_rate, 2),
            'updated_at' => now(),
        ];

        DB::transaction(function () use ($payload) {
            DB::table('delivery_rates')->updateOrInsert(['id' => 1], array_merge($payload, ['created_at' => now()]));
            $this->recalcUserDeliveryFees($payload['base_rate'], $payload['per_km_rate']);
            $this->syncOrderChargesWithUsers();
        });
        OrderController::clearDeliveryRateCache();

        return response()->json(['message' => 'Delivery rates updated', 'data' => $payload], 200);
    }

    private function recalcUserDeliveryFees(float $baseRate, float $perKmRate): void
    {
        $base = max($baseRate, 0);
        $perKm = max($perKmRate, 0);
        $thresholdKm = 50;
        $maxFee = 280;

        DB::table('users')
            ->select('id', 'delivery_distance_km')
            ->orderBy('id')
            ->chunkById(500, function ($users) use ($base, $perKm, $thresholdKm, $maxFee) {
                foreach ($users as $user) {
                    $distance = (float) ($user->delivery_distance_km ?? 0);
                    $fee = $distance >= $thresholdKm
                        ? $maxFee
                        : min($maxFee, $base + ($perKm * $distance));

                    DB::table('users')
                        ->where('id', $user->id)
                        ->update([
                            'delivery_fee' => round(max($fee, 0), 2),
                            'updated_at' => now(),
                        ]);
                }
            });
    }

    private function syncOrderChargesWithUsers(): void
    {
        $driver = DB::getDriverName();

        try {
            if ($driver === 'mysql') {
                DB::statement("
                    UPDATE orders o
                    LEFT JOIN users u ON u.id = o.consumer_id
                    SET o.delivery_charge = COALESCE(u.delivery_fee, o.delivery_charge, 0),
                        o.updated_at = NOW()
                ");
                return;
            }

            if ($driver === 'pgsql') {
                DB::statement("
                    UPDATE orders AS o
                    SET delivery_charge = COALESCE(u.delivery_fee, o.delivery_charge, 0),
                        updated_at = NOW()
                    FROM users AS u
                    WHERE u.id = o.consumer_id
                ");
                return;
            }
        } catch (\Throwable $e) {
            // fall back to chunked updates below
        }

        DB::table('orders')
            ->select('orders.id', 'users.delivery_fee')
            ->leftJoin('users', 'users.id', '=', 'orders.consumer_id')
            ->orderBy('orders.id')
            ->chunkById(1000, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('orders')
                        ->where('id', $row->id)
                        ->update([
                            'delivery_charge' => $row->delivery_fee ?? 0,
                            'updated_at' => now(),
                        ]);
                }
            });
    }
}
