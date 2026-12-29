# Leave and Attendance: integration plan

How the 25-screen prototype (LA-01 to LA-25) goes into the current HRMS. Written from the code on `main` at `588ff08`.
Baseline: 153 tests pass. One migration is pending (`2026_12_26_100000_seed_screen_wording_chinese`).

Live server (`http://168.144.132.9/`), checked signed out only: the login page loads, it serves plain HTTP, `/leave` and `/attendance` return 404,
and its CSS file differs from the local build (87.6 KB against 101 KB). Which commit it runs is not confirmed.
Before release 1: put HTTPS in front of it, back up its database and confirm the deployed commit.

## 1. What we have

Laravel 13, Livewire 4, Tailwind 4, PostgreSQL. No leave or attendance code yet.

| Existing piece | Where | Use for leave and attendance |
|---|---|---|
| Access tree, role reach (own / team / department / all) | `config/access.php`, `app/Support/Access.php` | Add new branches. Limit every list with `Access::limit()`. |
| Approver rules, routing, delegation | `ApprovalRouting`, `ApprovalChain`, `/approval-rules`, `/delegations` | Covers most of LA-07. |
| Reminders and escalation | `SlaEngine`, `/sla-policies`, `approvals:sla` | Reuse for leave, correction and WFH requests. |
| My approvals inbox | `app/Livewire/MyApprovals.php` | Covers the decision part of LA-10 and LA-20. |
| Line manager notices | `app/Support/LineManager.php` | Already written for the leave module to call. |
| Company scoping, audit log | `BelongsToCompany`, `AuditLog` | Every new table and action. |
| Employee master | `employees` | Manager, department, position, grade, join date, country, city, employment type. |
| Scheduler | `routes/console.php` | Accrual, expiry and day-close commands. |
| Wording and Chinese | `config/ui_text.php`, `translation:backfill` | Every new label. |

## 2. Gaps to close before building screens

1. **Approval engine is only half generic.** `MyApprovals::decideSubject()` handles `profile_changes` only. The "Super Admin decides" rule and `auto_reject` are written for profile changes. Fix: each workflow in `config/approvals.php` names a handler class (`approve`, `reject`, `summary`).
2. **Default approver is HR.** `ApprovalRouting::DEFAULT_TYPE` is `hr_representative`. Leave needs the reporting manager first, HR as fallback. Fix: a default per workflow, used by routing and by the Approver rules page.
3. **Workflow key must equal the permission branch.** The HR pool is filtered with `Access::reaches($u, $employee, $a->workflow)`. So the workflows are `leave_requests`, `attendance_corrections`, `wfh_requests`, `balance_adjustments`, each with a matching branch.
4. **HR pool is not notified by routing.** `assign()` skips it, so each new module sends that notice itself.
5. **One step only.** `approval_assignments` holds one decision per request. LA-07's three steps need a `step` column. Deferred.
6. **App time zone is UTC.** "09:11 is late" is wrong in Dhaka without a local time zone. Fix: a time zone on the work schedule; store punches in UTC.
7. **Existing companies do not get new permissions.** `Role::ensureDefaults` is for new ones. Add a data migration, as the approver rules migration did.
8. **Employment types differ.** App: Probation, Permanent, Intern. Manual: Permanent, Contractual, Intern, plus Confirmed / Probation status.
9. **No branch field.** The manual assigns by branch. Use `office_city` / `office_site`.
10. **Loose ends to connect.** `ApprovalDelegation.sync_leave` is saved but nothing reads it. The directory filters on `status = on_leave` but nothing in `app/` sets it. SLA holidays are typed separately and should come from the holiday calendar.

## 3. Where each screen goes

| Screen | In the HRMS | Release |
|---|---|---|
| LA-01 Leave types | New page, Leave setup | 1 |
| LA-02 Holiday calendar | New page, also feeds the SLA clock | 1 |
| LA-03 Work schedules and shifts | New page | 1 |
| LA-04 Leave structure builder | New page: plan and its rules | 1 |
| LA-05 Assignment rules | New page with "test an employee" | 1 |
| LA-06 Entitlement | New page, plus a Leave tab on the employee profile | 1 |
| LA-07 Approval workflow | Existing Approver rules, Delegation, SLA pages | 1 (multi-step: 3) |
| LA-08 My leave | New page | 1 |
| LA-09 Apply for leave | New page | 1 |
| LA-10 Manager approval | My approvals row plus a review page | 1 |
| LA-11 Team calendar | New page using `Access::teamQuery()` | 1 |
| LA-12 Adjustments | New page; a Super Admin approves | 1 |
| LA-13 Attendance policy | Fields on the schedule first; versioned builder later | 2 |
| LA-14 Attendance assignment | Same resolver as LA-05 | 2 |
| LA-15 Methods and locations | Web only first | 3 |
| LA-16 Devices | CSV import first, live devices later | 3 |
| LA-17 Check in / out | New page | 2 |
| LA-18 My history | New page | 2 |
| LA-19 Regularization | Form opened from LA-18 | 2 |
| LA-20 Manager review | My approvals row plus a review page | 2 |
| LA-21 HR dashboard | Attendance register | 2 |
| LA-22 Violations | New page, proposals only | 3 |
| LA-23 Monthly closing | New page, period lock | 3 |
| LA-24 Payroll handoff | CSV export of days | 3 |
| LA-25 Reports | Extend existing Reports | 3 |

Work from home (from the first 7-screen prototype) ships in release 2.

## 4. Code layout

- `config/access.php`: two modules, Leave and Attendance. Own-record pages for employees, scoped branches for teams, setup branches for HR.
- `layouts/app.blade.php`: two sidebar groups, Leave and Attendance.
- `routes/web.php`: one route per page with `can:` middleware. Livewire actions carry `#[RequiresPermission]`.
- `app/Services/Leave/`: `DayCounter`, `PlanResolver`, `Ledger`, `LeaveRequests`.
- `app/Services/Attendance/`: `DayBuilder`, `Corrections`.
- `app/Models/`: all with `BelongsToCompany`.

### Tables

Release 1: `leave_types`, `holidays`, `work_schedules`, `leave_plans`, `leave_rules`, `leave_assignment_rules`, `leave_enrollments`, `leave_requests`, `leave_ledger_entries`, `balance_adjustments`.
Release 2: `attendance_events`, `attendance_days`, `attendance_corrections`, `wfh_requests`.
Release 3: `attendance_violations`, `attendance_periods`, `payroll_adjustments`, device tables.

Rules that protect the data:

- A balance is the sum of ledger rows. No balance column.
- Submitting a request locks the employee row (`lockForUpdate`), so two requests cannot spend the same days.
- A unique key on grant and accrual rows, so a job run twice posts once.
- A request stores its charged days and the plan it was counted under.
- Punch events are never updated.

## 5. Build order

Each step ends with tests green and something to click.

**Release 1, leave**
1. Approval engine: handlers, per-workflow defaults, existing tests unchanged.
2. Access keys, sidebar, role migration.
3. Setup pages: types, holidays, schedules (LA-01 to LA-03).
4. Plans, assignment, entitlement, ledger, grant command (LA-04 to LA-06).
5. Apply, approve, withdraw, cancel (LA-08 to LA-10).
6. Team calendar, adjustments, profile tab, delegation on leave (LA-11, LA-12).

**Release 2, daily attendance:** punches, day builder, register, corrections, WFH (LA-13, LA-14, LA-17 to LA-21).

**Release 3, control and month end:** violations, closing, payroll CSV, reports, methods, devices (LA-15, LA-16, LA-22 to LA-25).

## 6. Left for later

Hourly leave, overnight shifts, GPS / IP / biometric checks, live device integration, three-step approval.
Monthly accrual, proration and carry-forward come at the end of release 1, after the annual grant works.

## 7. Questions for HR (defaults used until answered)

| Question | Default |
|---|---|
| Add a Contract employment type? | Yes. Permanent counts as Confirmed. |
| Which time zone? | Per work schedule, Asia/Dhaka for Bangladesh. |
| Sandwich rule boundary days? | Off. Weekends and holidays are not charged. |
| Negative balance? | Not allowed. |
