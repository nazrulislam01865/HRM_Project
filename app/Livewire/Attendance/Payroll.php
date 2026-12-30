<?php

namespace App\Livewire\Attendance;

use App\Services\Attendance\Closing;
use App\Services\Attendance\Periods;
use App\Support\Csv;
use App\Support\RequiresPermission;
use Carbon\Carbon;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** LA-24: the adjustment days of a closed month, as a file for payroll. */
class Payroll extends Component
{
    use PicksMonth;

    private function usualMonth(): Carbon
    {
        return today()->startOfMonth()->subMonth();
    }

    #[RequiresPermission('payroll_handoff.export')]
    public function export(Closing $closing): StreamedResponse
    {
        [$company, $start] = [auth()->user()->company_id, $this->start()];
        abort_unless(app(Periods::class)->isClosed($company, $start), 409, 'Close the month first.');
        $rows = $closing->payroll($company, $start);
        $closing->exported($company, $start, $rows->count(), auth()->user());

        return Csv::download('payroll-'.$start->format('Y-m'), ['Employee ID', 'Employee', 'Period', 'Adjustment days', 'Type', 'Reference'],
            $rows->map(fn ($r) => [$r['employee']->employee_code, $r['employee']->display_name, $start->format('Y-m'), $r['days'], $r['type'], $r['reference']]));
    }

    public function render()
    {
        $closing = app(Closing::class);
        [$company, $start] = [auth()->user()->company_id, $this->start()];

        return view('livewire.attendance.payroll', ['start' => $start, 'rows' => $closing->payroll($company, $start),
            'closed' => app(Periods::class)->isClosed($company, $start), 'exported' => $closing->isExported($company, $start)]);
    }
}
