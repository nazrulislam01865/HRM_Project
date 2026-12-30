<div>
    <x-page-header :title="$title" :subtitle="$subtitle" :crumbs="[$section, 'Setup', $title]">
        @can($branch.'.create')<button type="button" wire:click="open" class="btn-primary">+ Add</button>@endcan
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
                            @can($branch.'.update')<button type="button" wire:click="open({{ $row->id }})" class="btn">Edit</button>@endcan
                            @can($branch.'.delete')<button type="button" wire:click="delete({{ $row->id }})" wire:confirm="Delete this? This cannot be undone." class="btn">Delete</button>@endcan
                        </td>
                    </tr>
                @empty
                    <tr><td class="td text-center text-slate-500" colspan="{{ count($columns) + 1 }}">Nothing here yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('livewire.leave.setup-modal')
</div>
