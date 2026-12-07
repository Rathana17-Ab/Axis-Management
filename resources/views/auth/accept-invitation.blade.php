@extends('layouts.auth')

@section('title', 'Set up your account — Axis Management')

@section('content')
    <main class="flex-1 flex items-center justify-center px-4 py-4 sm:py-6">
        <section class="axis-modal w-full max-w-xl overflow-hidden" aria-labelledby="invitation-title">
            <div class="border-b border-sky-400/15 px-5 py-3">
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

            <div class="px-5 py-4">
                @if ($errors->any())
                    <div class="mb-4 text-xs text-rose-200 bg-rose-500/10 border border-rose-400/30 rounded-xl px-3 py-2" role="alert">
                        {{ $errors->first() }}
                    </div>
                @endif

                <h1 id="invitation-title" class="text-base font-bold text-white">Welcome, {{ $user->name }}</h1>
                <p class="text-xs text-slate-400 mt-1">Choose a password to activate your account. You will sign in with {{ $user->email }}.</p>

                <form method="POST" action="{{ URL::signedRoute('invitation.store', ['user' => $user->id]) }}" class="mt-4 space-y-3">
                    @csrf

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label for="invitation-password" class="block text-[11px] font-semibold text-slate-400 mb-1.5">Password</label>
                            <div class="relative">
                                <input id="invitation-password" name="password" type="password" autocomplete="new-password" autofocus required
                                       data-password-rules data-password-rules-layout="stacked"
                                       aria-invalid="@error('password') true @else false @enderror"
                                       class="axis-input w-full h-10 pl-3 pr-9 text-sm">
                                <button type="button" data-password-toggle="invitation-password" aria-controls="invitation-password"
                                        aria-label="Show password" aria-pressed="false" title="Show password"
                                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 transition-colors hover:text-sky-300 focus-visible:text-sky-300 focus-visible:outline-none">
                                    <i class="fa-solid fa-eye text-xs" aria-hidden="true"></i>
                                </button>
                            </div>
                            @error('password')
                                <p class="axis-field__error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="invitation-password-confirmation" class="block text-[11px] font-semibold text-slate-400 mb-1.5">Confirm password</label>
                            <div class="relative">
                                <input id="invitation-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required
                                       class="axis-input w-full h-10 pl-3 pr-9 text-sm">
                                <button type="button" data-password-toggle="invitation-password-confirmation" aria-controls="invitation-password-confirmation"
                                        aria-label="Show confirmation password" aria-pressed="false" title="Show confirmation password"
                                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 transition-colors hover:text-sky-300 focus-visible:text-sky-300 focus-visible:outline-none">
                                    <i class="fa-solid fa-eye text-xs" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn-primary-glass h-10 w-full text-xs font-semibold">Activate account</button>
                </form>

                <p class="mt-3 text-[11px] text-slate-500">This link expires {{ \App\Notifications\UserInvitationNotification::EXPIRES_IN_HOURS }} hours after it was sent and works once.</p>
            </div>
        </section>
    </main>

    <script>
        document.addEventListener('click', function (event) {
            const button = event.target.closest('[data-password-toggle]');

            if (!button) {
                return;
            }

            const input = document.getElementById(button.dataset.passwordToggle);

            if (!input) {
                return;
            }

            const wasVisible = input.type === 'text';

            input.type = wasVisible ? 'password' : 'text';
            button.setAttribute('aria-pressed', wasVisible ? 'false' : 'true');
            button.setAttribute('aria-label', (wasVisible ? 'Show' : 'Hide') + (button.dataset.passwordToggle === 'invitation-password' ? ' password' : ' confirmation password'));
            button.title = button.getAttribute('aria-label');

            const icon = button.querySelector('i');

            if (icon) {
                icon.className = wasVisible ? 'fa-solid fa-eye text-xs' : 'fa-solid fa-eye-slash text-xs';
            }
        });
    </script>
@endsection
