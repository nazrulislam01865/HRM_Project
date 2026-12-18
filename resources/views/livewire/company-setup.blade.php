<div>
    <x-page-header title="Company settings" subtitle="Company name, logo and theme. The theme applies to your company's users only." :crumbs="['Reporting & Admin', 'Company settings']" />

    @if (session('status'))
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    @cannot('company.update')
        <div class="mb-4 rounded-md border border-slate-200 bg-slate-50 px-4 py-2 text-sm text-slate-600">You can view these settings. Only a Super Admin can change them.</div>
    @endcannot

    <div class="card mb-5 w-full">
        <h3 class="mb-3 font-semibold">Logo</h3>
        @can('company.update')
        <x-photo-upload wire-model="logo" label="logo" size="h-20 w-20" max-size-mb="1"
            :current-url="$logoPath ? asset('storage/'.$logoPath) : null"
            hint="Square image, up to 1 MB."
            auto-save-method="saveLogo"
            :remove-method="$logoPath ? 'removeLogo' : null" />
        @else
            @if ($logoPath)<img src="{{ asset('storage/'.$logoPath) }}" alt="Company logo" class="h-20 w-20 rounded-lg object-cover ring-1 ring-slate-200">@else<p class="text-sm text-slate-500">No logo yet.</p>@endif
        @endcan
    </div>

    <div class="card w-full">
        <form wire:submit="save" class="space-y-4">
            <fieldset class="min-w-0 space-y-4" @cannot('company.update') disabled @endcannot>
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
            @can('company.update')<button class="btn-primary">Save</button>@endcan
            </fieldset>
        </form>
    </div>
</div>
