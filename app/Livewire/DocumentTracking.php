<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Services\DocumentService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Who has which document, what is still waiting, what is overdue; reminders and follow-up. */
class DocumentTracking extends Component
{
    use WithPagination;

    #[Url(except: 'all')]
    public string $tab = 'all';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $department = '';

    #[Url(except: 'all')]
    public string $period = 'all';

    #[Url(except: '')]
    public string $status = '';

    /** Limit to one employee (by record id, so two people with the same name never mix). */
    #[Url(except: 0)]
    public int $employee = 0;

    #[Url(except: '')]
    public string $from = '';

    public bool $grouped = true;

    /** @var array<int, int> employees whose documents are shown */
    public array $expanded = [];

    public bool $allExpanded = false;

    /** Assignments whose employee ↔ HR conversation is open under the row. */
    public array $threads = [];

    public function toggleThread(int $id): void
    {
        $this->threads = in_array($id, $this->threads, true)
            ? array_values(array_diff($this->threads, [$id]))
            : [...$this->threads, $id];
    }

    public function mount(): void
    {
        if (! in_array($this->tab, ['all', 'pending', 'responses', 'replied', 'completed', 'overdue', 'drafts'], true)) {
            $this->tab = 'all';
        }
        if ($this->employee) {
            $this->expanded = [$this->employee];
        }
    }

    public function clearEmployee(): void
    {
        $this->employee = 0;
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'department', 'period', 'status', 'grouped'], true)) {
            $this->resetPage();
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab;
        $this->status = '';
        $this->resetPage();
    }

    public function toggle(int $employeeId): void
    {
        $this->expanded = in_array($employeeId, $this->expanded, true)
            ? array_values(array_diff($this->expanded, [$employeeId]))
            : [...$this->expanded, $employeeId];
    }

    public function expandAll(): void
    {
        $this->allExpanded = true;
        $this->expanded = [];
    }

    public function collapseAll(): void
    {
        $this->allExpanded = false;
        $this->expanded = [];
    }

    /** Narrow a query to one tracking state. */
    public static function applyState(Builder $query, string $state): Builder
    {
        $today = now()->toDateString();

        return match ($state) {
            'completed' => $query->where('status', 'sent')->whereNotNull('accepted_at'),
            'overdue' => $query->where('status', 'sent')->whereNull('accepted_at')->whereNull('declined_at')->whereNotNull('due_at')->where('due_at', '<', $today),
            'pending' => $query->where('status', 'sent')->whereNull('accepted_at')->whereNull('declined_at')->where(fn ($q) => $q->whereNull('due_at')->orWhere('due_at', '>=', $today)),
            'drafts' => $query->whereIn('status', ['draft', 'revoked', 'scheduled']),
            // Waiting on the employee: reminders go only here (a clarification waits on HR, not them).
            'waiting' => $query->where('status', 'sent')->whereNull('accepted_at')->whereNull('declined_at'),
            'responses' => $query->where('status', 'sent')->whereNull('accepted_at')->whereNotNull('declined_at'),
            // HR answered a question or decline (reply, revision or withdrawal), whatever happened next.
            'replied' => $query->whereIn('status', ['sent', 'revoked'])->whereNull('declined_at')
                ->whereHas('messages', fn ($m) => $m->where('author', 'hr')),
            default => $query->where('status', 'sent'),
        };
    }

    /** Assignments of the employees this user reaches (a Line Manager sees only their team). */
    private function docs(): Builder
    {
        // Archived employees' documents stay on their profile, not in day-to-day tracking.
        $query = EmployeeDocument::query()->whereIn('employee_id', Employee::query()->select('employees.id'));
        if (auth()->user()->scopeFor('tracking') !== 'all') {
            $query->whereHas('employee', fn ($e) => \App\Support\Access::limit($e, auth()->user(), 'tracking'));
        }

        return $query;
    }

    private function filtered(): Builder
    {
        $query = $this->docs();
        self::applyState($query, $this->tab);
        if ($this->status !== '') {
            self::applyState($query, $this->status);
        }

        $since = match ($this->period) {
            '7' => now()->subDays(7), '30' => now()->subDays(30), 'quarter' => now()->firstOfQuarter(), 'year' => now()->startOfYear(),
            default => null,
        };
        $query->when($since, fn ($q) => $q->where('assigned_at', '>=', $since));
        $query->when($this->employee > 0, fn ($q) => $q->where('employee_id', $this->employee));
        $query->when($this->department !== '', fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $this->department)));

        $term = mb_strtolower(trim($this->search));
        $query->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
            ->whereRaw('lower(title) like ?', ["%{$term}%"])
            ->orWhereHas('employee', fn ($e) => $e->whereRaw('lower(display_name) like ?', ["%{$term}%"])
                ->orWhereRaw('lower(employee_code) like ?', ["%{$term}%"])
                ->orWhereHas('department', fn ($d) => $d->whereRaw('lower(name) like ?', ["%{$term}%"])))));

        return $query;
    }

    #[\App\Support\RequiresPermission('tracking.update')]
    public function remind(int $id): void
    {
        $assignment = $this->docs()->with('employee')->where('status', 'sent')->whereNull('accepted_at')->whereNull('declined_at')->findOrFail($id);
        $sent = app(DocumentService::class)->remind($assignment);
        session()->flash('status', $sent ? "Reminder sent to {$assignment->employee->display_name}." : 'The reminder was added to their notifications, but the email could not be sent. Check the mail settings.');
    }

    #[\App\Support\RequiresPermission('tracking.update')]
    public function remindEmployee(int $employeeId): void
    {
        $this->sendReminders($this->docs()->with('employee')->where('employee_id', $employeeId));
    }

    #[\App\Support\RequiresPermission('tracking.update')]
    public function bulkRemind(): void
    {
        $this->sendReminders($this->filtered()->with('employee'));
    }

    private function sendReminders(Builder $query): void
    {
        $rows = self::applyState($query, 'waiting')->get();
        $service = app(DocumentService::class);
        $mailed = $rows->filter(fn ($row) => $service->remind($row))->count();
        session()->flash('status', $rows->isEmpty()
            ? 'Nothing is waiting for a signature here.'
            : "Sent {$rows->count()} ".str('reminder')->plural($rows->count()).", {$mailed} by email.");
    }

    #[\App\Support\RequiresPermission('tracking.update')]
    public function extend(int $id): void
    {
        $assignment = $this->docs()->where('status', 'sent')->whereNull('accepted_at')->findOrFail($id);
        $base = $assignment->due_at && $assignment->due_at->isFuture() ? $assignment->due_at : now();
        $assignment->update(['due_at' => $base->copy()->addDays(7), 'reminded_at' => null]);
        AuditLog::record('Document deadline extended', 'Employee', $assignment->title, ['due' => $assignment->due_at->toDateString()]);
        session()->flash('status', "Deadline extended to {$assignment->due_at->format('j M Y')}.");
    }

    /** Take an unsigned assignment back to draft: the employee stops seeing it, and HR can send it again later. */
    #[\App\Support\RequiresPermission('tracking.update')]
    public function moveToDraft(int $id): void
    {
        $assignment = $this->docs()->where('status', 'sent')->whereNull('accepted_at')->whereNull('declined_at')->findOrFail($id);
        $assignment->update(['status' => 'draft']);
        app(DocumentService::class)->notifyTakenBack($assignment, false);
        AuditLog::record('Document moved to draft', 'Employee', $assignment->title);
        session()->flash('status', "“{$assignment->title}” is back in Drafts. The employee no longer sees it.");
        $this->tab = 'drafts';
    }

    #[\App\Support\RequiresPermission('tracking.update')]
    public function revoke(int $id): void
    {
        $assignment = $this->docs()->where('status', 'sent')->whereNull('accepted_at')->findOrFail($id);
        $assignment->update(['status' => 'revoked']);
        app(DocumentService::class)->notifyTakenBack($assignment, true);
        AuditLog::record('Document revoked', 'Employee', $assignment->title);
        session()->flash('status', "“{$assignment->title}” was revoked. The employee was told and no longer sees it.");
    }

    #[\App\Support\RequiresPermission('tracking.delete')]
    public function deleteDraft(int $id): void
    {
        $this->docs()->whereIn('status', ['draft', 'revoked', 'scheduled'])->findOrFail($id)->delete();
        session()->flash('status', 'Removed.');
    }

    #[\App\Support\RequiresPermission('tracking.export')]
    public function export()
    {
        $rows = $this->filtered()->with(['employee.department', 'employee.position'])->orderBy('assigned_at')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Employee ID', 'Employee', 'Department', 'Position', 'Document', 'Version', 'Assigned on', 'Due date', 'Status', 'Signed by', 'Signed on']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->employee?->employee_code, $row->employee?->display_name, $row->employee?->department?->name, $row->employee?->position?->name,
                    $row->title, $row->version, $row->assigned_at?->format('Y-m-d'), $row->due_at?->format('Y-m-d'), $row->stateLabel(),
                    $row->signature_name, $row->accepted_at?->format('Y-m-d H:i'),
                ]);
            }
            fclose($out);
        }, 'document-assignments-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function render()
    {
        $base = fn () => $this->docs();
        $counts = [
            'all' => self::applyState($base(), 'all')->count(),
            'pending' => self::applyState($base(), 'pending')->count(),
            'completed' => self::applyState($base(), 'completed')->count(),
            'overdue' => self::applyState($base(), 'overdue')->count(),
            'responses' => self::applyState($base(), 'responses')->count(),
            'replied' => self::applyState($base(), 'replied')->count(),
            'drafts' => self::applyState($base(), 'drafts')->count(),
        ];

        $groups = null;
        $rows = null;
        if ($this->grouped) {
            $employeeIds = $this->filtered()->select('employee_id');
            $groups = Employee::with(['position', 'department'])->whereIn('id', $employeeIds)->orderBy('display_name')->paginate(10);
            $docs = $this->filtered()->with('messages.user')->whereIn('employee_id', $groups->pluck('id'))->orderByDesc('assigned_at')->get()->groupBy('employee_id');
            $groups->getCollection()->each(fn ($e) => $e->setRelation('trackedDocuments', $docs->get($e->id, collect())));
        } else {
            $rows = $this->filtered()->with(['employee.position', 'employee.department', 'messages.user'])->orderByDesc('assigned_at')->paginate(15);
        }

        return view('livewire.document-tracking', [
            'counts' => $counts,
            'quarter' => self::applyState($base(), 'all')->where('assigned_at', '>=', now()->firstOfQuarter())->count(),
            'groups' => $groups,
            'filteredCount' => $this->filtered()->count(),
            'rows' => $rows,
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'focus' => $this->employee ? Employee::find($this->employee) : null,
            'back' => \App\Support\BackLink::for($this->from),
        ]);
    }
}
