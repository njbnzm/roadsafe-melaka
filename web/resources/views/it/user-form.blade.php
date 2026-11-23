@php
    use App\Models\User;
    use App\Http\Controllers\It\UserController as U;
    $editing = $user !== null;
    $roleId = old('role_id', $user->role_id ?? User::ROLE_POLICE);
    $isSelf = $editing && $user->user_id === auth()->id();
@endphp
<x-layouts.portal :title="$editing ? $user->user_id : 'Add a user'"
                  :heading="$editing ? $user->full_name : 'Add a user'"
                  :subheading="$editing ? 'IC '.$user->ic_number.' · '.$user->roleLabel().' · joined '.$user->created_at->format('j M Y') : 'Saved to the User Management database (MySQL, Exabytes).'">
    <p class="-mt-3 mb-5"><a href="{{ route('it.users') }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-rs-blue underline">
        <x-lucide-arrow-left class="size-4" aria-hidden="true" />Back to users</a></p>

    @if ($errors->hasAny(['full_name', 'email', 'phone_number', 'role_id', 'job_title', 'organization_id', 'employment_status', 'password']))
        <div class="notice notice-error mb-6" role="alert" tabindex="-1" id="error-summary">
            <x-lucide-circle-alert aria-hidden="true" />
            <div>
                <p class="font-semibold">Nothing was saved. Fix {{ $errors->count() === 1 ? 'this' : 'these '.$errors->count() }} first:</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($errors->keys() as $field)<li><a href="#{{ $field }}" class="underline">{{ $errors->first($field) }}</a></li>@endforeach
                </ul>
            </div>
        </div>
        <script>document.getElementById('error-summary').focus();</script>
    @endif

    {{-- Editing has a side column (access and activity); a new account is one readable column. --}}
    <div @class(['grid gap-6', 'xl:grid-cols-[minmax(0,1.4fr)_minmax(300px,1fr)]' => $editing, 'max-w-3xl' => ! $editing])>
        <form method="POST" action="{{ $editing ? route('it.users.update', $user->user_id) : route('it.users.store') }}"
              class="card grid content-start gap-5 self-start p-5" data-submitting="Saving..." novalidate>
            @csrf
            @if ($editing) @method('PATCH') @endif
            <h2 class="text-lg font-semibold">{{ $editing ? 'Account details' : 'New account' }}</h2>

            <div class="grid gap-5 sm:grid-cols-2">
                <div class="field sm:col-span-2">
                    <label for="full_name">Full name <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <input id="full_name" name="full_name" type="text" maxlength="150" required class="input" autocomplete="off"
                           value="{{ old('full_name', $user->full_name ?? '') }}" @error('full_name') aria-invalid="true" aria-describedby="full_name-error" @enderror>
                    @error('full_name') <p id="full_name-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="ic_number">IC number <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <input id="ic_number" name="ic_number" type="text" inputmode="numeric" maxlength="14" required class="input tabular-nums" autocomplete="off"
                           placeholder="900101-04-5123" data-ic-input value="{{ old('ic_number', $user->ic_number ?? '') }}"
                           aria-describedby="ic_number-help @error('ic_number') ic_number-error @enderror" @error('ic_number') aria-invalid="true" @enderror>
                    <p id="ic_number-help" class="field-help">12 digits; the dashes are added for you.</p>
                    @error('ic_number') <p id="ic_number-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="email">Email <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <input id="email" name="email" type="email" maxlength="150" required class="input" autocomplete="off"
                           value="{{ old('email', $user->email ?? '') }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email') <p id="email-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="phone_number">Phone</label>
                    <input id="phone_number" name="phone_number" type="tel" maxlength="20" class="input" placeholder="012-345 6789"
                           value="{{ old('phone_number', $user->phone_number ?? '') }}" @error('phone_number') aria-invalid="true" aria-describedby="phone_number-error" @enderror>
                    @error('phone_number') <p id="phone_number-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field sm:col-span-2">
                    <label for="role_id">Role <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <select id="role_id" name="role_id" class="input" data-role-select
                            @error('role_id') aria-invalid="true" aria-describedby="role_id-error" @enderror>
                        @foreach (User::ROLE_LABELS as $id => $label)<option value="{{ $id }}" @selected($roleId === $id)>{{ $label }}</option>@endforeach
                    </select>
                    @if ($isSelf)<p class="field-help">You cannot remove your own IT officer access.</p>@endif
                    @error('role_id') <p id="role_id-error" class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            {{-- Staff details: only for police, inspectors and IT officers (the STAFF table). --}}
            <fieldset class="grid gap-5 border-t border-rs-line pt-5 sm:grid-cols-2" data-staff-fields @if ($roleId === User::ROLE_PUBLIC) hidden @endif>
                <legend class="float-left w-full font-semibold sm:col-span-2">Staff details</legend>
                <div class="field">
                    <label for="job_title">Job title <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <input id="job_title" name="job_title" type="text" maxlength="100" class="input" placeholder="Inspector, Sergeant, Road Inspector..."
                           value="{{ old('job_title', $staff->job_title ?? '') }}" @error('job_title') aria-invalid="true" aria-describedby="job_title-error" @enderror>
                    @error('job_title') <p id="job_title-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="employment_status">Employment</label>
                    <select id="employment_status" name="employment_status" class="input">
                        @foreach (U::EMPLOYMENT as $e)<option value="{{ $e }}" @selected(old('employment_status', $staff->employment_status ?? 'Active') === $e)>{{ $e }}</option>@endforeach
                    </select>
                </div>
                <div class="field sm:col-span-2">
                    <label for="organization_id">Agency <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <select id="organization_id" name="organization_id" class="input" @error('organization_id') aria-invalid="true" aria-describedby="organization_id-error" @enderror>
                        <option value="">Choose an agency</option>
                        @foreach ($organizations as $id => $name)<option value="{{ $id }}" @selected(old('organization_id', $staff->organization_id ?? '') === $id)>{{ $name }}</option>@endforeach
                    </select>
                    @error('organization_id') <p id="organization_id-error" class="field-error">{{ $message }}</p> @enderror
                </div>
            </fieldset>

            @unless ($editing)
                <fieldset class="grid gap-5 border-t border-rs-line pt-5 sm:grid-cols-2">
                    <legend class="float-left w-full font-semibold sm:col-span-2">First password</legend>
                    <div class="field">
                        <label for="password">Password <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <x-password-input id="password" autocomplete="new-password" meter
                                          :describedby="'password-help'.($errors->has('password') ? ' password-error' : '')" :invalid="$errors->has('password')" />
                        <p id="password-help" class="field-help">8+ characters with upper and lower case and a number. Tell the person in person or by phone.</p>
                        @error('password') <p id="password-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="password_confirmation">Type it again <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <x-password-input id="password_confirmation" name="password_confirmation" autocomplete="new-password" />
                    </div>
                </fieldset>
            @endunless

            <div><button type="submit" class="btn btn-primary"><span data-label>{{ $editing ? 'Save changes' : 'Create account' }}</span></button></div>
        </form>

        @if ($editing)
            <div class="grid content-start gap-6">
                <section class="card p-4" aria-labelledby="access-heading">
                    <h2 id="access-heading" class="font-semibold">Access</h2>
                    <div class="mt-2 flex items-center gap-2"><x-status-badge :status="$user->account_status" /></div>
                    <div class="mt-4 flex flex-wrap gap-3">
                        @if ($user->account_status === 'Active')
                            @unless ($isSelf)
                                <button type="button" class="btn btn-outline" data-dialog-open="suspend-dialog"><x-lucide-ban aria-hidden="true" />Suspend account</button>
                            @endunless
                        @else
                            <form method="POST" action="{{ route('it.users.status', $user->user_id) }}">
                                @csrf
                                <input type="hidden" name="account_status" value="Active">
                                <button type="submit" class="btn btn-primary"><x-lucide-circle-check aria-hidden="true" />Restore account</button>
                            </form>
                        @endif
                        <button type="button" class="btn btn-outline" data-dialog-open="password-dialog">Set a new password</button>
                    </div>
                    @if ($isSelf)<p class="mt-3 text-sm text-rs-muted">This is your own account, so it cannot be suspended here.</p>@endif
                </section>

                <section class="card" aria-labelledby="activity-heading">
                    <div class="card-head"><h2 id="activity-heading">Activity in other databases</h2></div>
                    @if (empty($activity))
                        <p class="p-4 text-sm text-rs-muted">IT officers work only in the User Management database.</p>
                    @else
                        <dl class="px-4 pb-2">
                            @foreach ($activity as $label => [$count, $error])
                                <div class="flex items-center justify-between gap-3 border-t border-rs-line py-3 first:border-t-0">
                                    <dt class="text-sm">{{ $label }}</dt>
                                    <dd class="font-display text-lg font-bold tabular-nums">
                                        @if ($error)<span class="text-sm font-semibold text-rs-red">Not reachable</span>@else{{ $count }}@endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                </section>
            </div>

            <x-dialog id="suspend-dialog" title="Suspend {{ $user->full_name }}?" bag="suspend">
                <form method="POST" action="{{ route('it.users.status', $user->user_id) }}" class="grid gap-4 p-5" data-submitting="Suspending...">
                    @csrf
                    <input type="hidden" name="account_status" value="Suspended">
                    <p>They will be signed out on their next click and cannot sign in until you restore the account. Their reports, cases and records are kept.</p>
                    <div class="field">
                        <label for="suspend-reason">Reason <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <textarea id="suspend-reason" name="reason" rows="3" maxlength="300" class="input"
                                  placeholder="e.g. 5 false reports rejected by traffic police this week; or instruction from PDRM after a disciplinary case"
                                  @error('reason', 'suspend') aria-invalid="true" aria-describedby="suspend-reason-error" @enderror>{{ old('reason') }}</textarea>
                        @error('reason', 'suspend') <p id="suspend-reason-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-wrap justify-end gap-3">
                        <button type="button" class="btn btn-outline" data-dialog-close autofocus>Keep active</button>
                        <button type="submit" class="btn btn-danger"><span data-label>Suspend account</span></button>
                    </div>
                </form>
            </x-dialog>

            <x-dialog id="password-dialog" title="Set a new password for {{ $user->full_name }}" bag="password">
                <form method="POST" action="{{ route('it.users.password', $user->user_id) }}" class="grid gap-4 p-5" data-submitting="Saving...">
                    @csrf
                    <div class="field">
                        <label for="new-password">New password</label>
                        <x-password-input id="new-password" autocomplete="new-password" autofocus meter
                                          :describedby="'new-password-help'.($errors->getBag('password')->has('password') ? ' new-password-error' : '')"
                                          :invalid="$errors->getBag('password')->has('password')" />
                        <p id="new-password-help" class="field-help">8+ characters with upper and lower case and a number. Also ends "keep me signed in" on every device.</p>
                        @error('password', 'password') <p id="new-password-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="new-password-confirmation">Type it again</label>
                        <x-password-input id="new-password-confirmation" name="password_confirmation" autocomplete="new-password" />
                    </div>
                    <div class="flex flex-wrap justify-end gap-3">
                        <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                        <button type="submit" class="btn btn-primary"><span data-label>Save password</span></button>
                    </div>
                </form>
            </x-dialog>
        @endif
    </div>
</x-layouts.portal>
