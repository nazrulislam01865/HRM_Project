<?php

namespace App\Livewire\Leave;

use App\Models\Employee;
use App\Models\Holiday;

/** LA-02: holidays. Only published ones are left out of leave and of the approval clock. */
class Holidays extends SetupPage
{
    protected function model(): string
    {
        return Holiday::class;
    }

    protected function title(): string
    {
        return 'Holiday calendar';
    }

    protected function subtitle(): string
    {
        return 'Keep a holiday as a draft until it is confirmed.';
    }

    protected function fields(): array
    {
        return [
            'name' => ['label' => 'Name', 'type' => 'text', 'rules' => ['required', 'string', 'max:100']],
            'date' => ['label' => 'Date', 'type' => 'date', 'rules' => ['required', 'date']],
            'type' => ['label' => 'Type', 'type' => 'select', 'default' => 'public', 'options' => ['public' => 'Public', 'festival' => 'Festival', 'company' => 'Company'], 'rules' => ['required', 'in:public,festival,company']],
            'country' => ['label' => 'Country', 'type' => 'select', 'options' => ['' => 'All countries'] + array_combine(Employee::COUNTRIES, Employee::COUNTRIES), 'rules' => ['nullable', 'string']],
            'city' => ['label' => 'City', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:100'], 'hint' => 'Empty: every city.'],
            'is_published' => ['label' => 'Published', 'type' => 'check', 'rules' => ['boolean']],
        ];
    }

    protected function rows()
    {
        return Holiday::orderByDesc('date')->get();
    }

    protected function columns(): array
    {
        return ['Date' => fn ($r) => $r->date->format('D d M Y'), 'Name' => fn ($r) => $r->name, 'Type' => fn ($r) => ucfirst($r->type),
            'Where' => fn ($r) => implode(', ', array_filter([$r->city, $r->country])) ?: 'Everywhere', 'Status' => fn ($r) => $r->is_published ? 'Published' : 'Draft'];
    }
}
