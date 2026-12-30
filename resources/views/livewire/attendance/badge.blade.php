<span @class(['badge', 'bg-emerald-100 text-emerald-800' => in_array($status, ['present', 'regularized']), 'bg-blue-100 text-blue-800' => $status === 'working',
    'bg-amber-100 text-amber-800' => in_array($status, ['late', 'early_exit', 'insufficient', 'missing_checkout']), 'bg-red-100 text-red-800' => $status === 'absent',
    'bg-slate-100 text-slate-600' => in_array($status, ['on_leave', 'holiday', 'weekly_off'])])>{{ \App\Models\AttendanceDay::STATUSES[$status] ?? ucfirst($status) }}</span>
