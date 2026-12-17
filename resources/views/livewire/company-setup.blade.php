<div>
    <x-page-header title="Company settings" subtitle="Company name, logo and theme. The theme applies to your company's users only." :crumbs="['Reporting & Admin', 'Company settings']" />

    @if (session('status'))
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    <div class="card mb-5 w-full">
        <h3 class="mb-3 font-semibold">Logo</h3>
        <x-photo-upload wire-model="logo" label="logo" size="h-20 w-20" max-size-mb="1"
            :current-url="$logoPath ? asset('storage/'.$logoPath) : null"
            hint="Square image, up to 1 MB."
            auto-save-method="saveLogo"
            :remove-method="$logoPath ? 'removeLogo' : null" />
    </div>

    <div class="card w-full">
        <form wire:submit="save" class="space-y-4">
            <div>
                <label class="label">Company name <span class="text-red-600" aria-hidden="true">*</span></label>
                <input wire:model="name" class="input">
                @error('name') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="label">Primary colour <span class="text-red-600" aria-hidden="true">*</span></label>
                    <input type="color" wire:model="themePrimary" class="h-10 w-full rounded-md border border-slate-300">
                    @error('themePrimary') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Sidebar colour <span class="text-red-600" aria-hidden="true">*</span></label>
                    <input type="color" wire:model="themeAccent" class="h-10 w-full rounded-md border border-slate-300">
                    @error('themeAccent') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>
            <button class="btn-primary">Save</button>
        </form>
    </div>
</div>
