<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    public const TRUST_COOKIE_NAME = 'almoneer_mfa_trust';
    private const TRUST_DAYS = 30;
    private const CHALLENGE_TTL_SECONDS = 300; // 5 minutes

    public function showLoginForm()
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user && in_array($user->role, ['admin', 'super_admin'], true)) {
                return redirect()->intended(route('admin.dashboard'));
            }
        }
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'login'    => 'required|string',
            'password' => 'required|string',
        ]);

        // 1. Brute-Force Rate Limiting (5 attempts per minute)
        $throttleKey = Str::transliterate(Str::lower($request->input('login')) . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return redirect()->back()
                ->withInput($request->only('login'))
                ->withErrors(['login' => "تم تجاوز عدد محاولات الدخول المسموح بها لحماية الحساب. يرجى الانتظار {$seconds} ثانية قبل المحاولة مجدداً."]);
        }

        $loginField = filter_var($request->login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $user = User::where($loginField, $request->login)->first();

        // 2. Verify credentials without creating an authenticated session yet
        if (!$user || !Hash::check($request->password, $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            return redirect()->back()
                ->withInput($request->only('login'))
                ->withErrors(['login' => 'بيانات الدخول غير صحيحة، يرجى التحقق وإعادة المحاولة.']);
        }

        // 3. Strict Admin Role Verification
        if (!in_array($user->role, ['admin', 'super_admin'], true)) {
            RateLimiter::hit($throttleKey, 60);

            return redirect()->back()
                ->withInput($request->only('login'))
                ->withErrors(['login' => 'هذا الحساب لا يملك صلاحيات الوصول إلى لوحة التحكم.']);
        }

        // Clear password throttle on valid credentials
        RateLimiter::clear($throttleKey);
        $remember = $request->filled('remember');

        // 4. Two-Factor Authentication Check
        if ($user->hasTwoFactorEnabled() && !$this->hasValidTrustedDeviceCookie($request, $user)) {
            $request->session()->put([
                'two_factor.user_id'    => $user->id,
                'two_factor.remember'   => $remember,
                'two_factor.expires_at' => now()->addSeconds(self::CHALLENGE_TTL_SECONDS)->timestamp,
            ]);

            return redirect()->route('login.two-factor');
        }

        // 5. Complete Login
        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    public function showTwoFactorChallenge(Request $request)
    {
        $user = $this->getPendingTwoFactorUser($request);
        if (!$user) {
            return redirect()->route('login')
                ->with('status', 'انتهت جلسة التحقق الثنائي. يرجى إدخال بيانات الدخول مجدداً.');
        }

        return view('auth.two-factor-challenge', [
            'accountHint' => $user->email,
        ]);
    }

    public function verifyTwoFactorChallenge(Request $request, TotpService $totp)
    {
        $user = $this->getPendingTwoFactorUser($request);
        if (!$user) {
            return redirect()->route('login')
                ->with('status', 'انتهت جلسة التحقق الثنائي. يرجى إدخال بيانات الدخول مجدداً.');
        }

        // Dedicated rate limiter for 2FA codes (5 attempts per minute)
        $throttleKey = '2fa|' . $user->id . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return redirect()->back()
                ->withErrors(['code' => "تم تجاوز عدد محاولات رمز التحقق. يرجى الانتظار {$seconds} ثانية."]);
        }

        $mode = $request->input('mode', 'totp');
        $usedRecoveryCode = false;
        $remainingRecovery = null;

        if ($mode === 'recovery') {
            $request->validate([
                'recovery_code' => 'required|string',
            ], [
                'recovery_code.required' => 'يرجى إدخال رمز الاسترداد.',
            ]);

            $hashedCodes = is_array($user->two_factor_recovery_codes) ? $user->two_factor_recovery_codes : [];
            $remaining = $totp->consumeRecoveryCode($hashedCodes, $request->input('recovery_code'));

            if ($remaining === null) {
                RateLimiter::hit($throttleKey, 60);
                return redirect()->back()
                    ->withInput(['mode' => 'recovery'])
                    ->withErrors(['recovery_code' => 'رمز الاسترداد غير صحيح أو تم استخدامه مسبقاً.']);
            }

            $user->forceFill(['two_factor_recovery_codes' => $remaining])->save();
            $usedRecoveryCode = true;
            $remainingRecovery = count($remaining);
        } else {
            $request->validate([
                'code' => 'required|string',
            ], [
                'code.required' => 'يرجى إدخال رمز التحقق المكوّن من 6 أرقام.',
            ]);

            $matchedSlice = $totp->verifyCode(
                (string) $user->two_factor_secret,
                (string) $request->input('code'),
                1,
                $user->two_factor_last_used_slice
            );

            if ($matchedSlice === null) {
                RateLimiter::hit($throttleKey, 60);
                return redirect()->back()
                    ->withInput(['mode' => 'totp'])
                    ->withErrors(['code' => 'رمز التحقق غير صحيح أو منتهي الصلاحية. يرجى المحاولة بالرمز الحالي في التطبيق.']);
            }

            $user->forceFill(['two_factor_last_used_slice' => $matchedSlice])->save();
        }

        // Complete login cleanly
        $remember = (bool) $request->session()->get('two_factor.remember', false);
        $this->clearPendingTwoFactorSession($request);
        RateLimiter::clear($throttleKey);

        Auth::login($user, $remember);
        $request->session()->regenerate();

        // Optional 30-day trusted device cookie
        if ($request->filled('trust_device')) {
            $this->queueTrustedDeviceCookie($request, $user);
        }

        $redirect = redirect()->intended(route('admin.dashboard'));

        if ($usedRecoveryCode) {
            $redirect->with(
                'warning',
                "تم تسجيل الدخول باستخدام رمز استرداد. الرموز المتبقية لديك: {$remainingRecovery}. يُنصح بإعادة توليد الرموز من صفحة الأمان."
            );
        }

        return $redirect;
    }

    public function cancelTwoFactorChallenge(Request $request)
    {
        $this->clearPendingTwoFactorSession($request);
        return redirect()->route('login');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login')->with('status', 'تم تسجيل الخروج بنجاح.');
    }

    /**
     * Resolve pending 2FA user from session if still valid and unexpired.
     */
    private function getPendingTwoFactorUser(Request $request): ?User
    {
        $userId = $request->session()->get('two_factor.user_id');
        $expiresAt = (int) $request->session()->get('two_factor.expires_at', 0);

        if (!$userId || $expiresAt < now()->timestamp) {
            $this->clearPendingTwoFactorSession($request);
            return null;
        }

        $user = User::find($userId);
        if (!$user || !$user->hasTwoFactorEnabled() || !in_array($user->role, ['admin', 'super_admin'], true)) {
            $this->clearPendingTwoFactorSession($request);
            return null;
        }

        return $user;
    }

    private function clearPendingTwoFactorSession(Request $request): void
    {
        $request->session()->forget([
            'two_factor.user_id',
            'two_factor.remember',
            'two_factor.expires_at',
        ]);
    }

    /**
     * Validate the HMAC-signed 30-day trusted device cookie.
     * Changing or resetting the user's 2FA secret automatically invalidates all trusted devices.
     */
    private function hasValidTrustedDeviceCookie(Request $request, User $user): bool
    {
        $raw = $request->cookie(self::TRUST_COOKIE_NAME);
        if (!is_string($raw) || !str_contains($raw, '.')) {
            return false;
        }

        [$encodedPayload, $signature] = explode('.', $raw, 2);
        $expectedSig = hash_hmac('sha256', $encodedPayload, (string) config('app.key'));

        if (!hash_equals($expectedSig, $signature)) {
            return false;
        }

        $payload = json_decode(base64_decode($encodedPayload, true) ?: '', true);
        if (!is_array($payload)) {
            return false;
        }

        $secretFingerprint = substr(hash('sha256', (string) $user->two_factor_secret), 0, 16);

        return (int) ($payload['uid'] ?? 0) === (int) $user->id
            && hash_equals($secretFingerprint, (string) ($payload['sfp'] ?? ''))
            && (int) ($payload['exp'] ?? 0) > now()->timestamp;
    }

    private function queueTrustedDeviceCookie(Request $request, User $user): void
    {
        $payload = base64_encode(json_encode([
            'uid' => $user->id,
            'sfp' => substr(hash('sha256', (string) $user->two_factor_secret), 0, 16),
            'exp' => now()->addDays(self::TRUST_DAYS)->timestamp,
        ]));

        $signature = hash_hmac('sha256', $payload, (string) config('app.key'));
        $token = $payload . '.' . $signature;

        Cookie::queue(cookie(
            self::TRUST_COOKIE_NAME,
            $token,
            self::TRUST_DAYS * 24 * 60,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax'
        ));
    }
}
