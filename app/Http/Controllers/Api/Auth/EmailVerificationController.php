<?php

namespace App\Http\Controllers\Api\Auth;


use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\EmailVerification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Carbon\Carbon;

class EmailVerificationController extends Controller
{
    public function sendOTP(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $otp = rand(100000, 999999); // 6-digit OTP

        // Save or update OTP
        EmailVerification::updateOrCreate(
            ['email' => $request->email],
            [
                'otp' => $otp,
                'is_verified' => false,
                
            ]
        );

        try {
            Mail::raw("Your Mushketplace OTP is: {$otp}", function ($message) use ($request) {
                $message->to($request->email)
                        ->subject('Mushketplace Email Verification');
            });

            return response()->json(['success' => true, 'message' => 'OTP sent successfully!']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to send OTP', 'error' => $e->getMessage()]);
        }
    }

    public function verifyOTP(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required'
        ]);

        $record = EmailVerification::where('email', $request->email)
                                   ->where('otp', $request->otp)
                                   ->first();

        if (!$record) {
            return response()->json(['message' => 'Invalid OTP'], 400);
        }

        $record->update(['is_verified' => true]);

        return response()->json(['message' => 'Email verified successfully']);
    }
}

