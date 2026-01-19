<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class VerificationController extends Controller
{
    /**
     * Vérifier l'email avec le code
     */
    public function verifyEmail(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth('api')->user();

        $verification = UserVerification::where('user_id', $user->id)
            ->where('code', $request->code)
            ->where('type', 'email')
            ->where('is_used', false)
            ->first();

        if (!$verification) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid verification code'
            ], 400);
        }

        if ($verification->isExpired()) {
            return response()->json([
                'success' => false,
                'message' => 'Verification code has expired'
            ], 400);
        }

        // Marquer comme vérifié
        $verification->update(['is_used' => true]);
        
        $user->update([
            'is_verified' => true,
            'email_verified_at' => now()
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Email verified successfully',
            'data' => $user
        ]);
    }

    /**
     * Renvoyer le code de vérification
     */
    public function resendCode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|in:email,phone',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth('api')->user();

        // Invalider les anciens codes
        UserVerification::where('user_id', $user->id)
            ->where('type', $request->type)
            ->where('is_used', false)
            ->update(['is_used' => true]);

        // Générer nouveau code
        $verificationCode = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        UserVerification::create([
            'user_id' => $user->id,
            'code' => $verificationCode,
            'type' => $request->type,
            'expires_at' => now()->addMinutes(30),
        ]);

        // TODO: Envoyer le code
        // if ($request->type === 'email') {
        //     Mail::to($user->email)->send(new VerifyEmail($verificationCode));
        // } else {
        //     SMS::to($user->phone)->send($verificationCode);
        // }

        return response()->json([
            'success' => true,
            'message' => 'Verification code sent successfully'
        ]);
    }

    /**
     * Vérifier le numéro de téléphone
     */
    public function verifyPhone(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth('api')->user();

        $verification = UserVerification::where('user_id', $user->id)
            ->where('code', $request->code)
            ->where('type', 'phone')
            ->where('is_used', false)
            ->first();

        if (!$verification) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid verification code'
            ], 400);
        }

        if ($verification->isExpired()) {
            return response()->json([
                'success' => false,
                'message' => 'Verification code has expired'
            ], 400);
        }

        $verification->update(['is_used' => true]);

        return response()->json([
            'success' => true,
            'message' => 'Phone number verified successfully',
            'data' => $user
        ]);
    }
}