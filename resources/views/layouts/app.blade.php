<!DOCTYPE html>
<html lang="{{ \App\Support\Ui::htmlLang() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/css/translation-admin.css'])
    @auth
        <link rel="stylesheet" href="{{ route('theme', ['v' => auth()->user()->company?->updated_at?->timestamp]) }}">
    @endauth
</head>
<body class="min-h-screen bg-slate-100 font-sans text-slate-800">
{{-- Which account this page was opened for; resources/js/session-guard.js warns open tabs when it changes. --}}
<span id="auth-user" data-id="{{ auth()->id() ?? '' }}" hidden></span>
@guest
    <main class="p-4">{{ $slot }}</main>
@endguest

@auth
    @php
        $user = auth()->user();
        $company = $user->company;
        \App\Support\NotificationSync::reconcile($user);
        $unread = $user->unreadNotifications()->count();
        // Items waiting for this person's decision, shown as a badge on My approvals.
        $waitingApprovals = app(\App\Services\ApprovalRouting::class)->waitingFor($user)->count()
            + ($user->isSuperAdmin() ? \App\Models\UserRole::where('status', 'pending')->where('requested_by', '!=', $user->id)->where('user_id', '!=', $user->id)->count()
                + \App\Models\RoleChange::where('status', 'pending')->where('requested_by', '!=', $user->id)->count() : 0);
        // Sidebar state lives in plain cookies so the first paint already matches it (no jump on page change).
        $navCollapsed = ($_COOKIE['nav_collapsed'] ?? '') === '1';
        $myEmployee = \App\Models\Employee::where('user_id', $user->id)->first();
        // People who report to this user: as Line Manager they get a "My team" item.
        $teamSize = \App\Support\Access::circle($user, 'team')->count();
        $icons = [
            'home' => 'M2.25 12l8.954-8.955a1.126 1.126 0 011.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25',
            'users' => 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z',
            'data' => 'M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125',
            'shield' => 'M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z',
        ];
        $groups = [
            ['label' => 'Workspace', 'icon' => 'home', 'items' => [
                ['Role dashboard', 'dashboard', ''],
                ['My approvals', 'approvals', ''],
                ['My requests', 'my-requests', ''],
                ['Notifications', 'notifications', ''],
                ['My profile', 'my-profile', ''],
                ['Account and security', 'account', ''],
            ]],
            ['label' => 'Onboarding & Profile', 'icon' => 'users', 'items' => [
                // Each item shows only when the role holds its key (config/access.php). 'self' items are anyone's own
                // records, shown when the user has an employee record. 'params' fills the route, 'tab' the profile tab.
                ['Edit my profile', 'employees.edit', 'self', 'params' => $myEmployee],
                ['My HR documents', 'employees.show', 'selfdocs', 'params' => $myEmployee, 'tab' => 'hrdocs'],
                ['My change requests', 'employees.show', 'self', 'params' => $myEmployee, 'tab' => 'history'],
                ['My team', 'employees', 'team', 'query' => ['circle' => 'team']],
                ['Employee directory', 'employees', 'directory.view', 'also' => ['employees.work']],
                ['Add employee', 'employees.create', 'add_employee.create'],
                ['Profile correction requests', 'profile-changes', 'profile_changes.view'],
                // 'children' renders a sub-menu under the item; extra route names mark it active.
                // A parent with children shows when any child is allowed; it links to the first allowed child.
                ['HR Document Library', 'documents', 'any', null, 'children' => [
                    ['Document templates', 'documents', [], 'templates.view'],
                    ['Create Template', 'documents.create', ['documents.edit'], 'templates.create'],
                    ['Assign Document', 'documents.assign', [], 'assign.create'],
                    ['Tracking', 'documents.tracking', [], 'tracking.view'],
                ]],
            ]],
            ['label' => 'Leave', 'icon' => 'home', 'items' => [
                ['My leave', 'leave.mine', 'my_leave.view'],
                ['Team leave requests', 'leave.requests', 'leave_requests.view'],
                ['Team leave calendar', 'leave.calendar', 'leave_requests.view'],
                ['Leave balances', 'leave.balances', 'leave_balances.view'],
                ['Balance adjustments', 'leave.adjustments', 'balance_adjustments.view'],
                ['Leave types', 'leave.types', 'leave_setup.view', 'Setup'],
                ['Holiday calendar', 'leave.holidays', 'leave_setup.view', 'Setup'],
                ['Work schedules', 'leave.schedules', 'leave_setup.view', 'Setup'],
                ['Leave plans', 'leave.plans', 'leave_setup.view', 'Setup'],
                ['Plan rules', 'leave.plan-rules', 'leave_setup.view', 'Setup'],
                ['Assignment rules', 'leave.assignment', 'leave_setup.view', 'Setup'],
            ]],
            ['label' => 'Attendance', 'icon' => 'users', 'items' => [
                ['Check in and out', 'attendance.today', 'my_attendance.view'],
                ['My attendance history', 'attendance.history', 'my_attendance.view'],
                ['Work from home', 'attendance.wfh', 'my_attendance.view'],
                ['Attendance dashboard', 'attendance.dashboard', 'attendance_records.view'],
                ['Attendance corrections', 'attendance.corrections', 'attendance_corrections.view'],
                ['Work from home requests', 'attendance.wfh-requests', 'wfh_requests.view'],
                ['Violations and adjustments', 'attendance.violations', 'attendance_violations.view', 'Month end'],
                ['Monthly closing', 'attendance.closing', 'attendance_closing.view', 'Month end'],
                ['Payroll handoff', 'attendance.payroll', 'payroll_handoff.view', 'Month end'],
                ['Leave and attendance reports', 'attendance.reports', 'attendance_records.view', 'Month end'],
                ['Import terminal punches', 'attendance.import', 'attendance_imports.view', 'Setup'],
                ['Attendance policies', 'attendance.policies', 'attendance_setup.view', 'Setup'],
                ['Attendance assignment', 'attendance.assignment', 'attendance_setup.view', 'Setup'],
                ['Attendance locations', 'attendance.locations', 'attendance_setup.view', 'Setup'],
                ['Attendance terminals', 'attendance.terminals', 'attendance_setup.view', 'Setup'],
                ['Terminal IDs', 'attendance.terminal-ids', 'attendance_setup.view', 'Setup'],
            ]],
            ['label' => 'Master Data Setup', 'icon' => 'data', 'items' => [
                ['Departments & positions', 'master-data', 'org_structure.view'],
                ['Department heads (HOD)', 'departments', 'org_structure.view'],
                ['Grades master', 'grades', 'grades.view'],
                // A 4th value puts the item under a labelled section inside the group.
                ['Role, grade & reporting', 'role-assignments', 'role_assignments.view', 'Onboarding & profile'],
                ['Reporting lines', 'reporting-lines', 'reporting_lines.view', 'Onboarding & profile'],
                ['Onboarding checklist', 'onboarding', 'onboarding.view', 'Onboarding & profile'],
                ['Document setup', 'document-setup', 'document_setup.view', 'Document'],
                ['Document requirements', 'document-requirements', 'document_requirements.view', 'Document'],
                ['Category / Type', 'document-types', 'document_types.view', 'Document'],
            ]],
            ['label' => 'Approval Workflows', 'icon' => 'shield', 'items' => [
                ['Approval monitoring', 'approval-monitoring', 'approval_monitoring.view'],
                ['Approval workflows', 'approval-rules', 'approval_rules.view'],
                ['Approval delegation', 'delegations', 'delegations.view'],
                ['SLA & escalation', 'sla', 'sla.view'],
            ]],
            ['label' => 'Reporting & Admin', 'icon' => 'shield', 'items' => [
                ['Reports', 'reports', 'reports.view'],
                ['Import preview and results', 'imports', 'imports.create'],
                ['Company settings', 'company', 'company.view'],
                ['User role assignment', 'users', 'users.view'],
                ['Role management', 'roles', 'roles.view', 'also' => ['roles.permissions']],
                ['Access approvals', 'access-approvals', 'access.approve'],
                ['Access preview', 'access-preview', 'roles.view'],
                ['Audit log', 'audit', 'audit.view'],
                ['Sent emails', 'sent-emails', 'sent_emails.view'],
                ['Translations', 'translation-engine.index', 'translations.update'],
            ]],
        ];
    @endphp
    <div x-data="{ collapsed: {{ $navCollapsed ? 'true' : 'false' }}, menu: false, drawer: false }" x-init="$watch('collapsed', v => document.cookie = 'nav_collapsed=' + (v ? 1 : 0) + ';path=/;max-age=31536000;samesite=lax')" class="flex min-h-screen">
        <div x-show="drawer" x-cloak @click="drawer = false" class="fixed inset-0 z-30 bg-black/40 md:hidden"></div>
        <aside :class="drawer && 'max-md:translate-x-0!'" :data-collapsed="collapsed" @if ($navCollapsed) data-collapsed="true" @endif
               class="nav-aside max-md:-translate-x-full fixed inset-y-0 left-0 z-40 flex h-screen w-72 shrink-0 flex-col bg-brand-dark text-slate-300 shadow-xl transition-transform md:sticky md:top-0 md:transition-all">
            <div class="nav-brand flex items-center justify-between gap-2 px-4 py-4">
                <a href="{{ route('dashboard') }}" class="nav-brand-link flex min-w-0 items-center gap-3 text-white">
                    @if ($company?->logo_path)
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white p-1 shadow-sm ring-1 ring-white/20"><img src="{{ asset('storage/'.$company->logo_path) }}" alt="" class="h-full w-full object-contain"></span>
                    @else
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand text-sm font-bold shadow-sm">{{ strtoupper(substr($company?->name ?? 'HR', 0, 2)) }}</span>
                    @endif
                    <span data-nav-label class="truncate text-[15px] font-semibold tracking-tight">{{ $company?->name ?? 'HRMS Workspace' }}</span>
                </a>
                <button type="button" @click="collapsed = !collapsed" class="absolute -right-3 top-6 z-50 hidden h-6 w-6 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 shadow-md transition hover:scale-110 hover:text-slate-900 md:flex" aria-label="{{ \App\Support\Ui::t('header', 'Collapse sidebar') }}">
                    <svg class="h-4 w-4 transition-transform" @if ($navCollapsed) data-rot @endif :data-rot="collapsed" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                </button>
                <button type="button" @click="drawer = false" class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 hover:bg-white/10 hover:text-white md:hidden" aria-label="Close menu">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            {{-- The sidebar is redrawn on every page change; keep the scroll position the user left it at. --}}
            <nav class="sidebar-scroll flex-1 space-y-1 overflow-y-auto px-3 pb-3" aria-label="Main"
                 x-init="$el.scrollTop = Number(sessionStorage.getItem('nav:scroll')) || 0"
                 @scroll.debounce.50ms="sessionStorage.setItem('nav:scroll', $el.scrollTop)">
                @php
                    // Your own profile pages (view / edit) belong to "My profile".
                    $routeEmployee = request()->route('employee');
                    $ownProfile = request()->routeIs('employees.show', 'employees.edit') && $routeEmployee instanceof \App\Models\Employee && $routeEmployee->user_id === $user->id;
                    $routesOf = fn ($i) => collect($i['children'] ?? [])->flatMap(fn ($c) => [$c[1], ...($c[2] ?? [])])->push($i[1])->merge($i['also'] ?? [])->all();
                    // On your own profile the tab decides which item is current: My HR documents, My change requests,
                    // Edit my profile (the edit page) or My profile (everything else).
                    $ownTab = $ownProfile ? (request()->routeIs('employees.edit') ? 'edit' : (in_array(request('tab'), ['hrdocs', 'history'], true) ? request('tab') : 'view')) : null;
                    $isActive = fn ($i) => match (true) {
                        in_array($i[2] ?? '', ['self', 'selfdocs'], true) => $ownTab !== null && $ownTab === ($i['tab'] ?? 'edit'),
                        $i[1] === 'my-profile' => $ownTab === 'view' || request()->routeIs('my-profile'),
                        ($i[2] ?? '') === 'team' => request()->routeIs('employees') && request()->boolean('team'),
                        default => ! ($ownProfile && $i[1] === 'employees') && ! ($i[1] === 'employees' && request()->boolean('team')) && request()->routeIs(...$routesOf($i)),
                    };
                    $linkTo = fn ($i) => route($i[1], array_filter([$i['params'] ?? null, ...(isset($i['tab']) ? ['tab' => $i['tab']] : []), ...($i['query'] ?? [])], fn ($v) => $v !== null));
                @endphp
                @foreach ($groups as $group)
                    @php
                        // Only what the role may open is shown; a group with nothing allowed disappears.
                        $childOk = fn ($c) => $user->can($c[3]);
                        $allowed = fn ($i) => match ($i[2]) {
                            '' => true,
                            'self' => $myEmployee !== null,
                            'selfdocs' => $myEmployee !== null && $myEmployee->receivesHrDocuments(),
                            'team' => $teamSize > 0 && $user->can('directory.view'),
                            'any' => collect($i['children'] ?? [])->contains($childOk),
                            default => $user->can($i[2]),
                        };
                        $items = collect($group['items'])->filter($allowed)
                            ->map(fn ($i) => isset($i['children']) ? ['children' => array_values(array_filter($i['children'], $childOk))] + $i : $i);
                        $current = $items->contains(fn ($i) => $isActive($i));
                    @endphp
                    @php $slug = \Illuminate\Support\Str::slug($group['label']); $open = $current || ($_COOKIE['nav_g_'.$slug] ?? '') === '1'; @endphp
                    @if ($items->isNotEmpty())
                        {{-- Groups stay open or closed as the user left them; the group of the current page is always open. --}}
                        <div x-data="{ g: {{ $open ? 'true' : 'false' }} }"
                             x-init="$watch('g', v => document.cookie = 'nav_g_{{ $slug }}=' + (v ? 1 : 0) + ';path=/;max-age=31536000;samesite=lax')">
                            <button type="button" @click="collapsed && !drawer ? (collapsed = false, g = true) : g = !g"
                                    class="group flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-[13px] font-medium transition hover:bg-white/10 hover:text-white {{ $current ? 'text-white' : '' }}"
                                    :title="collapsed && !drawer ? '{{ \App\Support\Ui::t('nav', $group['label']) }}' : null">
                                <svg class="h-5 w-5 shrink-0 {{ $current ? 'text-brand brightness-150' : 'opacity-70 group-hover:opacity-100' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$group['icon']] }}"/></svg>
                                <span data-nav-label class="flex-1 truncate">{{ \App\Support\Ui::t('nav', $group['label']) }}</span>
                                <svg data-nav-label class="h-4 w-4 shrink-0 opacity-60 transition-transform" :data-rot="g" @if ($open) data-rot @endif fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="g" data-nav-label @unless ($open) x-cloak @endunless class="mt-1 space-y-0.5 pb-2 pl-5">
                                @php $section = null; @endphp
                                @foreach ($items as $item)
                                    @php $active = empty($item['children']) && $isActive($item); @endphp
                                    @if (($item[3] ?? null) && $item[3] !== $section)
                                        @php $section = $item[3]; @endphp
                                        <p class="mt-3 mb-1 flex items-center gap-2 px-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['users'] }}"/></svg>
                                            {{ \App\Support\Ui::t('nav', $section) }}
                                        </p>
                                    @endif
                                    @if (! empty($item['children']))
                                        @php $inside = request()->routeIs(...$routesOf($item)); @endphp
                                        <a href="{{ route($item['children'][0][1]) }}" wire:navigate class="relative mt-1 flex items-center rounded-lg py-2 pl-5 pr-3 text-[13px] font-semibold transition {{ $inside ? 'text-white' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                                            <span class="absolute left-1.5 top-1/2 h-1.5 w-1.5 -translate-y-1/2 rounded-full {{ $inside ? 'bg-white' : 'bg-white/25' }}"></span>
                                            {{ \App\Support\Ui::t('nav', $item[0]) }}
                                        </a>
                                        <div class="ml-4 space-y-0.5 border-l border-white/10 pl-2">
                                            @foreach ($item['children'] as $child)
                                                @php $childActive = request()->routeIs($child[1], ...($child[2] ?? [])); @endphp
                                                <a href="{{ route($child[1]) }}" wire:navigate @if ($childActive) aria-current="page" @endif
                                                   class="block rounded-lg px-3 py-1.5 text-[13px] transition {{ $childActive ? 'bg-brand/90 font-semibold text-white' : 'text-slate-400 hover:bg-white/5 hover:text-white' }}">{{ \App\Support\Ui::t('nav', $child[0]) }}</a>
                                            @endforeach
                                        </div>
                                        @continue
                                    @endif
                                    <a href="{{ $linkTo($item) }}" wire:navigate
                                       class="relative flex items-center rounded-lg py-2 pl-5 pr-3 text-[13px] transition {{ $active ? 'bg-brand/90 font-semibold text-white' : 'text-slate-400 hover:bg-white/5 hover:text-white' }}"
                                       @if ($active) aria-current="page" @endif>
                                        <span class="absolute left-1.5 top-1/2 h-1.5 w-1.5 -translate-y-1/2 rounded-full {{ $active ? 'bg-white' : 'bg-white/25' }}"></span>
                                        <span class="flex-1">{{ \App\Support\Ui::t('nav', $item[0]) }}</span>
                                        @if ($item[1] === 'approvals' && $waitingApprovals > 0)
                                            <span class="ml-2 rounded-full bg-amber-400 px-1.5 py-0.5 text-[11px] font-bold leading-none text-slate-900" aria-label="{{ $waitingApprovals }} waiting">{{ $waitingApprovals }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
            </nav>

            <div class="border-t border-white/10 p-3">
                <div class="flex items-center gap-3 rounded-xl bg-white/5 p-2">
                    @if ($myEmployee?->photo_path)
                        <img src="{{ route('employees.photo', $myEmployee) }}" alt="" class="h-9 w-9 shrink-0 rounded-full object-cover">
                    @else
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/15 text-sm font-semibold text-white">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                    @endif
                    <div data-nav-label class="min-w-0 flex-1">
                        <p class="truncate text-[13px] font-medium text-white">{{ $user->name }}</p>
                        <p class="truncate text-xs text-slate-400">{{ $user->role?->name ?? \App\Support\Ui::t('header', 'No role') }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" data-nav-label>@csrf
                        <button class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-white/10 hover:text-white" aria-label="{{ \App\Support\Ui::t('header', 'Sign out') }}" title="{{ \App\Support\Ui::t('header', 'Sign out') }}">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75"/></svg>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-20 flex items-center justify-between gap-2 border-b border-slate-200 bg-white/90 px-4 py-3 backdrop-blur md:px-6">
                <div class="flex min-w-0 items-center gap-2">
                    <button type="button" @click="drawer = true" class="flex h-9 w-9 items-center justify-center rounded-lg border border-slate-300 md:hidden" aria-label="{{ \App\Support\Ui::t('header', 'Open menu') }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <span class="truncate text-sm font-semibold">{{ \App\Support\Ui::t('header', 'Welcome') }}, {{ $user->name }}</span>
                </div>
                <div class="relative flex items-center gap-2">
                    @php $langs = \App\Support\Ui::languages(); $here = \App\Support\Ui::current(); @endphp
                    @if (count($langs) > 1)
                        <form method="POST" action="{{ route('locale') }}" class="flex items-center rounded-lg bg-slate-100 p-0.5 text-xs font-semibold" aria-label="{{ \App\Support\Ui::t('header', 'Language') }}">@csrf
                            @foreach ($langs as $lang)
                                <button name="locale" value="{{ $lang['code'] }}" title="{{ $lang['name'] }}" lang="{{ $lang['code'] }}" @if ($lang['code'] === $here) aria-current="true" @endif
                                        class="whitespace-nowrap rounded-md px-2 py-1 transition {{ $lang['code'] === $here ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-900' }}">{{ $lang['code'] === 'en' ? 'EN' : $lang['short'] }}</button>
                            @endforeach
                        </form>
                    @endif
                    <a href="{{ route('notifications') }}" wire:navigate class="relative flex h-9 w-9 items-center justify-center rounded-lg hover:bg-slate-100" aria-label="{{ \App\Support\Ui::t('header', 'Notifications') }}, {{ $unread }}">
                        <svg class="h-5 w-5 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/></svg>
                        @if ($unread > 0)
                            <span class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-brand px-1 text-[10px] font-bold text-white">{{ $unread }}</span>
                        @endif
                    </a>
                    <button type="button" @click="menu = !menu" class="flex h-9 w-9 items-center justify-center overflow-hidden rounded-full bg-slate-200 text-sm font-semibold" aria-label="{{ \App\Support\Ui::t('header', 'Account menu') }}">
                        @if ($myEmployee?->photo_path)
                            <img src="{{ route('employees.photo', $myEmployee) }}" alt="" class="h-9 w-9 object-cover">
                        @else
                            {{ strtoupper(substr($user->name, 0, 1)) }}
                        @endif
                    </button>
                    <div x-show="menu" x-cloak @click.outside="menu = false" class="absolute right-0 top-11 z-10 w-48 rounded-lg border border-slate-200 bg-white p-2 text-sm shadow-lg">
                        <p class="px-2 py-1 text-xs text-slate-500">{{ $user->role?->name ?? \App\Support\Ui::t('header', 'No role') }}</p>
                        <a href="{{ route('my-profile') }}" wire:navigate class="block rounded px-2 py-1.5 hover:bg-slate-100">{{ \App\Support\Ui::t('header', 'Profile') }}</a>
                        <a href="{{ route('account') }}" wire:navigate class="block rounded px-2 py-1.5 hover:bg-slate-100">{{ \App\Support\Ui::t('header', 'Change password') }}</a>
                        <form method="POST" action="{{ route('logout') }}">@csrf
                            <button class="w-full rounded px-2 py-1.5 text-left hover:bg-slate-100">{{ \App\Support\Ui::t('header', 'Sign out') }}</button>
                        </form>
                    </div>
                </div>
            </header>
            <main class="w-full p-4 md:p-6">{{ $slot }}</main>
        </div>
    </div>
    @include('partials.page-translator')
@endauth
{{-- Lower-right notifications (saving drafts, uploads, …). See resources/js/toasts.js. --}}
<div x-data class="pointer-events-none fixed bottom-4 right-4 z-[60] flex w-[min(22rem,calc(100vw-2rem))] flex-col gap-2" aria-live="polite" aria-atomic="false">
    <template x-for="t in $store.toasts.items" :key="t.id">
        <div class="pointer-events-auto overflow-hidden rounded-xl border bg-white shadow-lg ring-1 ring-black/5"
             :class="{ 'border-green-200': t.type === 'success', 'border-red-200': t.type === 'error', 'border-amber-200': t.type === 'warning', 'border-slate-200': ['loading', 'info'].includes(t.type) }"
             x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-y-2 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
             :role="t.type === 'error' ? 'alert' : 'status'">
            <div class="flex items-start gap-3 px-4 py-3">
                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center" aria-hidden="true">
                    <svg x-show="t.type === 'loading'" class="h-5 w-5 animate-spin text-[var(--brand)]" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".2" stroke-width="3"/><path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                    <svg x-show="t.type === 'success'" class="h-5 w-5 text-green-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/></svg>
                    <svg x-show="t.type === 'error'" class="h-5 w-5 text-red-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.01"/></svg>
                    <svg x-show="t.type === 'warning' || t.type === 'info'" class="h-5 w-5" :class="t.type === 'warning' ? 'text-amber-600' : 'text-[var(--brand)]'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5v.01"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="flex justify-between gap-2 text-sm font-semibold text-slate-900">
                        <span x-text="t.title"></span>
                        <span x-show="t.type === 'loading' && t.progress !== null" class="tabular-nums text-[var(--brand)]" x-text="t.progress + '%'"></span>
                    </p>
                    <p x-show="t.message" class="mt-0.5 break-words text-xs text-slate-600" x-text="t.message"></p>
                </div>
                <button type="button" @click="$store.toasts.close(t.id)" class="-mr-1 -mt-1 rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Dismiss">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            {{-- Running bar while busy; known upload progress; countdown before it closes itself. --}}
            <div class="h-1 w-full bg-slate-100">
                <div x-show="t.type === 'loading' && t.progress === null" class="toast-indeterminate h-full w-1/3 bg-[var(--brand)]"></div>
                <div x-show="t.type === 'loading' && t.progress !== null" class="h-full bg-[var(--brand)] transition-all" x-effect="$el.style.width = (t.progress || 0) + '%'"></div>
                <div x-show="t.type !== 'loading'" class="h-full origin-left"
                     :class="{ 'bg-green-500': t.type === 'success', 'bg-red-500': t.type === 'error', 'bg-amber-500': t.type === 'warning', 'bg-[var(--brand)]': t.type === 'info' }"
                     x-effect="$el.style.transition = t.countdown ? `transform ${t.duration}ms linear` : 'none'; $el.style.transform = t.countdown ? 'scaleX(0)' : 'scaleX(1)'"></div>
            </div>
        </div>
    </template>
</div>
</body>
</html>
