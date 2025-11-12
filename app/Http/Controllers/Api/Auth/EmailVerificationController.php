<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\EmailVerification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Models\User;

class EmailVerificationController extends Controller
{
    public function sendOTP(Request $request)
    {
        // Strengthen validation and normalize email
        $request->validate(['email' => 'required|email:rfc,dns']);
        $email = strtolower(trim($request->email));

        // Prevent OTP for already-registered emails
        if (User::where('email', $email)->exists()) {
            return response()->json(['success' => false, 'message' => 'This email is already registered. Please log in or use a different email.'], 409);
        }

        // Optional MX check as safety (in case client skips pre-check)
        $domain = substr(strrchr($email, "@"), 1) ?: '';
        $hasMx = $domain && (checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A'));
        if (!$hasMx) {
            return response()->json(['success' => false, 'message' => 'Email domain does not accept mail. Please use a different email.'], 422);
        }

        $otp = rand(100000, 999999); // 6-digit OTP

        // Save or update OTP
        EmailVerification::updateOrCreate(
            ['email' => $email],
            [
                'otp' => $otp,
                'is_verified' => false,
            ]
        );

        try {
            Mail::raw("Your Mushketplace OTP is: {$otp}", function ($message) use ($email) {
                $message->to($email)
                        ->subject('Mushketplace Email Verification');
            });

            return response()->json(['success' => true, 'message' => 'OTP sent successfully!']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to send OTP', 'error' => $e->getMessage()], 500);
        }
    }

    // New: pre-validate email existence/deliverability before sending OTP
    public function checkEmail(Request $request)
    {
        $request->validate(['email' => 'required|email:rfc,dns']);
        $email = strtolower(trim($request->email));

        $available = !User::where('email', $email)->exists();

        $domain = substr(strrchr($email, "@"), 1) ?: '';
        $deliverable = $domain && (checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A'));

        if (!$available) {
            return response()->json([
                'success' => false,
                'available' => false,
                'deliverable' => $deliverable,
                'message' => 'This email is already registered. Please log in or use a different email.'
            ], 200);
        }

        if (!$deliverable) {
            return response()->json([
                'success' => false,
                'available' => true,
                'deliverable' => false,
                'message' => 'Email domain does not accept mail. Please use a different email.'
            ], 200);
        }

        return response()->json([
            'success' => true,
            'available' => true,
            'deliverable' => true,
            'message' => 'Email looks good. We can send an OTP now.'
        ], 200);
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

