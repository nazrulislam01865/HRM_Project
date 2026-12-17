<div class="mx-auto mt-24 max-w-sm card">
    <h1 class="mb-1 text-xl font-bold">HRMS Workspace</h1>
    <p class="mb-4 text-sm text-slate-600">Sign in to continue</p>
    <form wire:submit="login" class="space-y-3">
        <div>
            <label class="label">Email <span class="text-red-600" aria-hidden="true">*</span></label>
            <input type="email" wire:model="email" class="input">
            @error('email') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label">Password <span class="text-red-600" aria-hidden="true">*</span></label>
            <input type="password" wire:model="password" class="input">
            @error('password') <p class="error">{{ $message }}</p> @enderror
        </div>
        <button class="btn-primary w-full">Sign in</button>
    </form>
</div>
