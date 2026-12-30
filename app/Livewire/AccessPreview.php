<?php

namespace App\Livewire;

use App\Models\Employee;
use App\Models\User;
use App\Services\ApprovalRouting;
use App\Support\Access;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Look at the system through someone's access: what they can open and do, whose data they reach, and which fields they see. Read only. */
class AccessPreview extends Component
{
    #[Url(as: 'user')]
    public ?int $userId = null;

    #[Url(as: 'employee')]
    public ?int $employeeId = null;

    public const FIELD_GROUPS = ['identity' => 'NID / passport', 'contact' => 'Personal contact and address', 'employment' => 'Employment and background', 'emergency' => 'Emergency contact',
        'documents' => 'Uploaded documents', 'signed_docs' => 'Signed HR documents', 'medical' => 'Medical evidence'];

    /** @return array<int, array{label: string, rows: array<int, array>}> */
    private function modules(User $user): array
    {
        $labels = config('access.actions');
        $people = Employee::count();
        $modules = [];
        foreach (config('access.modules') as $module) {
            $rows = [];
            foreach ($module['branches'] as $key => $branch) {
                $actions = array_filter($branch['actions'], fn ($a) => $user->hasPermission("$key.$a"));
                if (! $actions) {
                    continue;
                }
                $scoped = $branch['scoped'] ?? false;
                $rows[] = ['label' => $branch['label'], 'actions' => array_map(fn ($a) => $labels[$a] ?? $a, $actions),
                    'scope' => $scoped ? config('access.scopes')[$user->scopeFor($key)] : null,
                    'reach' => $scoped ? Access::limit(Employee::query(), $user, $key)->count().' of '.$people : null];
            }
            if ($rows) {
                $modules[] = ['label' => $module['label'], 'rows' => $rows];
            }
        }

        return $modules;
    }

    public function render()
    {
        $user = $this->userId ? User::where('company_id', auth()->user()->company_id)->find($this->userId) : null;
        $employee = $user && $this->employeeId ? Employee::find($this->employeeId) : null;
        $own = $user ? Employee::where('user_id', $user->id)->first() : null;
        $routing = app(ApprovalRouting::class);

        return view('livewire.access-preview', [
            'users' => User::where('company_id', auth()->user()->company_id)->orderBy('name')->get(['id', 'name', 'email']),
            'people' => Employee::orderBy('display_name')->get(['id', 'display_name', 'employee_code']),
            'user' => $user,
            'roles' => $user?->activeRoles() ?? collect(),
            'modules' => $user ? $this->modules($user) : [],
            'employee' => $employee,
            'opens' => $employee && $user->can('view', $employee),
            'fields' => $employee ? collect(self::FIELD_GROUPS)->map(fn ($label, $group) => ['label' => $label,
                'sees' => $group === 'signed_docs' ? Access::seesHrDocuments($user, $employee) : Access::seesFields($user, $employee, $group)]) : collect(),
            'approvers' => $own ? collect(config('approvals.workflows'))->filter(fn ($def) => $def['own'] ?? false)
                ->map(fn ($def, $key) => ['label' => $def['label'], 'steps' => $routing->preview($own, $key, $routing->steps($own, $key))]) : collect(),
        ]);
    }
}
