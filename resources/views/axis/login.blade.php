@extends('layouts.auth')

@section('title', 'Sign in — Axis Management')

@section('content')
    <main class="flex-1 flex items-center justify-center px-4 py-10">
        <section class="axis-modal w-full max-w-md overflow-hidden" aria-labelledby="login-title">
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
                @if (session('status'))
                    <div class="mb-4 text-xs text-emerald-300 border border-emerald-400/25 bg-emerald-500/10 rounded-xl px-3 py-2" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-4 text-xs text-rose-200 bg-rose-500/10 border border-rose-400/30 rounded-xl px-3 py-2" role="alert">
                        {{ $errors->first() }}
                    </div>
                @endif

                <h1 id="login-title" class="text-base font-bold text-white">Sign in</h1>
                <p class="text-xs text-slate-400 mt-1">Use your Axis account to continue.</p>

                <form method="POST" action="{{ route('login.store') }}" class="mt-5 space-y-4">
                    @csrf

                    <div>
                        <label for="login-email" class="block text-xs font-semibold text-slate-400 mb-1.5">Email</label>
                        <input id="login-email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" autofocus
                               aria-invalid="@error('email') true @else false @enderror"
                               class="axis-input w-full h-10 px-3 text-sm">
                        @error('email')
                            <p class="axis-field__error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <label for="login-password" class="block text-xs font-semibold text-slate-400 mb-1.5">Password</label>
                            <a href="{{ route('password.request') }}" class="mb-1.5 text-xs font-semibold text-sky-300 hover:text-sky-200">Forgot password?</a>
                        </div>
                        <div class="relative">
                            <input id="login-password" name="password" type="password" autocomplete="current-password"
                                   aria-invalid="@error('password') true @else false @enderror"
                                   class="axis-input w-full h-10 pl-3 pr-10 text-sm">
                            <button type="button" id="login-password-toggle" data-password-toggle="login-password" aria-controls="login-password"
                                    aria-label="Show password" aria-pressed="false" title="Show password"
                                    class="absolute inset-y-0 right-0 flex w-10 items-center justify-center text-slate-400 transition-colors hover:text-sky-300 focus-visible:text-sky-300 focus-visible:outline-none">
                                <i class="fa-solid fa-eye text-sm" aria-hidden="true"></i>
                            </button>
                        </div>
                        @error('password')
                            <p class="axis-field__error">{{ $message }}</p>
                        @enderror
                    </div>

                    <label class="flex items-center gap-2 text-xs text-slate-300">
                        <input type="checkbox" name="remember" value="1" class="w-3.5 h-3.5 rounded accent-sky-500">
                        Remember me
                    </label>

                    <button type="submit" class="btn-primary-glass h-10 w-full text-xs font-semibold">Sign in</button>
                </form>
            </div>
        </section>
    </main>

    <script>
        // Eye button: switch the password field between hidden dots and readable text.
        document.addEventListener('click', function (event) {
            const button = event.target.closest('[data-password-toggle]');
            const input = button ? document.getElementById(button.dataset.passwordToggle) : null;

            if (!input) {
                return;
            }

            const wasVisible = input.type === 'text';
            input.type = wasVisible ? 'password' : 'text';
            button.setAttribute('aria-pressed', wasVisible ? 'false' : 'true');
            button.setAttribute('aria-label', wasVisible ? 'Show password' : 'Hide password');
            button.title = button.getAttribute('aria-label');
            button.querySelector('i').className = wasVisible ? 'fa-solid fa-eye text-sm' : 'fa-solid fa-eye-slash text-sm';
            input.focus();
        });
    </script>
@endsection
