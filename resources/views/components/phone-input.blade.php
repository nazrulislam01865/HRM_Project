@props(['wireModel', 'id' => null, 'country' => null, 'countryField' => null, 'required' => false])
{{-- Phone number with an international dialling-code picker.
     The value saved through wire:model is one string in international form, e.g. +8801712345678.
     The dialling code starts from the country the person lives / works in ($country) and follows
     the country field named by $countryField when that is changed, until a code is picked by hand. --}}
@php
    $countries = config('countries');
    $id ??= 'phone-'.str_replace('.', '-', $wireModel);
@endphp
<div x-data="phoneInput({ value: $wire.entangle(@js($wireModel)), country: @js($country), countryField: @js($countryField), codes: @js($countries) })"
     class="flex min-w-0 rounded-md shadow-sm" wire:ignore>
    <label for="{{ $id }}-code" class="sr-only">Country code</label>
    <select id="{{ $id }}-code" x-model="picked" @change="manual = true; sync()"
            class="input w-[7.5rem] shrink-0 rounded-r-none border-r-0 bg-slate-50 pr-6 text-sm" title="Country code">
        <option value="">Code</option>
        @foreach ($countries as $name => $code)
            <option value="{{ $name }}">{{ $name }} (+{{ $code }})</option>
        @endforeach
    </select>
    <span class="flex items-center border border-x-0 border-slate-300 bg-slate-50 px-2 text-sm text-slate-600" x-text="picked ? '+' + codes[picked] : '+'" aria-hidden="true"></span>
    <input id="{{ $id }}" type="tel" inputmode="tel" autocomplete="tel-national" x-model="number" @input="sync()"
           placeholder="Phone number" @if ($required) aria-required="true" @endif
           class="input min-w-0 flex-1 rounded-l-none">
</div>
