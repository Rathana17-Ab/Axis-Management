                <!-- ===================================================================== -->
                <!-- PAGE: PROFILE (`profile`) — details for the signed-in team member     -->
                <!-- ===================================================================== -->
                <div id="page-profile" @class(['app-page', 'active-page' => $initialPage === 'profile', 'space-y-5'])>
                    <div class="flex flex-col gap-1 pt-1">
                        <h1 class="text-xl font-bold text-white tracking-tight">Profile</h1>
                        <p class="text-xs text-slate-300/90">Your account details and sign-in access.</p>
                    </div>

                    @if (session('status'))
                        <div class="ent-card axis-profile-card flex items-center justify-between gap-3 px-5 py-3 text-xs text-emerald-300" role="status" data-auto-dismiss="5000">
                            <span>{{ session('status') }}</span>
                            <button type="button" onclick="this.closest('[role=status]').remove()" class="shrink-0 text-base leading-none text-emerald-300/70 hover:text-emerald-200" aria-label="Dismiss" title="Dismiss">&times;</button>
                        </div>
                    @endif

                    @php
                        $presence = $currentUser?->getAttribute('presence') ?? ['state' => 'offline', 'label' => 'offline', 'lastSeenAt' => null];
                    @endphp

                    <div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-2">
                        <div class="min-w-0 space-y-5">
                            <!-- Identity: who you are, with the two actions on the same row -->
                            <section class="ent-card axis-profile-card" aria-labelledby="profile-heading">
                                <div class="flex flex-col gap-5 px-6 py-6 sm:flex-row sm:flex-wrap sm:items-center">
                                    @if ($currentUser?->avatarUrl)
                                        <button type="button" onclick="openModal('modal-profile-photo')"
                                                style="border:0;background:none;padding:0;cursor:zoom-in"
                                                class="shrink-0 self-start sm:self-center"
                                                aria-label="View {{ $currentUser->name }}'s profile photo">
                                            <img src="{{ $currentUser->avatarUrl }}"
                                                 alt="{{ $currentUser->name }}'s profile photo"
                                                 class="aspect-square w-20 rounded-full border-2 border-sky-400/25 bg-sky-500/10 object-cover">
                                        </button>
                                    @else
                                        <span class="axis-sidebar__avatar !h-20 !w-20 shrink-0 !rounded-full !text-xl" aria-hidden="true">
                                            {{ $currentUser?->initials }}
                                        </span>
                                    @endif

                                    <div class="min-w-0 flex-1 basis-48">
                                        <h2 id="profile-heading" class="truncate text-lg font-bold text-white">{{ $currentUser?->name }}</h2>
                                        <div data-profile-field="job-title">
                                            <p class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-400" data-profile-view @if ($errors->has('job_title')) hidden @endif>
                                                <span class="truncate">{{ $currentUser?->job_title ?: 'Team member' }}</span>
                                                <button type="button" class="axis-profile-pen" onclick="toggleProfileField('job-title')" title="Edit job title" aria-label="Edit job title"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                                            </p>
                                            <form method="POST" action="{{ route('admin.profile.name.update') }}" class="mt-1.5 flex flex-wrap items-center gap-2" data-profile-form @unless ($errors->has('job_title')) hidden @endunless>
                                                @csrf
                                                @method('PATCH')
                                                <input id="profile-job-title" name="job_title" type="text" maxlength="255" autocomplete="organization-title" aria-label="Job title"
                                                       value="{{ old('job_title', $currentUser?->job_title) }}"
                                                       aria-invalid="@error('job_title') true @else false @enderror"
                                                       class="axis-input h-9 min-w-0 flex-1 px-3 text-xs">
                                                <button type="submit" id="profile-job-title-save" class="btn-primary-glass h-9 px-3 text-xs font-semibold">Save</button>
                                                <button type="button" class="btn-glass h-9 px-3 text-xs font-semibold" onclick="toggleProfileField('job-title')">Cancel</button>
                                                @error('job_title')
                                                    <p class="axis-field__error w-full">{{ $message }}</p>
                                                @enderror
                                            </form>
                                        </div>
                                        <div class="mt-2.5 flex flex-wrap items-center gap-3">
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

                                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                                        <form method="POST" action="{{ route('logout') }}">
                                            @csrf
                                            <button type="submit" id="profile-sign-out" class="btn-glass flex h-10 items-center justify-center gap-2 px-4 text-xs font-semibold" aria-label="Sign out">
                                                <i class="fa-solid fa-right-from-bracket text-[11px] text-rose-300" aria-hidden="true"></i>
                                                <span>Sign out</span>
                                            </button>
                                        </form>
                                    </div>
                                </div>

                                <dl class="grid grid-cols-1 gap-x-6 gap-y-4 border-t border-sky-400/15 px-6 py-5 sm:grid-cols-2">
                                    <div class="min-w-0">
                                        <dt class="axis-detail__label">Login username</dt>
                                        <dd class="axis-detail__value mt-1 break-all text-[13px]">@if ($currentUser?->email)<button type="button" class="axis-email-reveal" data-masked="{{ $currentUser->maskedEmail }}" data-full="{{ $currentUser->email }}" aria-pressed="false" title="Click to show your full email" onclick="toggleOwnEmail(this)">{{ $currentUser->maskedEmail }}</button>@else — @endif</dd>
                                    </div>
                                    <div class="min-w-0">
                                        <dt class="axis-detail__label">Department</dt>
                                        <dd class="axis-detail__value mt-1 text-[13px]">{{ ($currentUser?->departmentRecord?->name ?? $currentUser?->department) ?: '—' }}</dd>
                                    </div>
                                    <div class="min-w-0">
                                        <dt class="axis-detail__label">Position</dt>
                                        <dd class="axis-detail__value mt-1 text-[13px]">{{ $currentUser?->positionRecord?->name ?? ($currentUser?->position?->value === 'leader' ? 'Leader' : 'Developer') }}</dd>
                                    </div>
                                    <div class="min-w-0">
                                        <dt class="axis-detail__label">Sign-in access</dt>
                                        <dd class="axis-detail__value mt-1 text-[13px]">{{ $currentUser?->can_login ? 'Enabled' : 'Locked' }}</dd>
                                    </div>
                                    <div class="min-w-0 sm:col-span-2">
                                        <div data-profile-field="description">
                                            <dt class="axis-detail__label flex items-center gap-1.5" data-profile-view @if ($errors->has('description')) hidden @endif>
                                                <span>Description</span>
                                                <button type="button" class="axis-profile-pen" onclick="toggleProfileField('description')" title="Edit description" aria-label="Edit description"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                                            </dt>
                                            <dd class="axis-detail__value mt-1 text-[13px]" data-profile-view @if ($errors->has('description')) hidden @endif>{{ $currentUser?->description ?: '—' }}</dd>
                                            <form method="POST" action="{{ route('admin.profile.name.update') }}" data-profile-form @unless ($errors->has('description')) hidden @endunless>
                                                @csrf
                                                @method('PATCH')
                                                <label for="profile-description" class="axis-field__label">Description</label>
                                                <textarea id="profile-description" name="description" rows="3" maxlength="5000"
                                                          aria-invalid="@error('description') true @else false @enderror"
                                                          class="axis-input px-3 py-2 text-sm">{{ old('description', $currentUser?->description) }}</textarea>
                                                @error('description')
                                                    <p class="axis-field__error">{{ $message }}</p>
                                                @enderror
                                                <div class="mt-2 flex justify-end gap-2">
                                                    <button type="button" class="btn-glass h-9 px-3 text-xs font-semibold" onclick="toggleProfileField('description')">Cancel</button>
                                                    <button type="submit" id="profile-description-save" class="btn-primary-glass h-9 px-3 text-xs font-semibold">Save</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </dl>
                            </section>

                            <section class="ent-card axis-profile-card px-6 py-5" aria-labelledby="profile-photo-heading">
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
                        </div>

                        <div class="min-w-0 space-y-5">
                            <!-- Name -->
                            <form method="POST" action="{{ route('admin.profile.name.update') }}" class="ent-card axis-profile-card px-6 py-5">
                                @csrf
                                @method('PATCH')

                                <h3 class="text-sm font-bold text-white">Your name</h3>
                                <p class="axis-field__hint !mt-1">This is the name your team sees.</p>

                                <div class="mt-4">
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

                            <!-- Telegram notifications -->
                            <section class="ent-card axis-profile-card px-6 py-5" aria-labelledby="profile-telegram-heading">
                                <h3 id="profile-telegram-heading" class="text-sm font-bold text-white">Telegram notifications</h3>
                                <p class="axis-field__hint !mt-1">Get task, deadline, issue and report alerts as a Telegram message. They always appear in the bell and by email too.</p>

                                <div class="mt-4 flex flex-wrap items-center gap-3">
                                    <span id="telegram-link-status" class="text-sm text-slate-300">Checking…</span>
                                    <button type="button" id="telegram-link-connect" onclick="connectTelegram()" class="btn-primary-glass hidden h-10 shrink-0 px-4 text-xs font-semibold">Connect Telegram</button>
                                    <button type="button" id="telegram-link-disconnect" onclick="disconnectTelegram()" class="hidden h-10 shrink-0 rounded-lg border border-white/10 px-4 text-xs font-semibold text-slate-200 hover:bg-white/10">Disconnect</button>
                                </div>
                                <p id="telegram-link-help" class="axis-field__hint hidden"></p>
                            </section>

                            <!-- Change password -->
                            <form method="POST" action="{{ route('admin.profile.password.update') }}" class="ent-card axis-profile-card px-6 py-5">
                                @csrf
                                @method('PATCH')

                                <h3 class="text-sm font-bold text-white">Change password</h3>
                                <p class="axis-field__hint !mt-1">Confirm your current password before choosing a new one.</p>

                                <div class="mt-4 grid grid-cols-1 gap-4">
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
                        </div>
                    </div>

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
