@php
    $tfUser = auth()->user();
    $tfEnabled = $tfUser?->hasTwoFactorEnabled() ?? false;
    $tfSetup = ! $tfEnabled && $tfUser?->two_factor_secret !== null;
    $tfRecovery = session('two_factor_recovery_codes');
@endphp
<div id="profile-two-factor" class="ent-card axis-profile-card px-6 py-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h3 class="text-sm font-bold text-white">Two-factor authentication</h3>
            <p class="axis-field__hint !mt-1">Optional. Adds a 6-digit code from an authenticator app (Google Authenticator, Microsoft Authenticator, Authy) when you sign in.</p>
        </div>
        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $tfEnabled ? 'bg-emerald-500/15 text-emerald-300 border-emerald-400/30' : 'bg-white/5 text-slate-400 border-white/10' }}">{{ $tfEnabled ? 'On' : 'Off' }}</span>
    </div>

    @if ($tfRecovery)
        <div class="mt-4 rounded-xl border border-amber-400/30 bg-amber-500/10 p-4" role="alert">
            <p class="text-xs font-semibold text-amber-200">Save these recovery codes now. Each works once if you lose your phone, and they will not be shown again.</p>
            <ul class="mt-2 grid grid-cols-2 gap-1 font-mono text-sm text-white sm:grid-cols-4">
                @foreach ($tfRecovery as $recoveryCode)
                    <li>{{ $recoveryCode }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($tfEnabled)
        <form method="POST" action="{{ route('admin.profile.two-factor.destroy') }}" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            @method('DELETE')
            <div class="min-w-0 w-full sm:w-64">
                <label for="tf-disable-password" class="axis-field__label">Password</label>
                <input id="tf-disable-password" name="password" type="password" autocomplete="current-password" required class="axis-input h-10 px-3 text-sm">
                @if ($errors->twoFactor->has('password'))
                    <p class="axis-field__error">{{ $errors->twoFactor->first('password') }}</p>
                @endif
            </div>
            <button type="submit" class="btn-glass h-10 px-4 text-xs font-semibold text-rose-300">Turn off</button>
        </form>
    @elseif ($tfSetup)
        <div class="mt-4 space-y-3">
            <p class="text-xs text-slate-300">1. In your authenticator app choose <strong>Add account</strong> → <strong>Enter a setup key</strong>, then type this key (account: {{ $tfUser->email }}, type: time-based).</p>
            <p class="select-all break-all rounded-lg border border-sky-400/20 bg-sky-500/10 px-3 py-2 font-mono text-sm tracking-widest text-white">{{ trim(chunk_split($tfUser->two_factor_secret, 4, ' ')) }}</p>
            <p class="text-xs text-slate-300">2. Enter the 6-digit code the app shows to finish.</p>
            <form method="POST" action="{{ route('admin.profile.two-factor.confirm') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <div class="min-w-0 w-full sm:w-48">
                    <label for="tf-code" class="axis-field__label">Code</label>
                    <input id="tf-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required class="axis-input h-10 px-3 text-sm tracking-[0.3em]">
                    @if ($errors->twoFactor->has('code'))
                        <p class="axis-field__error">{{ $errors->twoFactor->first('code') }}</p>
                    @endif
                </div>
                <button type="submit" class="btn-primary-glass h-10 px-4 text-xs font-semibold">Confirm and turn on</button>
            </form>
        </div>
    @else
        <form method="POST" action="{{ route('admin.profile.two-factor.store') }}" class="mt-4">
            @csrf
            <button type="submit" class="btn-primary-glass h-10 px-4 text-xs font-semibold">Set up two-factor authentication</button>
        </form>
    @endif
</div>
