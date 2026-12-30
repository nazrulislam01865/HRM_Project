<?php

namespace App\Livewire\Attendance;

use App\Services\Attendance\RequestFlow;
use App\Services\Attendance\WfhRequests;

class WfhQueue extends RequestQueue
{
    protected function workflow(): string
    {
        return 'wfh_requests';
    }

    protected function service(): RequestFlow
    {
        return app(WfhRequests::class);
    }

    protected function title(): string
    {
        return 'Work from home requests';
    }
}
