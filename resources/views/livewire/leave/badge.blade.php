<span @class(['badge', 'bg-amber-100 text-amber-800' => in_array($status, ['pending', 'cancel_pending']), 'bg-emerald-100 text-emerald-800' => $status === 'approved',
    'bg-red-100 text-red-800' => $status === 'rejected', 'bg-slate-100 text-slate-600' => in_array($status, ['withdrawn', 'cancelled'])])>{{ \App\Models\LeaveRequest::STATUSES[$status] ?? ucfirst($status) }}</span>
