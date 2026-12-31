<div>
    <x-page-header title="Account and security" :crumbs="['Workspace', 'Account and security']" />
    <div class="grid gap-6 md:grid-cols-2">
        <section class="card">
            <h2 class="mb-3 font-semibold">Account details</h2>
            <dl class="divide-y divide-slate-100 text-sm">
                <div class="flex justify-between py-2"><dt class="text-slate-500">Display name</dt><dd>{{ auth()->user()->name }}</dd></div>
                <div class="flex justify-between py-2"><dt class="text-slate-500">Email</dt><dd>{{ auth()->user()->email }}</dd></div>
                <div class="flex justify-between py-2"><dt class="text-slate-500">Roles</dt><dd class="text-right">{{ auth()->user()->activeRoles()->pluck('name')->implode(', ') ?: 'None' }}</dd></div>
                <div class="flex justify-between py-2"><dt class="text-slate-500">Company</dt><dd>{{ auth()->user()->company?->name }}</dd></div>
            </dl>
        </section>

        <section class="card">
            <h2 class="mb-3 font-semibold">Change password</h2>
            @if ($changed)
                <div class="mb-3 rounded-md border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-800">Password updated.</div>
            @endif
            <form wire:submit="changePassword" class="space-y-3">
                <div>
                    <label class="label">Current password <span class="text-red-600" aria-hidden="true">*</span></label>
                    <input type="password" wire:model="currentPassword" autocomplete="current-password" class="input">
                    @error('currentPassword') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">New password <span class="text-red-600" aria-hidden="true">*</span></label>
                    <input type="password" wire:model="newPassword" autocomplete="new-password" class="input">
                    <p class="mt-1 text-xs text-slate-500">At least 8 characters with letters and numbers.</p>
                    @error('newPassword') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Confirm new password <span class="text-red-600" aria-hidden="true">*</span></label>
                    <input type="password" wire:model="newPasswordConfirmation" autocomplete="new-password" class="input">
                    @error('newPasswordConfirmation') <p class="error">{{ $message }}</p> @enderror
                </div>
                <button class="btn-primary">Update password</button>
            </form>
        </section>
    </div>
</div>
