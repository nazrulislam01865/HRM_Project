<div>
    <x-page-header title="Company settings" subtitle="Company name, logo and theme. The theme applies to your company's users only." :crumbs="['Reporting & Admin', 'Company settings']" />
    <div class="card max-w-xl">
        <form wire:submit="save" class="space-y-4">
            <div>
                <label class="label">Company name</label>
                <input wire:model="name" class="input">
                @error('name') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="label">Primary colour</label>
                    <input type="color" wire:model="themePrimary" class="h-10 w-full rounded-md border border-slate-300">
                    @error('themePrimary') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Sidebar colour</label>
                    <input type="color" wire:model="themeAccent" class="h-10 w-full rounded-md border border-slate-300">
                    @error('themeAccent') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>
            <div>
                <label class="label">Logo (max 1 MB)</label>
                <input type="file" wire:model="logo" accept="image/*" class="w-full text-sm">
                @error('logo') <p class="error">{{ $message }}</p> @enderror
            </div>
            <button class="btn-primary">Save</button>
        </form>
    </div>
</div>
