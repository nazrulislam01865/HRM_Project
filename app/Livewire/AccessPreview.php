<?php

namespace App\Livewire;

use App\Models\Employee;
use App\Models\User;
use App\Support\AccessReport;
use Livewire\Attributes\Url;
use Livewire\Component;

/** What someone may do, for a chosen employee: every action with its scope and the role it comes from. Read only. */
class AccessPreview extends Component
{
    #[Url(as: 'user')]
    public ?int $asUser = null;

    #[Url(as: 'employee')]
    public ?int $target = null;

    #[Url(except: '')]
    public string $module = '';

    public string $search = '';

    public function render()
    {
        $company = auth()->user()->company_id;
        $user = $this->asUser ? User::where('company_id', $company)->find($this->asUser) : null;
        $report = $user ? AccessReport::of($user, $this->target ? Employee::find($this->target) : null) : null;

        return view('livewire.access-preview', [
            'people' => User::where('company_id', $company)->orderBy('name')->pluck('name', 'id'),
            'employees' => Employee::orderBy('display_name')->pluck('display_name', 'id'),
            'modules' => array_keys(config('access_catalog')), 'user' => $user, 'roles' => $user?->activeRoles()->pluck('name') ?? collect(),
            'report' => $report, 'actions' => $report?->actions($this->module, trim($this->search)) ?? [],
        ]);
    }
}
