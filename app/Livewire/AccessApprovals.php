<?php

namespace App\Livewire;

use App\Models\RoleChange;
use App\Models\UserRole;
use App\Services\AccessApprovals as Approvals;
use App\Support\Access;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Super Admin queue: role requests and role permission changes waiting for a decision, plus recent decisions. */
class AccessApprovals extends Component
{
    #[Url(except: 'requests')]
    public string $tab = 'requests';

    /** @var array<string, string> note per item, keyed "r5" or "c3" */
    public array $notes = [];

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['requests', 'changes', 'history'], true) ? $tab : 'requests';
    }

    public function decideRequest(int $id, bool $approve, Approvals $approvals): void
    {
        $item = UserRole::with('role', 'user')->findOrFail($id);
        $note = trim($this->notes['r'.$id] ?? '');
        if (! $approve && $note === '') {
            $this->addError('notes.r'.$id, 'Say why, so the requester knows.');

            return;
        }
        $approvals->decide($item, auth()->user(), $approve, $note ?: null);
        unset($this->notes['r'.$id]);
        $item->refresh();
        session()->flash($item->status === 'rejected' && $approve ? 'error' : 'status', match (true) {
            $item->status === 'rejected' && $approve => 'Not applied: '.$item->decision_note,
            $approve => $item->role->name.' approved for '.$item->user->name.'.',
            default => 'Request rejected.',
        });
    }

    public function decideChange(int $id, bool $approve, Approvals $approvals): void
    {
        $item = RoleChange::with('role')->findOrFail($id);
        $note = trim($this->notes['c'.$id] ?? '');
        if (! $approve && $note === '') {
            $this->addError('notes.c'.$id, 'Say why, so the requester knows.');

            return;
        }
        $approvals->decideChange($item, auth()->user(), $approve, $note ?: null);
        unset($this->notes['c'.$id]);
        session()->flash('status', $approve ? 'Change applied to '.$item->role->name.'.' : 'Change rejected.');
    }

    public function render()
    {
        $requests = UserRole::with('role', 'user', 'requester')->where('status', 'pending')->oldest()->get();
        $changes = RoleChange::with('role', 'requester')->where('status', 'pending')->oldest()->get();
        $history = $this->tab === 'history'
            ? UserRole::with('role', 'user', 'requester', 'decider')->whereNotIn('status', ['pending'])->latest('updated_at')->limit(30)->get()
                ->map(fn ($a) => ['when' => $a->updated_at, 'what' => $a->role?->name.' for '.$a->user?->name, 'kind' => UserRole::KINDS[$a->kind], 'status' => UserRole::STATUSES[$a->status], 'by' => $a->decider?->name, 'flag' => $a->compensating])
                ->merge(RoleChange::with('role', 'decider')->where('status', '!=', 'pending')->latest('updated_at')->limit(30)->get()
                    ->map(fn ($c) => ['when' => $c->updated_at, 'what' => 'Permissions of '.$c->role?->name, 'kind' => 'Role change', 'status' => ucfirst($c->status), 'by' => $c->decider?->name, 'flag' => $c->compensating]))
                ->sortByDesc('when')->take(40)->values()
            : collect();

        return view('livewire.access-approvals', [
            'requests' => $requests,
            'changes' => $changes,
            'history' => $history,
            'labels' => config('access.actions'),
            'branches' => Access::branches(),
            'scopeLabels' => config('access.scopes'),
        ]);
    }
}
