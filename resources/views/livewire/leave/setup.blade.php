<div>
    <x-page-header :title="$title" :subtitle="$subtitle" :crumbs="['Leave', 'Setup', $title]">
        @can('leave_setup.create')<button type="button" wire:click="open" class="btn-primary">+ Add</button>@endcan
    </x-page-header>
    @include('livewire.leave.flash')
    @if ($extra) @include($extra[0], $extra[1]) @endif

    <div class="card overflow-x-auto p-0">
        <table class="w-full text-sm">
            <thead class="bg-slate-50"><tr>
                @foreach ($columns as $heading => $value)<th class="th">{{ $heading }}</th>@endforeach
                <th class="th text-right">Actions</th>
            </tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $row)
                    <tr wire:key="row-{{ $row->id }}">
                        @foreach ($columns as $value)<td class="td">{{ $value($row) }}</td>@endforeach
                        <td class="td text-right whitespace-nowrap">
                            @can('leave_setup.update')<button type="button" wire:click="open({{ $row->id }})" class="btn">Edit</button>@endcan
                            @can('leave_setup.delete')<button type="button" wire:click="delete({{ $row->id }})" wire:confirm="Delete this? This cannot be undone." class="btn">Delete</button>@endcan
                        </td>
                    </tr>
                @empty
                    <tr><td class="td text-center text-slate-500" colspan="{{ count($columns) + 1 }}">Nothing here yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showModal)
        <x-modal :title="($editingId ? 'Edit' : 'Add').' · '.$title" close="close" wire:key="setup-modal">
            <form wire:submit="save" class="max-h-[75dvh] space-y-4 overflow-y-auto px-6 py-5">
                @foreach ($fields as $name => $field)
                    <div wire:key="f-{{ $name }}">
                        @if ($field['type'] === 'check')
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="form.{{ $name }}"> {{ $field['label'] }}</label>
                        @elseif ($field['type'] === 'checks')
                            <span class="label">{{ $field['label'] }}</span>
                            <div class="flex flex-wrap gap-3 text-sm">
                                @foreach ($field['options'] as $value => $label)<label class="flex items-center gap-1"><input type="checkbox" value="{{ $value }}" wire:model="form.{{ $name }}"> {{ $label }}</label>@endforeach
                            </div>
                        @else
                            <label class="label" for="f-{{ $name }}">{{ $field['label'] }}</label>
                            @if ($field['type'] === 'select')
                                <select id="f-{{ $name }}" wire:model="form.{{ $name }}" class="input">
                                    @foreach ($field['options'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                            @else
                                <input id="f-{{ $name }}" type="{{ $field['type'] }}" @if ($field['type'] === 'number') step="0.5" min="0" @endif wire:model="form.{{ $name }}" class="input">
                            @endif
                        @endif
                        @isset($field['hint'])<p class="mt-1 text-xs text-slate-500">{{ $field['hint'] }}</p>@endisset
                        @error("form.$name")<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" wire:click="close" class="btn">Cancel</button>
                    <button type="submit" class="btn-primary">Save</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
