@extends('layouts.admin')

@section('title', 'الأمان والمصادقة الثنائية (2FA)')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-shield-halved text-emerald-800"></i>
                <span>الأمان والمصادقة الثنائية (2FA)</span>
            </h2>
            <p class="text-xs text-slate-500 mt-1">حماية حسابك الإداري بطبقة تحقق إضافية عبر تطبيق المصادقة (Google Authenticator أو Microsoft Authenticator أو Apple Passwords).</p>
        </div>

        @if($isEnabled)
            <span class="self-start sm:self-auto inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-900 border border-emerald-300">
                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                المصادقة الثنائية مفعّلة
            </span>
        @else
            <span class="self-start sm:self-auto inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-bold bg-amber-100 text-amber-900 border border-amber-300">
                <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                غير مفعّلة حالياً
            </span>
        @endif
    </div>

    @if($errors->any())
        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs flex items-start gap-2.5">
            <i class="fa-solid fa-circle-exclamation text-red-500 text-sm mt-0.5 shrink-0"></i>
            <ul class="space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Newly Generated Recovery Codes (Shown ONCE) -->
    @if(!empty($freshRecoveryCodes) && is_array($freshRecoveryCodes))
        <div class="bg-amber-50 rounded-2xl p-6 border-2 border-amber-400 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-amber-200">
                <div class="flex items-center gap-2.5">
                    <div class="w-10 h-10 rounded-xl bg-amber-500 text-white flex items-center justify-center text-lg shrink-0">
                        <i class="fa-solid fa-key"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-sm text-amber-950">رموز الاسترداد الاحتياطية (تظهر لمرة واحدة فقط)</h3>
                        <p class="text-[11px] text-amber-800">احفظ هذه الرموز في مكان آمن الآن. يمكنك استخدام أي رمز منها لمرة واحدة في حال فقدان هاتفك.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" onclick="copyRecoveryCodes()" id="copyRecoveryBtn"
                            class="px-3 py-1.5 rounded-lg bg-white hover:bg-amber-100 border border-amber-300 text-amber-950 text-xs font-bold transition flex items-center gap-1.5">
                        <i class="fa-regular fa-copy"></i>
                        <span>نسخ الكل</span>
                    </button>
                    <button type="button" onclick="printRecoveryCodes()"
                            class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition flex items-center gap-1.5">
                        <i class="fa-solid fa-print"></i>
                        <span>طباعة</span>
                    </button>
                </div>
            </div>

            <div id="recoveryCodesGrid" class="grid grid-cols-2 sm:grid-cols-4 gap-2.5" dir="ltr">
                @foreach($freshRecoveryCodes as $code)
                    <div class="bg-white border border-amber-200 rounded-xl py-2.5 px-3 text-center font-mono font-bold text-sm text-slate-800 tracking-wider select-all shadow-2xs">
                        {{ $code }}
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if(!$isEnabled)
        <!-- NOT ENABLED: Enrollment Card -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-sm space-y-5">
            @if(!$pendingSecret)
                <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div class="space-y-1.5">
                        <h3 class="font-bold text-base text-slate-800">تفعيل المصادقة الثنائية عبر تطبيق الهاتف (مجاناً)</h3>
                        <p class="text-xs text-slate-600 leading-relaxed max-w-xl">
                            عند تفعيل هذه الميزة، سيُطلب منك إدخال رمز رقمي متغير كل 30 ثانية من تطبيق المصادقة على هاتفك بعد إدخال كلمة المرور.
                            يعمل التطبيق بدون إنترنت ومجاناً تماماً (Google Authenticator، Microsoft Authenticator، Apple Passwords، Authy).
                        </p>
                    </div>
                    <form action="{{ route('admin.security.2fa.start') }}" method="POST" class="shrink-0">
                        @csrf
                        <button type="submit" class="px-5 py-2.5 bg-emerald-800 hover:bg-emerald-900 text-white font-bold text-xs rounded-xl shadow-sm transition flex items-center gap-2 cursor-pointer">
                            <i class="fa-solid fa-qrcode text-gold-400"></i>
                            <span>بدء إعداد المصادقة الثنائية</span>
                        </button>
                    </form>
                </div>
            @else
                <!-- Step-by-Step QR Setup Wizard -->
                <div class="pb-3 border-b border-slate-100">
                    <h3 class="font-bold text-base text-slate-800">خطوات ربط تطبيق المصادقة</h3>
                    <p class="text-xs text-slate-500 mt-1">لن يتم تفعيل الحماية إلا بعد إدخال أول رمز صحيح من التطبيق لضمان عدم فقدان الوصول.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
                    <!-- Step 1: QR Code & Manual Key -->
                    <div class="space-y-4 p-5 rounded-2xl bg-slate-50 border border-slate-200/80">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-full bg-emerald-800 text-white text-xs font-bold flex items-center justify-center">1</span>
                            <span class="text-xs font-bold text-slate-800">امسح رمز الاستجابة السريعة (QR) بالتطبيق:</span>
                        </div>

                        <div class="flex justify-center py-2">
                            <div id="totpQrContainer" class="p-4 bg-white rounded-2xl border border-slate-200 shadow-xs inline-block"></div>
                        </div>

                        <div class="space-y-1.5 pt-2 border-t border-slate-200/80">
                            <p class="text-[11px] font-semibold text-slate-600">أو أدخل المفتاح السري يدوياً في التطبيق:</p>
                            <div class="flex items-center gap-2">
                                <code id="manualSecretCode" dir="ltr" class="flex-1 text-center font-mono text-xs font-bold bg-white border border-slate-300 rounded-xl px-3 py-2 text-slate-800 tracking-wider select-all">{{ $formattedSecret }}</code>
                                <button type="button" onclick="copyManualSecret()" id="copySecretBtn"
                                        class="px-3 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold transition shrink-0" title="نسخ المفتاح">
                                    <i class="fa-regular fa-copy"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Step 2: Confirm Code -->
                    <div class="space-y-4 p-5 rounded-2xl bg-emerald-50/40 border border-emerald-200/80">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-full bg-emerald-800 text-white text-xs font-bold flex items-center justify-center">2</span>
                            <span class="text-xs font-bold text-slate-800">أدخل الرمز الظاهر في التطبيق لتأكيد الربط:</span>
                        </div>

                        <form action="{{ route('admin.security.2fa.confirm') }}" method="POST" class="space-y-4">
                            @csrf
                            <div>
                                <label for="confirmCodeInput" class="block text-xs font-semibold text-slate-700 mb-1.5">رمز التحقق (6 أرقام):</label>
                                <input type="text" id="confirmCodeInput" name="code" inputmode="numeric" autocomplete="one-time-code"
                                       maxlength="7" required autofocus placeholder="000 000" dir="ltr"
                                       class="w-full text-center text-xl tracking-[0.4em] font-mono font-bold rounded-xl bg-white border border-slate-300 text-slate-900 p-3 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20 outline-none">
                            </div>

                            <button type="submit" class="w-full py-3 bg-emerald-800 hover:bg-emerald-900 text-white font-bold text-xs rounded-xl shadow-sm transition flex items-center justify-center gap-2 cursor-pointer">
                                <i class="fa-solid fa-shield-halved text-gold-400"></i>
                                <span>تأكيد وتفعيل المصادقة الثنائية</span>
                            </button>
                        </form>

                        <div class="pt-2 border-t border-emerald-200/60 flex items-center justify-between text-[11px] text-slate-500">
                            <span>يمكنك توليد رمز جديد إن أردت:</span>
                            <form action="{{ route('admin.security.2fa.start') }}" method="POST">
                                @csrf
                                <button type="submit" class="text-emerald-800 hover:underline font-bold cursor-pointer">توليد مفتاح جديد</button>
                            </form>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    @else
        <!-- ENABLED: Manage Recovery Codes & Disable -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Recovery Codes Card -->
            <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-sm space-y-4 flex flex-col justify-between">
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <h3 class="font-bold text-sm text-slate-800 flex items-center gap-2">
                            <i class="fa-solid fa-key text-amber-500"></i>
                            <span>رموز الاسترداد الاحتياطية</span>
                        </h3>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $remainingRecoveryCount > 2 ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200' }}">
                            المتبقي: {{ $remainingRecoveryCount }} / 8
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 leading-relaxed">
                        تُستخدم رموز الاسترداد للدخول في حال تعذر الوصول لتطبيق المصادقة. إعادة التوليد ستلغي جميع الرموز السابقة فوراً.
                    </p>
                </div>

                <form action="{{ route('admin.security.2fa.recovery') }}" method="POST" class="space-y-3 pt-3 border-t border-slate-100">
                    @csrf
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">كلمة المرور الحالية للتأكيد:</label>
                        <input type="password" name="password" required autocomplete="current-password" placeholder="••••••••" dir="ltr"
                               class="w-full text-xs rounded-xl border border-slate-300 bg-slate-50 focus:bg-white p-2.5 outline-none focus:border-emerald-700">
                    </div>
                    <button type="submit" class="w-full py-2.5 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-xl transition flex items-center justify-center gap-2 cursor-pointer">
                        <i class="fa-solid fa-arrows-rotate"></i>
                        <span>إعادة توليد 8 رموز جديدة</span>
                    </button>
                </form>
            </div>

            <!-- Disable 2FA Card -->
            <div class="bg-white rounded-2xl p-6 border border-red-200/80 shadow-sm space-y-4 flex flex-col justify-between">
                <div class="space-y-2">
                    <h3 class="font-bold text-sm text-red-800 flex items-center gap-2">
                        <i class="fa-solid fa-triangle-exclamation text-red-500"></i>
                        <span>تعطيل المصادقة الثنائية</span>
                    </h3>
                    <p class="text-xs text-slate-500 leading-relaxed">
                        تم تفعيل المصادقة الثنائية بتاريخ:
                        <span class="font-mono font-bold text-slate-700">{{ $user->two_factor_confirmed_at?->format('Y/m/d H:i') }}</span>.
                        تعطيلها سيزيل طبقة الحماية الإضافية ويلغي جميع الأجهزة الموثوقة.
                    </p>
                </div>

                <form action="{{ route('admin.security.2fa.disable') }}" method="POST"
                      onsubmit="return confirm('هل أنت متأكد من تعطيل المصادقة الثنائية على حسابك؟')"
                      class="space-y-3 pt-3 border-t border-slate-100">
                    @csrf
                    @method('DELETE')
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">كلمة المرور الحالية للتأكيد:</label>
                        <input type="password" name="password" required autocomplete="current-password" placeholder="••••••••" dir="ltr"
                               class="w-full text-xs rounded-xl border border-slate-300 bg-slate-50 focus:bg-white p-2.5 outline-none focus:border-red-500">
                    </div>
                    <button type="submit" class="w-full py-2.5 bg-red-600 hover:bg-red-700 text-white font-bold text-xs rounded-xl transition flex items-center justify-center gap-2 cursor-pointer">
                        <i class="fa-solid fa-power-off"></i>
                        <span>تعطيل المصادقة الثنائية</span>
                    </button>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
@if($provisioningUri)
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const container = document.getElementById('totpQrContainer');
        if (container && typeof QRCode !== 'undefined') {
            new QRCode(container, {
                text: @json($provisioningUri),
                width: 200,
                height: 200,
                colorDark: '#06262d',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        }
    });

    function copyManualSecret() {
        const raw = @json($pendingSecret);
        navigator.clipboard.writeText(raw).then(() => {
            const btn = document.getElementById('copySecretBtn');
            btn.innerHTML = '<i class="fa-solid fa-check text-emerald-700"></i>';
            setTimeout(() => btn.innerHTML = '<i class="fa-regular fa-copy"></i>', 2000);
        });
    }
</script>
@endif

@if(!empty($freshRecoveryCodes) && is_array($freshRecoveryCodes))
<script>
    const freshCodes = @json($freshRecoveryCodes);

    function copyRecoveryCodes() {
        const text = "رموز استرداد المصادقة الثنائية - شبكة المنير\n" + freshCodes.join("\n");
        navigator.clipboard.writeText(text).then(() => {
            const btn = document.getElementById('copyRecoveryBtn');
            btn.innerHTML = '<i class="fa-solid fa-check text-emerald-700"></i> <span>تم النسخ</span>';
            setTimeout(() => btn.innerHTML = '<i class="fa-regular fa-copy"></i> <span>نسخ الكل</span>', 2500);
        });
    }

    function printRecoveryCodes() {
        const win = window.open('', '_blank', 'width=500,height=600');
        win.document.write('<html dir="rtl" lang="ar"><head><title>رموز الاسترداد - شبكة المنير</title><style>body{font-family:sans-serif;padding:24px;}h2{margin-bottom:8px;}p{color:#555;font-size:13px;}ul{list-style:none;padding:0;display:grid;grid-template-columns:1fr 1fr;gap:10px;direction:ltr;}li{border:1px solid #ccc;padding:10px;text-align:center;font-family:monospace;font-size:16px;font-weight:bold;border-radius:6px;}</style></head><body>');
        win.document.write('<h2>رموز الاسترداد الاحتياطية — شبكة المنير</h2><p>احتفظ بهذه الورقة في مكان آمن. كل رمز صالح لمرة واحدة فقط.</p><ul>');
        freshCodes.forEach(c => win.document.write('<li>' + c + '</li>'));
        win.document.write('</ul></body></html>');
        win.document.close();
        win.focus();
        win.print();
    }
</script>
@endif
@endpush
