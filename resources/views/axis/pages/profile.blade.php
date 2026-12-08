                <!-- ===================================================================== -->
                <!-- PAGE: PROFILE (`profile`) — details for the signed-in team member     -->
                <!-- ===================================================================== -->
                <div id="page-profile" @class(['app-page', 'active-page' => $initialPage === 'profile', 'space-y-5'])>
                    <div class="flex flex-col gap-1 pt-1">
                        <h1 class="text-xl font-bold text-white tracking-tight">Profile</h1>
                        <p class="text-xs text-slate-300/90">Your account details and sign-in access.</p>
                    </div>

                    @if (session('status'))
                        <div class="ent-card axis-profile-card px-5 py-3 text-xs text-emerald-300" role="status">
                            {{ session('status') }}
                        </div>
                    @endif

                    @php
                        $presence = $currentUser?->getAttribute('presence') ?? ['state' => 'offline', 'label' => 'offline', 'lastSeenAt' => null];
                    @endphp

                    <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[320px_minmax(0,1fr)]">
                        <!-- Identity summary -->
                        <section class="ent-card axis-profile-card flex flex-col items-center px-6 py-6 text-center lg:sticky lg:top-3 lg:max-h-[calc(100dvh-6rem)] lg:overflow-y-auto" aria-labelledby="profile-heading">
                            @if ($currentUser?->avatarUrl)
                                <button type="button" onclick="openModal('modal-profile-photo')"
                                        style="border:0;background:none;padding:0;cursor:zoom-in"
                                        aria-label="View {{ $currentUser->name }}'s profile photo">
                                    <img src="{{ $currentUser->avatarUrl }}"
                                         alt="{{ $currentUser->name }}'s profile photo"
                                         class="aspect-square w-28 rounded-full border-2 border-sky-400/25 bg-sky-500/10 object-cover">
                                </button>
                            @else
                                <span class="axis-sidebar__avatar !h-28 !w-28 !rounded-full !text-2xl" aria-hidden="true">
                                    {{ $currentUser?->initials }}
                                </span>
                            @endif

                            <h2 id="profile-heading" class="mt-4 max-w-full truncate text-base font-bold text-white">{{ $currentUser?->name }}</h2>
                            <p class="mt-1 text-xs text-slate-400">{{ $currentUser?->job_title ?: 'Team member' }}</p>

                            <div class="mt-3 flex flex-wrap items-center justify-center gap-3">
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

                            <button type="button" id="profile-edit" onclick="openModal('drawer-profile-edit')" class="btn-glass mt-4 flex h-9 items-center justify-center gap-2 px-4 text-xs font-semibold">
                                <i class="fa-solid fa-pen text-[11px] text-sky-300" aria-hidden="true"></i>
                                <span>Edit profile</span>
                            </button>
                            <dl class="mt-5 w-full border-t border-sky-400/15 text-left">
                                <div class="flex items-baseline justify-between gap-4 border-b border-sky-400/10 py-2.5">
                                    <dt class="axis-detail__label shrink-0">Login username</dt>
                                    <dd class="axis-detail__value mt-0 min-w-0 break-all text-right text-[13px]">@if ($currentUser?->email)<button type="button" class="axis-email-reveal" data-masked="{{ $currentUser->maskedEmail }}" data-full="{{ $currentUser->email }}" aria-pressed="false" title="Click to show your full email" onclick="toggleOwnEmail(this)">{{ $currentUser->maskedEmail }}</button>@else — @endif</dd>
                                </div>
                                <div class="flex items-baseline justify-between gap-4 border-b border-sky-400/10 py-2.5">
                                    <dt class="axis-detail__label shrink-0">Department</dt>
                                    <dd class="axis-detail__value mt-0 min-w-0 text-right text-[13px]">{{ ($currentUser?->departmentRecord?->name ?? $currentUser?->department) ?: '—' }}</dd>
                                </div>
                                <div class="flex items-baseline justify-between gap-4 border-b border-sky-400/10 py-2.5">
                                    <dt class="axis-detail__label shrink-0">Position</dt>
                                    <dd class="axis-detail__value mt-0 min-w-0 text-right text-[13px]">{{ $currentUser?->positionRecord?->name ?? ($currentUser?->position?->value === 'leader' ? 'Leader' : 'Developer') }}</dd>
                                </div>
                                <div class="flex items-baseline justify-between gap-4 border-b border-sky-400/10 py-2.5">
                                    <dt class="axis-detail__label shrink-0">Sign-in access</dt>
                                    <dd class="axis-detail__value mt-0 min-w-0 text-right text-[13px]">{{ $currentUser?->can_login ? 'Enabled' : 'Locked' }}</dd>
                                </div>
                                <div class="py-2.5">
                                    <dt class="axis-detail__label">Description</dt>
                                    <dd class="axis-detail__value text-[13px]">{{ $currentUser?->description ?: '—' }}</dd>
                                </div>
                            </dl>

                            <form method="POST" action="{{ route('logout') }}" class="mt-2 w-full">
                                @csrf
                                <button type="submit" id="profile-sign-out" class="btn-glass flex h-10 w-full items-center justify-center gap-2 px-4 text-xs font-semibold" aria-label="Sign out">
                                    <i class="fa-solid fa-right-from-bracket text-[11px] text-rose-300" aria-hidden="true"></i>
                                    <span>Sign out</span>
                                </button>
                            </form>
                        </section>

                        <!-- Settings -->
                        <div class="min-w-0 space-y-5">
                            <!-- Change password -->
                            <form method="POST" action="{{ route('admin.profile.password.update') }}" class="ent-card axis-profile-card px-6 py-5">
                                @csrf
                                @method('PATCH')

                                <h3 class="text-sm font-bold text-white">Change password</h3>
                                <p class="axis-field__hint !mt-1">Confirm your current password before choosing a new one.</p>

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
                                    <p class="axis-field__hint !mt-0">At least 8 characters with upper and lower case letters and a number.</p>
                                    <button type="submit" id="profile-password-update" class="btn-primary-glass h-10 px-4 text-xs font-semibold">Update password</button>
                                </div>
                            </form>

                            @include('axis.partials.two-factor-card')
                        </div>
                    </div>

                    <x-axis.drawer id="drawer-profile-edit" mode="view" icon="fa-user-pen"
                                   breadcrumb="Profile" title="Edit profile"
                                   description="Update your photo and the name your team sees.">
                        <div class="space-y-6">
                            <section class="space-y-0" aria-labelledby="profile-photo-heading">
                                <h3 id="profile-photo-heading" class="text-sm font-bold text-white">Profile photo</h3>
                                <p class="axis-field__hint !mt-1">JPG, PNG or WebP. Max 2 MB.</p>

                                <div class="mt-4 flex flex-wrap items-start gap-3">
                                    <form method="POST" action="{{ route('admin.profile.photo.store') }}" enctype="multipart/form-data" class="flex flex-wrap items-start gap-3">
                                        @csrf
                                        <div class="min-w-0">
                                            <input id="profile-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp"
                                                   class="hidden" onchange="updateProfilePhotoLabel(this)">
                                            <label for="profile-photo" class="btn-glass flex h-10 cursor-pointer select-none items-center justify-center px-4 text-xs font-semibold">Choose file</label>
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
                            </section>

                            <form method="POST" action="{{ route('admin.profile.name.update') }}" class="border-t border-sky-400/15 pt-6">
                                @csrf
                                @method('PATCH')

                                <h3 class="text-sm font-bold text-white">Your details</h3>
                                <p class="axis-field__hint !mt-1">Shown to your team. Email, department, position and sign-in access are managed by an admin.</p>

                                <div class="mt-4 space-y-4">
                                    <div>
                                        <label for="profile-name" class="axis-field__label">Name</label>
                                        <input id="profile-name" name="name" type="text" maxlength="255" required autocomplete="name"
                                               value="{{ old('name', $currentUser?->name) }}"
                                               aria-invalid="@error('name') true @else false @enderror"
                                               class="axis-input h-10 px-3 text-sm">
                                        @error('name')
                                            <p class="axis-field__error">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="profile-job-title" class="axis-field__label">Job title</label>
                                        <input id="profile-job-title" name="job_title" type="text" maxlength="255" autocomplete="organization-title"
                                               value="{{ old('job_title', $currentUser?->job_title) }}"
                                               aria-invalid="@error('job_title') true @else false @enderror"
                                               class="axis-input h-10 px-3 text-sm">
                                        @error('job_title')
                                            <p class="axis-field__error">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="profile-description" class="axis-field__label">Description</label>
                                        <textarea id="profile-description" name="description" rows="3" maxlength="5000"
                                                  aria-invalid="@error('description') true @else false @enderror"
                                                  class="axis-input px-3 py-2 text-sm">{{ old('description', $currentUser?->description) }}</textarea>
                                        @error('description')
                                            <p class="axis-field__error">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>

                                <div class="mt-4 flex justify-end">
                                    <button type="submit" id="profile-name-update" class="btn-primary-glass h-10 px-4 text-xs font-semibold">Save changes</button>
                                </div>
                            </form>
                        </div>
                    </x-axis.drawer>

                    @if ($errors->hasAny(['name', 'job_title', 'description', 'photo']))
                        <script>window.addEventListener('load', () => openModal('drawer-profile-edit'));</script>
                    @endif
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
