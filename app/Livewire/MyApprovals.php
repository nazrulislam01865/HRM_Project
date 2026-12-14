<?php

namespace App\Livewire;

use Livewire\Component;

class MyApprovals extends Component
{
    public function render()
    {
        // Approval sources (leave, WFH, profile changes) are not built yet, so the queue is empty.
        return view('livewire.my-approvals', ['approvals' => collect()]);
    }
}
