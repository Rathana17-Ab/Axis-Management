                <!-- ===================================================================== -->
                <!-- PAGE: PROFILE (`profile`) — details for the signed-in team member     -->
                <!-- ===================================================================== -->
                <div id="page-profile" @class(['app-page', 'active-page' => $initialPage === 'profile', 'space-y-5'])>
                    <div class="flex flex-col gap-1 pt-1">
                        <h1 class="text-xl font-bold text-white tracking-tight">Profile</h1>
                        <p class="text-xs text-slate-300/90">Your account details and sign-in access.</p>
                    </div>

                    <section class="ent-card axis-profile-card" aria-labelledby="profile-heading">
                        @if (session('status'))
                            <div class="border-b border-sky-400/15 px-5 py-3 text-xs text-emerald-300" role="status">
                                {{ session('status') }}
                            </div>
                        @endif

                        <div class="px-6 py-6">
                            <!-- Identity -->
                            <div class="flex flex-col gap-6 md:flex-row md:items-start">
                                <div class="w-28 shrink-0">
                                    @if ($currentUser?->avatarUrl)
                                        <button type="button" onclick="openModal('modal-profile-photo')"
                                                style="border:0;background:none;padding:0;cursor:zoom-in"
                                                aria-label="View {{ $currentUser->name }}'s profile photo">
                                            <img src="{{ $currentUser->avatarUrl }}"
                                                 alt="{{ $currentUser->name }}'s profile photo"
                                                 class="aspect-square w-28 rounded-2xl border border-sky-400/20 bg-sky-500/10 object-cover">
                                        </button>
                                    @else
                                        <span class="axis-sidebar__avatar !h-28 !w-28 !rounded-2xl !text-2xl" aria-hidden="true">
                                            {{ $currentUser?->initials }}
                                        </span>
                                    @endif
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-start justify-between gap-4">
                                        <div class="min-w-0">
                                            <h2 id="profile-heading" class="text-base font-bold text-white truncate">{{ $currentUser?->name }}</h2>
                                            <p class="text-xs text-slate-400 mt-1">{{ $currentUser?->job_title ?: 'Team member' }}</p>
                                        </div>
                                        @php
                                            $presence = $currentUser?->getAttribute('presence') ?? ['state' => 'offline', 'label' => 'offline', 'lastSeenAt' => null];
                                        @endphp
                                        <div class="flex flex-col items-end gap-1">
                                            <span @class([
                                                'inline-flex items-center h-6 px-2 rounded-full text-xs font-medium border',
                                                'text-emerald-300 bg-emerald-500/10 border-emerald-400/25' => $currentUser?->status?->value === 'active',
                                                'text-amber-300 bg-amber-500/10 border-amber-400/25' => $currentUser?->status?->value !== 'active',
                                            ])>{{ $currentUser?->status ? ucfirst($currentUser->status->value) : '—' }}</span>
                                            <span class="axis-presence axis-presence--{{ $presence['state'] }}" title="{{ $presence['lastSeenAt'] ? 'Last seen '.$presence['lastSeenAt'] : 'No sign-in recorded' }}">
                                                <span class="axis-presence__dot" aria-hidden="true"></span>
                                                <span>{{ $presence['label'] }}</span>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Profile photo -->
                            <div class="mt-6 border-t border-sky-400/15 pt-5">
                                <div class="flex flex-col gap-4 justify-between md:flex-row md:items-start">
                                    <div class="min-w-0">
                                        <h3 class="text-sm font-bold text-white">Profile photo</h3>
                                        <p class="axis-field__hint">JPG, PNG or WebP. Max 2 MB.</p>
                                    </div>
                                    <div class="flex flex-wrap items-start gap-4">
                                        <form method="POST" action="{{ route('admin.profile.photo.store') }}" enctype="multipart/form-data" class="flex flex-wrap items-start gap-4">
                                            @csrf
                                            <div class="min-w-0 max-w-xs flex-1">
                                                <input id="profile-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp"
                                                       class="hidden" onchange="updateProfilePhotoLabel(this)">
                                                <label for="profile-photo" class="btn-glass flex h-10 w-full cursor-pointer select-none items-center justify-center text-xs font-semibold">Choose file</label>
                                                <p id="profile-photo-name" class="axis-field__hint break-all" title="No file chosen">No file chosen</p>
                                                @error('photo')
                                                    <p class="axis-field__error">{{ $message }}</p>
                                                @enderror
                                            </div>
                                            <button type="submit" id="profile-photo-upload" class="btn-glass h-10 px-4 text-xs font-semibold">Upload photo</button>
                                        </form>

                                        @if ($currentUser?->avatar_path)
                                            <form method="POST" action="{{ route('admin.profile.photo.destroy') }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn-glass h-10 px-4 text-xs font-semibold text-rose-300">Remove photo</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- Display name -->
                            <form method="POST" action="{{ route('admin.profile.name.update') }}" class="mt-6 border-t border-sky-400/15 pt-5">
                                @csrf
                                @method('PATCH')

                                <h3 class="text-sm font-bold text-white">Your name</h3>
                                <p class="text-xs text-slate-400 mt-1">This is the name your team sees.</p>

                                <div class="mt-4 max-w-md">
                                    <label for="profile-name" class="axis-field__label">Name</label>
                                    <div class="flex items-center gap-3">
                                        <input id="profile-name" name="name" type="text" maxlength="255" required autocomplete="name"
                                               value="{{ old('name', $currentUser?->name) }}"
                                               aria-invalid="@error('name') true @else false @enderror"
                                               class="axis-input h-10 min-w-0 flex-1 px-3 text-sm">
                                        <button type="submit" id="profile-name-update" class="btn-primary-glass h-10 shrink-0 px-4 text-xs font-semibold">Save name</button>
                                    </div>
                                    @error('name')
                                        <p class="axis-field__error">{{ $message }}</p>
                                    @enderror
                                </div>
                            </form>

                            <!-- Account details -->
                            <dl class="mt-6 grid grid-cols-1 gap-x-6 gap-y-4 border-t border-sky-400/15 pt-5 sm:grid-cols-2">
                                <div class="min-w-0">
                                    <dt class="axis-detail__label">Login username</dt>
                                    <dd class="axis-detail__value break-all">{{ $currentUser?->email ?: '—' }}</dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="axis-detail__label">Department</dt>
                                    <dd class="axis-detail__value">{{ ($currentUser?->departmentRecord?->name ?? $currentUser?->department) ?: '—' }}</dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="axis-detail__label">Position</dt>
                                    <dd class="axis-detail__value">{{ $currentUser?->positionRecord?->name ?? ($currentUser?->position?->value === 'leader' ? 'Leader' : 'Developer') }}</dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="axis-detail__label">Sign-in access</dt>
                                    <dd class="axis-detail__value">{{ $currentUser?->can_login ? 'Enabled' : 'Locked' }}</dd>
                                </div>
                                <div class="min-w-0 sm:col-span-2">
                                    <dt class="axis-detail__label">Description</dt>
                                    <dd class="axis-detail__value">{{ $currentUser?->description ?: '—' }}</dd>
                                </div>
                            </dl>

                            <!-- Change password -->
                            <form method="POST" action="{{ route('admin.profile.password.update') }}" class="mt-6 border-t border-sky-400/15 pt-5">
                                @csrf
                                @method('PATCH')

                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <h3 class="text-sm font-bold text-white">Change password</h3>
                                        <p class="text-xs text-slate-400 mt-1">Confirm your current password before choosing a new one.</p>
                                    </div>
                                </div>

                                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                                    <div class="min-w-0">
                                        <label for="current-password" class="axis-field__label">Current password</label>
                                        <input id="current-password" name="current_password" type="password" autocomplete="current-password"
                                               aria-invalid="@error('current_password') true @else false @enderror"
                                               class="axis-input h-10 px-3 text-sm">
                                        @error('current_password')
                                            <p class="axis-field__error">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div class="min-w-0">
                                        <label for="new-password" class="axis-field__label">New password</label>
                                        <input id="new-password" name="password" type="password" autocomplete="new-password" data-password-rules
                                               aria-invalid="@error('password') true @else false @enderror"
                                               class="axis-input h-10 px-3 text-sm">
                                        @error('password')
                                            <p class="axis-field__error">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div class="min-w-0">
                                        <label for="new-password-confirmation" class="axis-field__label">Confirm new password</label>
                                        <input id="new-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password"
                                               class="axis-input h-10 px-3 text-sm">
                                    </div>
                                </div>

                                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                                    <p class="axis-field__hint">At least 8 characters with upper and lower case letters and a number.</p>
                                    <button type="submit" id="profile-password-update" class="btn-primary-glass h-10 px-4 text-xs font-semibold">Update password</button>
                                </div>
                            </form>
                        </div>

                        <div class="flex justify-end border-t border-sky-400/15 px-6 py-4">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" id="profile-sign-out" class="btn-glass h-10 px-4 text-xs font-semibold flex items-center gap-2" aria-label="Sign out">
                                    <i class="fa-solid fa-right-from-bracket text-[11px] text-rose-300" aria-hidden="true"></i>
                                    <span>Sign out</span>
                                </button>
                            </form>
                        </div>
                    </section>

                    @if ($currentUser?->avatarUrl)
                        <div id="modal-profile-photo" class="axis-modal-overlay fixed inset-0 z-[245] hidden items-center justify-center p-4"
                             role="dialog" aria-modal="true" aria-label="Profile photo preview"
                             onclick="if (event.target === this) closeModal('modal-profile-photo')"
                             onkeydown="if (event.key === 'Escape') closeModal('modal-profile-photo')">
                            <div class="axis-modal relative" onclick="event.stopPropagation()">
                                <button type="button" onclick="closeModal('modal-profile-photo')"
                                        style="position:absolute;right:12px;top:12px;z-index:1"
                                        class="axis-topbar-icon-btn" aria-label="Close photo preview" data-autofocus>
                                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                </button>
                                <img src="{{ $currentUser->avatarUrl }}"
                                     alt="{{ $currentUser->name }}'s profile photo"
                                     style="display:block;max-width:min(80vw,560px);max-height:70dvh;width:auto;height:auto;margin:auto"
                                     class="rounded-xl border border-sky-400/20 bg-sky-500/10 object-contain">
                            </div>
                        </div>
                    @endif
                </div>
