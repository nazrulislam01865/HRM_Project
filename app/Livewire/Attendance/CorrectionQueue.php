<?php

namespace App\Livewire\Attendance;

use App\Services\Attendance\Corrections;
use App\Services\Attendance\RequestFlow;

/** LA-20: original and proposed times side by side. */
class CorrectionQueue extends RequestQueue
{
    protected function workflow(): string
    {
        return 'attendance_corrections';
    }

    protected function service(): RequestFlow
    {
        return app(Corrections::class);
    }

    protected function title(): string
    {
        return 'Attendance corrections';
    }
}
