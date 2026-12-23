<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\OtpMail;
use App\Models\EmailOtp;
use App\Models\User;
use App\Services\LoginThrottle;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    /** Minutes a verified code stays usable for choosing the new password. */
    private const VERIFIED_FOR_MINUTES = 10;

    public function __construct(private LoginThrottle $throttle)
    {
    }

    // Step 1: Show email input form
    public function showForgotForm()
    {
        return view('auth.forgot-password');
    }

    // Step 2: Handle email submission, send OTP
    public function sendOtp(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        $user = User::where('email', $request->email)->first();
        if (!$user) {
            return back()->withErrors(['email' => 'No account found with that email.'])->withInput();
        }

        // A new request starts over: nothing verified earlier may carry across.
        Session::forget(['password_reset_user', 'password_reset_verified']);

        if ($wait = $this->throttle->lockedFor($this->resetKey($user->id))) {
            return back()->withErrors(['email' => $this->lockedMessage($wait)])->withInput();
        }

        $limitKey = 'reset-send:' . $user->id;
        if (RateLimiter::tooManyAttempts($limitKey, 3)) {
            return back()->withErrors(['email' => 'Too many codes requested. Please try again in '
                . LoginThrottle::humanize(RateLimiter::availableIn($limitKey)) . '.'])->withInput();
        }
        RateLimiter::hit($limitKey, 900);

        $otp = random_int(100000, 999999);
        EmailOtp::updateOrCreate(
            ['user_id' => $user->id],
            [
                'otp' => $otp,
                'expires_at' => Carbon::now()->addMinutes(5),
            ]
        );
        try {
            Mail::to($user->email)->send(new OtpMail($otp));
        } catch (\Exception $e) {
            Log::error('Failed to send OTP for password reset', ['user_id' => $user->id, 'email' => $user->email, 'msg' => $e->getMessage()]);
            return back()->withErrors(['email' => 'Failed to send OTP. Please try again.']);
        }
        Session::put('password_reset_user', $user->id);
        return redirect()->route('password.otp')->with('info', 'OTP sent to your email.');
    }

    // Step 3: Show OTP input form
    public function showOtpForm()
    {
        $userId = Session::get('password_reset_user');
        if (!$userId) return redirect()->route('password.request');
        $user = User::find($userId);
        return view('auth.forgot-password-otp', compact('user'));
    }

    // Step 4: Verify OTP
    public function verifyOtp(Request $request)
    {
        $request->validate(['otp' => 'required|digits:6']);
        $userId = Session::get('password_reset_user');
        if (!$userId) return redirect()->route('password.request');

        $key = $this->resetKey($userId);
        if ($wait = $this->throttle->attempt($key)) {
            return back()->withErrors(['otp' => $this->lockedMessage($wait)]);
        }

        $otpRow = EmailOtp::where('user_id', $userId)->first();
        if (!$otpRow || !hash_equals((string) $otpRow->otp, (string) $request->otp) || Carbon::now()->gt($otpRow->expires_at)) {
            if ($wait = $this->throttle->lockedFor($key)) {
                EmailOtp::where('user_id', $userId)->delete();
                return back()->withErrors(['otp' => $this->lockedMessage($wait)]);
            }
            return back()->withErrors(['otp' => 'Invalid or expired OTP.']);
        }

        // The code works once, and the approval is tied to this account.
        EmailOtp::where('user_id', $userId)->delete();
        $this->throttle->clear($key);
        $request->session()->regenerate();
        Session::put('password_reset_verified', ['user' => (int) $userId, 'at' => now()->getTimestamp()]);

        return redirect()->route('password.reset');
    }

    // Step 5: Show reset password form
    public function showResetForm()
    {
        $userId = $this->verifiedUserId();
        if (!$userId) return redirect()->route('password.request');
        $user = User::find($userId);
        return view('auth.forgot-password-reset', compact('user'));
    }

    // Step 6: Handle password reset
    public function resetPassword(Request $request)
    {
        $request->validate([
            'password' => 'required|string|min:8|confirmed',
        ]);
        $userId = $this->verifiedUserId();
        $user = $userId ? User::find($userId) : null;
        if (!$user) return redirect()->route('password.request');

        $user->password = Hash::make($request->password);
        $user->setRememberToken(Str::random(60));
        $user->save();

        // Sign out every device that was using the old password.
        try {
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
        } catch (\Exception $e) {
            Log::error('Could not end sessions after password reset', ['user_id' => $user->id, 'msg' => $e->getMessage()]);
        }

        EmailOtp::where('user_id', $user->id)->delete();
        $this->throttle->clear('user:' . $user->id);
        Session::forget(['password_reset_user', 'password_reset_verified']);
        return redirect()->route('login')->with('success', 'Password reset successful. You can now log in.');
    }

    /** The account that passed the code check in this session, if still fresh. */
    private function verifiedUserId(): ?int
    {
        $verified = Session::get('password_reset_verified');

        if (!is_array($verified)
            || ($verified['user'] ?? null) !== (int) Session::get('password_reset_user')
            || now()->getTimestamp() - ($verified['at'] ?? 0) > self::VERIFIED_FOR_MINUTES * 60) {
            return null;
        }

        return $verified['user'];
    }

    private function resetKey(int|string $userId): string
    {
        return 'reset:' . $userId;
    }

    private function lockedMessage(int $seconds): string
    {
        return 'Too many wrong codes. Password reset is paused for ' . LoginThrottle::humanize($seconds) . '.';
    }
}
