@extends('layouts.auth')

@section('title', 'Two-factor verification — Axis Management')

@section('content')
    <main class="flex-1 flex items-center justify-center px-4 py-10">
        <section class="axis-modal w-full max-w-md overflow-hidden" aria-labelledby="two-factor-title">
            <div class="border-b border-sky-400/15 px-5 py-5">
                <div class="flex items-center gap-3">
                    <span class="axis-sidebar__logo !w-10 !h-10" aria-hidden="true">
                        <img src="{{ asset('images/brand/axis-symbol-white.png') }}?v={{ filemtime(public_path('images/brand/axis-symbol-white.png')) }}" alt="" width="40" height="40" class="block w-10 h-10 object-contain">
                    </span>
                    <div class="min-w-0">
                        <div class="text-[16px] font-semibold text-white leading-tight whitespace-nowrap">Axis Management</div>
                        <div class="text-xs text-slate-400 mt-0.5">Project hub</div>
                    </div>
                </div>
            </div>

            <div class="px-5 py-5">
                @if ($errors->any())
                    <div class="mb-4 text-xs text-rose-200 bg-rose-500/10 border border-rose-400/30 rounded-xl px-3 py-2" role="alert">
                        {{ $errors->first() }}
                    </div>
                @endif

                <h1 id="two-factor-title" class="text-base font-bold text-white">Two-factor verification</h1>
                <p class="text-xs text-slate-400 mt-1">Enter the 6-digit code from your authenticator app. Lost your phone? Use one of your recovery codes instead.</p>

                <form method="POST" action="{{ route('two-factor.verify') }}" class="mt-4 space-y-3">
                    @csrf
                    <div>
                        <label for="two-factor-code" class="block text-[11px] font-semibold text-slate-400 mb-1.5">Code</label>
                        <input id="two-factor-code" name="code" type="text" inputmode="text" autocomplete="one-time-code" autofocus required maxlength="64"
                               class="axis-input w-full h-10 px-3 text-sm tracking-[0.2em]">
                    </div>
                    <button type="submit" class="btn-primary-glass h-10 w-full text-xs font-semibold">Verify and sign in</button>
                </form>

                <p class="mt-4 text-center text-xs">
                    <a href="{{ route('login') }}" class="font-semibold text-sky-300 hover:text-sky-200">Back to sign in</a>
                </p>
            </div>
        </section>
    </main>
@endsection
