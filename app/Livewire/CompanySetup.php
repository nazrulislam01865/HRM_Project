<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Support\RequiresPermission;
use Illuminate\Support\Facades\Storage;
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

    public ?string $logoPath = null;

    public function mount(): void
    {
        $company = auth()->user()->company;
        $this->name = $company->name;
        $this->themePrimary = $company->theme_primary;
        $this->themeAccent = $company->theme_accent;
        $this->logoPath = $company->logo_path;
    }

    /** The logo uploads and is stored immediately, ahead of the rest of the form. */
    #[RequiresPermission('company.update')]
    public function saveLogo(): void
    {
        $this->validate(['logo' => 'required|image|max:1024']);

        $company = auth()->user()->company;
        if ($company->logo_path) {
            Storage::disk('public')->delete($company->logo_path);
        }
        $company->update(['logo_path' => $this->logo->store('logos', 'public')]);
        $this->logoPath = $company->logo_path;
        $this->reset('logo');
        $this->dispatch('logo-changed', url: asset('storage/'.$company->logo_path));
        session()->flash('status', 'Logo updated.');
    }

    #[RequiresPermission('company.update')]
    public function removeLogo(): void
    {
        $company = auth()->user()->company;
        if ($company->logo_path) {
            Storage::disk('public')->delete($company->logo_path);
            $company->update(['logo_path' => null]);
        }
        $this->logoPath = null;
        $this->dispatch('logo-changed', url: null);
        session()->flash('status', 'Logo removed.');
    }

    #[RequiresPermission('company.update')]
    public function save()
    {
        $this->validate([
            'name' => 'required|string|max:150',
            'themePrimary' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'themeAccent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $company = auth()->user()->company;
        $data = [
            'name' => trim($this->name),
            'theme_primary' => $this->themePrimary,
            'theme_accent' => $this->themeAccent,
        ];
        $company->fill($data);
        $changed = collect($company->getDirty())->map(fn ($v, $k) => ['from' => $company->getOriginal($k), 'to' => $v])->all();
        $company->save();
        AuditLog::record('Company settings updated', 'Company', $company->name, $changed);

        // Reload so the layout picks up the new theme.
        return $this->redirectRoute('company', navigate: false);
    }

    public function render()
    {
        return view('livewire.company-setup');
    }
}
