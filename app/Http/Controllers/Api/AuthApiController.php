<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class AuthApiController extends Controller
{
    /** Sign up (same rules as the website). An OTP is emailed to verify the account. */
    public function register(Request $request): JsonResponse
    {
        $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'phone'    => ['nullable', 'string', 'regex:/^(01[3-9]\d{8}|\+8801[3-9]\d{8})$/', 'unique:' . User::class . ',phone'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'phone.regex'  => 'Please enter a valid phone number (e.g. 01712345678).',
            'phone.unique' => 'An account with this phone number already exists.',
        ]);

        $user = User::create([
            'name'            => $request->name,
            'email'           => strtolower($request->email),
            'phone'           => $this->normalizePhone($request->phone),
            'password'        => Hash::make($request->password),
            'is_otp_verified' => false,
        ]);

        $this->sendOtp($user, 'Your Verification Code');

        return response()->json([
            'message' => 'A 6-digit OTP has been sent to ' . $user->email,
            'email'   => $user->email,
        ], 201);
    }

    /** Verify the signup OTP, then log the user in. */
    public function verifyOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'otp'   => ['required', 'string', 'size:6'],
        ]);

        $user = User::where('email', strtolower($request->email))->first();

        if (! $user || ! $user->otp || ! hash_equals((string) $user->otp, (string) $request->otp)) {
            throw ValidationException::withMessages(['otp' => ['Invalid OTP code. Please try again.']]);
        }

        if (! $user->otp_expires_at || now()->gt($user->otp_expires_at)) {
            throw ValidationException::withMessages(['otp' => ['OTP has expired. Please request a new one.']]);
        }

        $user->update([
            'is_otp_verified'   => true,
            'otp'               => null,
            'otp_expires_at'    => null,
            'email_verified_at' => now(),
        ]);

        return $this->tokenResponse($user, $request);
    }

    public function resendOtp(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $user = User::where('email', strtolower($request->email))->first();

        if ($user && ! $user->is_otp_verified) {
            $this->sendOtp($user, 'Your New Verification Code');
        }

        return response()->json(['message' => 'A new OTP has been sent to ' . $request->email]);
    }

    /** Email + password login. */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower($request->email))->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages(['email' => ['These credentials do not match our records.']]);
        }

        // Signup started but the email was never verified -> send a fresh OTP.
        if (! $user->is_otp_verified && $user->otp !== null) {
            $this->sendOtp($user, 'Your New Verification Code');

            return response()->json([
                'message'            => 'Please verify your email. A new OTP has been sent.',
                'needs_verification' => true,
                'email'              => $user->email,
            ], 403);
        }

        return $this->tokenResponse($user, $request);
    }

    /** Google login: the app sends the Google ID token, we verify it with Google. */
    public function google(Request $request): JsonResponse
    {
        $request->validate(['id_token' => ['required', 'string']]);

        $clientId = config('services.google.client_id');
        if (! $clientId) {
            return response()->json(['message' => 'Google login is not configured on the server.'], 500);
        }

        $res = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
            'id_token' => $request->id_token,
        ]);

        $info = $res->json();

        if (! $res->ok() || ($info['aud'] ?? null) !== $clientId || ($info['email_verified'] ?? 'false') !== 'true') {
            return response()->json(['message' => 'Google login failed. Please try again.'], 401);
        }

        $email = strtolower($info['email']);
        $user  = User::where('email', $email)->first();

        if (! $user) {
            $user = User::create([
                'name'              => $info['name'] ?? Str::before($email, '@'),
                'email'             => $email,
                'password'          => Hash::make(Str::random(24)),
                'is_otp_verified'   => true,
                'email_verified_at' => now(),
            ]);
        } elseif (! $user->email_verified_at) {
            $user->update(['email_verified_at' => now(), 'is_otp_verified' => true, 'otp' => null, 'otp_expires_at' => null]);
        }

        return $this->tokenResponse($user, $request);
    }

    /** Sends the same reset email as the website (the link opens the website reset page). */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $status = Password::sendResetLink($request->only('email'));

        if ($status === Password::RESET_LINK_SENT) {
            return response()->json(['message' => 'Password reset link sent to your email.']);
        }

        throw ValidationException::withMessages(['email' => [__($status)]]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userData($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    // ---------------------------------------------------------------- helpers

    protected function tokenResponse(User $user, Request $request): JsonResponse
    {
        $token = $user->createToken($request->input('device_name', 'mobile-app'))->plainTextToken;

        return response()->json(['token' => $token, 'user' => $this->userData($user)]);
    }

    protected function userData(User $user): array
    {
        return [
            'id'                    => $user->id,
            'name'                  => $user->name,
            'email'                 => $user->email,
            'phone'                 => $user->phone,
            'image'                 => $user->image,
            'reward_points_balance' => (int) $user->reward_points_balance,
        ];
    }

    protected function sendOtp(User $user, string $subject): void
    {
        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $user->update(['otp' => $otp, 'otp_expires_at' => now()->addMinutes(10)]);

        try {
            Mail::send('emails.otp', ['otp' => $otp, 'name' => $user->name], function ($m) use ($user, $subject) {
                $m->to($user->email, $user->name)->subject('Shazam Fit – ' . $subject);
            });
        } catch (\Exception $e) {
            // mail not configured (development): the OTP is still saved in the database
        }
    }

    protected function normalizePhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }
        $phone = trim($phone);

        return preg_match('/^01[3-9]\d{8}$/', $phone) ? '+88' . $phone : $phone;
    }
}
