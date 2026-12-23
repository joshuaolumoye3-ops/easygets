<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Services\LoginThrottle;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        // Regenerate session and CSRF token for fresh login form
        session()->regenerate();
        return view('auth.login');
    }

    protected function sendVerificationOtp(User $user)
    {
        $otp = random_int(100000, 999999);

        \App\Models\EmailOtp::updateOrCreate(
            ['user_id' => $user->id],
            [
                'otp' => $otp,
                'expires_at' => Carbon::now()->addMinutes(5),
            ]
        );

        try {
            Mail::to($user->email)->send(new \App\Mail\OtpMail($otp));
        } catch (\Exception $exception) {
            \Log::error('Failed to send verification OTP email', [
                'user_id' => $user->id,
                'email' => $user->email,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    public function login(Request $request, LoginThrottle $throttle)
    {
        $credentials = $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
        ]);

        // Determine if the login field is email or username
        $fieldType = filter_var($credentials['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        // One network trying many accounts
        $ipKey = 'login-ip:' . $request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 30)) {
            return $this->loginError('Too many sign-in attempts. Please wait a minute and try again.');
        }
        RateLimiter::hit($ipKey, 60);

        // Check if user exists before attempting login
        $user = User::where($fieldType, $credentials['login'])->first();

        // Unknown names are throttled the same way, so a lock does not reveal which accounts exist.
        $key = $user ? 'user:' . $user->id : 'name:' . sha1(mb_strtolower($credentials['login']));

        if ($user && $user->isBlocked()) {
            \Log::warning('Login attempt by blocked user', [
                'username' => $user->username,
                'email' => $user->email,
                'ip' => $request->ip(),
                'blocked_at' => $user->blocked_at,
                'reason' => $user->blocked_reason
            ]);
            return back()->withErrors([
                'login' => 'Your account has been blocked. Please contact support for assistance.',
            ])->onlyInput('login');
        }

        if ($wait = $throttle->attempt($key)) {
            return $this->lockedResponse($wait);
        }

        if (!$user || !Auth::attempt([$fieldType => $credentials['login'], 'password' => $credentials['password']])) {
            $request->session()->regenerateToken();

            // This may have been the attempt that locked the account.
            return ($wait = $throttle->lockedFor($key))
                ? $this->lockedResponse($wait)
                : $this->loginError('Invalid email/username or password.');
        }

        $throttle->clear($key);
        $request->session()->regenerate();
        $user = Auth::user();

        if ($user->email_verified_at === null) {
            Auth::logout();
            $this->sendVerificationOtp($user);

            return redirect()->route('verify.email.form', ['user' => $user->id])
                ->with('warning', 'Please verify your email first to continue. We\'ve sent a verification code to your email.');
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('dashboard'))
                        ->with('success', 'Welcome back!');
    }

    private function loginError(string $message)
    {
        return back()->withErrors(['login' => $message])->onlyInput('login');
    }

    private function lockedResponse(int $seconds)
    {
        return $this->loginError('Too many wrong attempts. Sign-in is paused for ' . LoginThrottle::humanize($seconds)
            . '. You can reset your password to get back in sooner.');
    }

    public function showVerifyEmailForm($userId)
    {
        $user = User::findOrFail($userId);

        // If already verified, redirect to login
        if ($user->email_verified_at !== null) {
            return redirect()->route('login')->with('info', 'Your email is already verified. Please sign in.');
        }

        $existsOtp = \App\Models\EmailOtp::where('user_id', $user->id)
            ->where('expires_at', '>', now())
            ->latest('created_at')
            ->first();

        if (!$existsOtp) {
            $this->sendVerificationOtp($user);
        }

        return view('auth.verify-email', ['user' => $user]);
    }

    public function verifyEmailFromLogin(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'otp' => 'required|numeric|digits:6',
        ]);

        $user = User::findOrFail($request->user_id);

        // If already verified, redirect to login
        if ($user->email_verified_at !== null) {
            return redirect()->route('login')->with('info', 'Your email is already verified. Please sign in.');
        }

        // Get the most recent OTP record
        $otpRecord = \App\Models\EmailOtp::where('user_id', $user->id)
                                ->where('otp', $request->otp)
                                ->orderBy('created_at', 'desc')
                                ->first();

        // If no OTP or expired
        if (!$otpRecord || $otpRecord->expires_at < now()) {
            return back()->withErrors(['otp' => 'Invalid or expired OTP. Please request a new one.'])->onlyInput('user_id');
        }

        // Mark email as verified
        $user->email_verified_at = \Carbon\Carbon::now();
        $user->save();

        // Remove all OTPs for this user
        \App\Models\EmailOtp::where('user_id', $user->id)->delete();

        return redirect()->route('login')->with('success', 'Email verified successfully! You can now sign in.');
    }

    public function resendVerificationOtp(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
        ]);

        $user = User::findOrFail($request->user_id);

        // If already verified, no need to resend
        if ($user->email_verified_at !== null) {
            return back()->with('info', 'Your email is already verified.');
        }

        $this->sendVerificationOtp($user);

        return back()->with('success', 'A new verification code has been sent to your email. Check your inbox.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
