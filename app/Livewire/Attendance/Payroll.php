<?php

namespace App\Livewire\Attendance;

use App\Services\ApprovalRouting;
use App\Services\Attendance\Closing;
use App\Services\Attendance\Periods;
use App\Services\ProcessRequests;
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

    /** Ask for the approval that opens the export. */
    #[RequiresPermission('payroll_handoff.update')]
    public function submit(Closing $closing): void
    {
        [$company, $start] = [auth()->user()->company_id, $this->start()];
        abort_unless(app(Periods::class)->isClosed($company, $start), 409, 'Close the month first.');
        $request = app(ProcessRequests::class)->submit('payroll', 'Payroll handoff of '.$start->format('F Y'), null, ['note' => $closing->payroll($company, $start)->count().' adjustment row(s)'], $closing->handoffKey($company, $start));
        session()->flash('status', $request->status === 'approved' ? 'Ready to export.' : 'Sent for approval. The export opens once it is approved.');
    }

    private function mayExport(Closing $closing): bool
    {
        [$company, $start] = [auth()->user()->company_id, $this->start()];

        return ! app(ApprovalRouting::class)->required($company, 'payroll') || app(ProcessRequests::class)->isApproved('payroll', $closing->handoffKey($company, $start));
    }

    #[RequiresPermission('payroll_handoff.export')]
    public function export(Closing $closing): StreamedResponse
    {
        [$company, $start] = [auth()->user()->company_id, $this->start()];
        abort_unless(app(Periods::class)->isClosed($company, $start), 409, 'Close the month first.');
        abort_unless($this->mayExport($closing), 409, 'The handoff has to be approved first.');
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
            'mayExport' => $this->mayExport($closing), 'asked' => app(ProcessRequests::class)->waiting('payroll', $closing->handoffKey($company, $start)),
            'closed' => app(Periods::class)->isClosed($company, $start), 'exported' => $closing->isExported($company, $start)]);
    }
}
