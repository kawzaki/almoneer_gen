<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التحقق الثنائي (2FA) | شبكة المنير</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@700&family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        emerald: {
                            700: '#135d6e',
                            800: '#0f4c5c',
                            850: '#0c404f',
                            900: '#0a3d47',
                            950: '#06262d',
                        },
                        gold: {
                            300: '#e5ca85',
                            400: '#d4aa48',
                            500: '#c5942d',
                            600: '#a87920',
                        }
                    },
                    fontFamily: {
                        sans: ['"IBM Plex Sans Arabic"', 'sans-serif'],
                        scholarly: ['"Amiri"', 'serif'],
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'IBM Plex Sans Arabic', sans-serif; }
        .font-scholarly { font-family: 'Amiri', serif; }
    </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-slate-950 via-[#06262d] to-slate-900 flex items-center justify-center p-4 relative">

    <div class="absolute inset-0 bg-[radial-gradient(circle_at_50%_20%,rgba(197,148,45,0.08),transparent_50%)] pointer-events-none"></div>

    <div class="max-w-md w-full bg-white text-slate-900 rounded-3xl p-8 sm:p-10 shadow-2xl border border-slate-200/80 space-y-6 relative z-10">

        <!-- Header -->
        <div class="text-center space-y-2">
            <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-amber-400 via-gold-500 to-gold-600 text-emerald-950 flex items-center justify-center text-2xl font-bold mx-auto shadow-md shadow-gold-500/20">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h2 class="text-2xl font-bold font-scholarly text-emerald-950">المصادقة الثنائية (2FA)</h2>
            <p class="text-xs text-slate-500 font-medium">أدخل رمز التحقق من تطبيق المصادقة لإتمام تسجيل الدخول</p>
        </div>

        @if($errors->any())
        <div class="p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-red-500 text-sm shrink-0"></i>
            <span>{{ $errors->first() }}</span>
        </div>
        @endif

        @php $initialMode = old('mode', 'totp'); @endphp

        <form action="{{ route('login.two-factor.verify') }}" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" id="challengeModeInput" name="mode" value="{{ $initialMode }}">

            <!-- TOTP 6-Digit Code Panel -->
            <div id="totpPanel" class="{{ $initialMode === 'recovery' ? 'hidden' : '' }} space-y-2">
                <label for="totpCodeInput" class="block text-xs font-bold text-slate-700">رمز التحقق (6 أرقام):</label>
                <div class="relative">
                    <input type="text" id="totpCodeInput" name="code" inputmode="numeric" autocomplete="one-time-code"
                           maxlength="7" placeholder="000 000" {{ $initialMode === 'recovery' ? '' : 'autofocus' }}
                           class="w-full text-center text-xl tracking-[0.4em] font-mono font-bold rounded-xl bg-slate-50 border border-slate-300 text-slate-900 placeholder-slate-300 p-3.5 focus:bg-white focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20 transition outline-none"
                           dir="ltr">
                </div>
                <p class="text-[11px] text-slate-500">افتح تطبيق المصادقة (Google Authenticator أو Microsoft Authenticator أو Apple Passwords) وأدخل الرمز الحالي.</p>
            </div>

            <!-- Recovery Code Panel -->
            <div id="recoveryPanel" class="{{ $initialMode === 'recovery' ? '' : 'hidden' }} space-y-2">
                <label for="recoveryCodeInput" class="block text-xs font-bold text-slate-700">رمز الاسترداد الاحتياطي:</label>
                <div class="relative">
                    <input type="text" id="recoveryCodeInput" name="recovery_code" autocomplete="off"
                           maxlength="12" placeholder="XXXX-XXXX"
                           class="w-full text-center text-base tracking-[0.2em] font-mono font-bold uppercase rounded-xl bg-slate-50 border border-slate-300 text-slate-900 placeholder-slate-300 p-3.5 focus:bg-white focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20 transition outline-none"
                           dir="ltr">
                </div>
                <p class="text-[11px] text-slate-500">استخدم أحد رموز الاسترداد التي حفظتها عند تفعيل المصادقة الثنائية (يُستخدم كل رمز لمرة واحدة فقط).</p>
            </div>

            <!-- Trust Device Option -->
            <div class="flex items-center justify-between text-xs text-slate-600 pt-1">
                <label class="flex items-center gap-2 cursor-pointer select-none">
                    <input type="checkbox" name="trust_device" value="1" class="w-4 h-4 rounded text-emerald-800 focus:ring-emerald-700 border-slate-300 cursor-pointer">
                    <span class="font-medium">تذكر هذا الجهاز لمدة 30 يوماً</span>
                </label>
            </div>

            <button type="submit" class="w-full py-3.5 bg-gradient-to-r from-emerald-800 to-emerald-950 hover:from-emerald-700 hover:to-emerald-900 text-white font-bold text-xs sm:text-sm rounded-xl shadow-lg shadow-emerald-950/20 hover:shadow-xl transition-all flex items-center justify-center gap-2 cursor-pointer">
                <i class="fa-solid fa-check-double text-gold-400 text-sm"></i>
                <span>تحقق وتسجيل الدخول</span>
            </button>
        </form>

        <!-- Toggle Mode & Cancel -->
        <div class="pt-4 border-t border-slate-100 flex items-center justify-between text-xs">
            <button type="button" id="toggleModeBtn" onclick="toggleChallengeMode()" class="text-emerald-800 hover:text-emerald-950 font-bold transition cursor-pointer">
                {{ $initialMode === 'recovery' ? 'استخدام رمز التطبيق (6 أرقام)' : 'استخدام رمز استرداد احتياطي' }}
            </button>

            <form action="{{ route('login.two-factor.cancel') }}" method="POST">
                @csrf
                <button type="submit" class="text-slate-500 hover:text-red-600 font-medium transition cursor-pointer">
                    إلغاء والعودة
                </button>
            </form>
        </div>
    </div>

    <script>
        function toggleChallengeMode() {
            const modeInput = document.getElementById('challengeModeInput');
            const totpPanel = document.getElementById('totpPanel');
            const recoveryPanel = document.getElementById('recoveryPanel');
            const toggleBtn = document.getElementById('toggleModeBtn');

            if (modeInput.value === 'totp') {
                modeInput.value = 'recovery';
                totpPanel.classList.add('hidden');
                recoveryPanel.classList.remove('hidden');
                toggleBtn.textContent = 'استخدام رمز التطبيق (6 أرقام)';
                document.getElementById('recoveryCodeInput').focus();
            } else {
                modeInput.value = 'totp';
                recoveryPanel.classList.add('hidden');
                totpPanel.classList.remove('hidden');
                toggleBtn.textContent = 'استخدام رمز استرداد احتياطي';
                document.getElementById('totpCodeInput').focus();
            }
        }
    </script>

</body>
</html>
