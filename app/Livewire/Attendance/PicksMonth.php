<?php

namespace App\Livewire\Attendance;

use Carbon\Carbon;
use Livewire\Attributes\Url;

/** A page about one month, kept in the address as ?month=2026-12. */
trait PicksMonth
{
    #[Url]
    public string $month = '';

    /** First day of the chosen month. */
    private function start(): Carbon
    {
        $start = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $this->month) ? Carbon::parse($this->month.'-01') : $this->usualMonth();
        $this->month = $start->format('Y-m');

        return $start;
    }

    private function usualMonth(): Carbon
    {
        return today()->startOfMonth();
    }
}
