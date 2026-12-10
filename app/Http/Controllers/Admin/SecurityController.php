<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Controller;
use App\Services\TotpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;

class SecurityController extends Controller
{
    private const PENDING_SECRET_KEY = 'admin_2fa_pending_secret';

    public function index(Request $request, TotpService $totp)
    {
        $user = Auth::user();
        $pendingSecret = $request->session()->get(self::PENDING_SECRET_KEY);

        $provisioningUri = null;
        $formattedSecret = null;

        if ($pendingSecret && !$user->hasTwoFactorEnabled()) {
            $issuer = 'Almoneer Admin';
            $account = $user->email ?: $user->username;
            $provisioningUri = $totp->getProvisioningUri($issuer, $account, $pendingSecret);
            $formattedSecret = $totp->formatSecret($pendingSecret);
        }

        $remainingRecoveryCount = is_array($user->two_factor_recovery_codes)
            ? count($user->two_factor_recovery_codes)
            : 0;

        return view('admin.security.index', [
            'user'                   => $user,
            'isEnabled'              => $user->hasTwoFactorEnabled(),
            'pendingSecret'          => $pendingSecret,
            'provisioningUri'        => $provisioningUri,
            'formattedSecret'        => $formattedSecret,
            'remainingRecoveryCount' => $remainingRecoveryCount,
            'freshRecoveryCodes'     => $request->session()->get('fresh_recovery_codes'),
        ]);
    }

    public function startTwoFactor(Request $request, TotpService $totp)
    {
        $user = Auth::user();
        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('admin.security.index')
                ->with('success', 'المصادقة الثنائية مفعّلة مسبقاً على حسابك.');
        }

        $request->session()->put(self::PENDING_SECRET_KEY, $totp->generateSecret(32));

        return redirect()->route('admin.security.index');
    }

    public function confirmTwoFactor(Request $request, TotpService $totp)
    {
        $user = Auth::user();
        $pendingSecret = $request->session()->get(self::PENDING_SECRET_KEY);

        if (!$pendingSecret) {
            return redirect()->route('admin.security.index')
                ->withErrors(['code' => 'انتهت جلسة الإعداد. يرجى البدء مجدداً بتوليد رمز QR جديد.']);
        }

        $request->validate([
            'code' => 'required|string',
        ], [
            'code.required' => 'يرجى إدخال رمز التحقق المكوّن من 6 أرقام من تطبيق المصادقة.',
        ]);

        $matchedSlice = $totp->verifyCode($pendingSecret, (string) $request->input('code'), 1);
        if ($matchedSlice === null) {
            return redirect()->route('admin.security.index')
                ->withErrors(['code' => 'رمز التحقق غير صحيح. تأكد من تطابق وقت الهاتف وأدخل الرمز الحالي من التطبيق.']);
        }

        $plainRecoveryCodes = $totp->generateRecoveryCodes(8);

        $user->forceFill([
            'two_factor_secret'          => $pendingSecret,
            'two_factor_recovery_codes'  => $totp->hashRecoveryCodes($plainRecoveryCodes),
            'two_factor_confirmed_at'    => now(),
            'two_factor_last_used_slice' => $matchedSlice,
        ])->save();

        $request->session()->forget(self::PENDING_SECRET_KEY);

        return redirect()->route('admin.security.index')
            ->with('success', 'تم تفعيل المصادقة الثنائية (2FA) بنجاح! يرجى حفظ رموز الاسترداد أدناه في مكان آمن.')
            ->with('fresh_recovery_codes', $plainRecoveryCodes);
    }

    public function regenerateRecoveryCodes(Request $request, TotpService $totp)
    {
        $user = Auth::user();
        if (!$user->hasTwoFactorEnabled()) {
            return redirect()->route('admin.security.index');
        }

        $request->validate([
            'password' => 'required|string',
        ], [
            'password.required' => 'يرجى إدخال كلمة المرور الحالية للتأكيد.',
        ]);

        if (!Hash::check($request->input('password'), $user->password)) {
            return redirect()->route('admin.security.index')
                ->withErrors(['recovery_password' => 'كلمة المرور الحالية غير صحيحة.']);
        }

        $plainRecoveryCodes = $totp->generateRecoveryCodes(8);
        $user->forceFill([
            'two_factor_recovery_codes' => $totp->hashRecoveryCodes($plainRecoveryCodes),
        ])->save();

        return redirect()->route('admin.security.index')
            ->with('success', 'تم توليد 8 رموز استرداد جديدة وإلغاء الرموز السابقة.')
            ->with('fresh_recovery_codes', $plainRecoveryCodes);
    }

    public function disableTwoFactor(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'password' => 'required|string',
        ], [
            'password.required' => 'يرجى إدخال كلمة المرور الحالية لتأكيد تعطيل المصادقة الثنائية.',
        ]);

        if (!Hash::check($request->input('password'), $user->password)) {
            return redirect()->route('admin.security.index')
                ->withErrors(['disable_password' => 'كلمة المرور الحالية غير صحيحة.']);
        }

        $user->disableTwoFactor();
        $request->session()->forget(self::PENDING_SECRET_KEY);
        Cookie::queue(Cookie::forget(LoginController::TRUST_COOKIE_NAME));

        return redirect()->route('admin.security.index')
            ->with('success', 'تم تعطيل المصادقة الثنائية لحسابك بنجاح.');
    }
}
