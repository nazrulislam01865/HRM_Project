@props(['employee', 'size' => 'h-9 w-9'])
@if ($employee->photo_path)
    <img src="{{ route('employees.photo', $employee) }}" alt="" loading="lazy" class="{{ $size }} shrink-0 rounded-full object-cover ring-1 ring-slate-200">
@else
    <span class="{{ $size }} flex shrink-0 items-center justify-center rounded-full bg-blue-50 text-xs font-semibold text-blue-700 ring-1 ring-blue-100" aria-hidden="true">{{ strtoupper(mb_substr($employee->first_name ?: $employee->display_name, 0, 1).mb_substr((string) $employee->last_name, 0, 1)) }}</span>
@endif
