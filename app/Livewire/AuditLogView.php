<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Support\RequiresPermission;
use Livewire\Attributes\Url;
use Livewire\Component;

class AuditLogView extends Component
{
    #[Url(except: '')]
    public string $search = '';

    public string $event = '';

    public string $from = '';

    public string $to = '';

    private function query()
    {
        return AuditLog::query()->latest('created_at')->latest('id')
            ->when($this->event, fn ($q) => $q->where('event', $this->event))
            ->when($this->from, fn ($q) => $q->whereDate('created_at', '>=', $this->from))
            ->when($this->to, fn ($q) => $q->whereDate('created_at', '<=', $this->to))
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                ->where('actor_name', 'ilike', "%{$this->search}%")
                ->orWhere('record_label', 'ilike', "%{$this->search}%")));
    }

    public static function summarize(?array $changes): string
    {
        if (! $changes) {
            return '—';
        }

        return collect($changes)->map(function ($v, $k) {
            if (is_array($v) && array_key_exists('from', $v) && array_key_exists('to', $v)) {
                return $k.': '.($v['from'] ?: '—').' → '.($v['to'] ?: '—');
            }

            if (is_array($v) && ! array_is_list($v)) {
                return $k.': '.self::summarize($v);
            }

            return $k.': '.(is_array($v) ? (count($v) ? implode(', ', $v) : '—') : $v);
        })->implode('; ');
    }

    #[RequiresPermission('audit.export')]
    public function export()
    {
        $rows = $this->query()->limit(5000)->get();
        AuditLog::record('Audit log exported', 'AuditLog', $rows->count().' rows');

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['When', 'Actor', 'Event', 'Record', 'Change', 'IP']);
            foreach ($rows as $r) {
                fputcsv($out, [$r->created_at->format('Y-m-d H:i:s'), $r->actor_name, $r->event, trim($r->record_type.' '.$r->record_label), self::summarize($r->changes), $r->ip_address]);
            }
            fclose($out);
        }, 'audit-log-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function render()
    {
        return view('livewire.audit-log-view', [
            'logs' => $this->query()->limit(200)->get(),
            'events' => AuditLog::query()->distinct()->orderBy('event')->pluck('event'),
        ]);
    }
}
