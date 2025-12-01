<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\EmailVerification; // Assuming you reuse this table for OTPs
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class ForgotPasswordController extends Controller
{
    // Step 1: Send OTP
    public function sendOtp(Request $request)
    {
        // VALIDATION DIFFERENCE: Here we check 'exists:users', Registration checks 'unique:users'
        $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);

        $otp = rand(100000, 999999);

        // Store OTP (You can reuse the email_verifications table)
        EmailVerification::updateOrCreate(
            ['email' => $request->email],
            ['otp' => $otp, 'created_at' => now()]
        );

        // Send Email Logic (Replace with your Mailable)
        Mail::raw("Your Password Reset OTP is: $otp", function ($message) use ($request) {
            $message->to($request->email)
                ->subject('Password Reset OTP');
        });

        return response()->json(['status' => 'success', 'message' => 'OTP sent successfully.']);
    }

    // Step 2: Verify OTP
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
            'otp' => 'required|numeric',
        ]);

        $record = EmailVerification::where('email', $request->email)
                    ->where('otp', $request->otp)
                    ->first();

        if (!$record) {
            return response()->json(['status' => 'error', 'message' => 'Invalid OTP.'], 400);
        }

        // Optionally check for expiration here

        return response()->json(['status' => 'success', 'message' => 'OTP verified.']);
    }

    // Step 3: Reset Password
    public function reset(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
            'otp' => 'required|numeric',
            'password' => 'required|min:6|confirmed',
        ]);

        // Verify OTP again to ensure security before resetting
        $record = EmailVerification::where('email', $request->email)
                    ->where('otp', $request->otp)
                    ->first();

        if (!$record) {
            return response()->json(['status' => 'error', 'message' => 'Invalid OTP.'], 400);
        }

        // Update User Password
        $user = User::where('email', $request->email)->first();
        $user->password = Hash::make($request->password);
        $user->save();

        // Clear the OTP
        $record->delete();

        return response()->json(['status' => 'success', 'message' => 'Password reset successfully.']);
    }
}