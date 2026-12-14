<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithFileUploads;

class CompanySetup extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $themePrimary = '#2563eb';

    public string $themeAccent = '#0f172a';

    public $logo = null;

    public bool $saved = false;

    public function mount(): void
    {
        $company = auth()->user()->company;
        $this->name = $company->name;
        $this->themePrimary = $company->theme_primary;
        $this->themeAccent = $company->theme_accent;
    }

    public function save()
    {
        $this->validate([
            'name' => 'required|string|max:150',
            'themePrimary' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'themeAccent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => 'nullable|image|max:1024',
        ]);

        $company = auth()->user()->company;
        $data = [
            'name' => trim($this->name),
            'theme_primary' => $this->themePrimary,
            'theme_accent' => $this->themeAccent,
        ];
        if ($this->logo) {
            $data['logo_path'] = $this->logo->store('logos', 'public');
        }
        $company->fill($data);
        $changed = collect($company->getDirty())->map(fn ($v, $k) => ['from' => $company->getOriginal($k), 'to' => $v])->all();
        $company->save();
        \App\Models\AuditLog::record('Company settings updated', 'Company', $company->name, $changed);

        // Reload so the layout picks up the new theme.
        return $this->redirectRoute('company', navigate: false);
    }

    public function render()
    {
        return view('livewire.company-setup');
    }
}
