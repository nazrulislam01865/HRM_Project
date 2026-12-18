# HRM approval access: design proposal

Status: proposal for review (18-12-2026). Nothing in the app has been changed for this.
Builds on [role-based-access-design.md](role-based-access-design.md), which is already built (Super Admin, Admin, Employee, per-menu matrix, reach, ranks).

**Decided authority matrix (version 1.0, supersedes the defaults in section 4 where they differ).** The formal document for the supervisor is the Google Doc "HRMS Approval Access Design: Research and Recommended Authority Matrix". Summary of who approves what:

| Action | Started by | Approved by | Limit (working days) |
| --- | --- | --- | --- |
| Contact and personal profile details | Employee | Admin; Line Manager informed | 3 |
| Identity details (legal name, date of birth, national ID or passport) | Employee | Admin with the sensitive-data permission, evidence required | 5 |
| Payment details (when added) | Employee | Admin, then Super Admin | 5 |
| Team move or reporting-line change | Admin | Receiving Line Manager; current manager informed | 2 |
| Pay-affecting change (grade, employment type) | Admin | Super Admin | 3 |
| Role granted or changed | Admin (Super Admin for Admin roles) | Super Admin (a different one if the maker is a Super Admin) | 2 |
| Account reactivated | Admin | Super Admin | 2 |
| Role permissions changed | Super Admin | A different Super Admin if one exists | 2 |
| Document sent to more than 25 employees | Admin | Super Admin | 1 |
| Signed document revoked | Admin | Super Admin | 2 |
| Employee import confirmed | Admin | Super Admin | 1 |
| Export with sensitive fields | Admin | Super Admin, one download within 24 hours | 1 |

No approval by default (switchable): employee added, template published or archived. Account deactivation is immediate with after-the-fact review. Line Manager approves team matters only and is informed of profile corrections, because a manager cannot verify identity or bank data. Rules: no self-approval (also through a delegate), one decision per person, reach checked, escalation never auto-approves, audited break-glass for Super Admin. Six decisions are left for the supervisor (profile approver, auto-approval on timeout, bulk threshold, sole Super Admin, optional approvals, deactivation).

Note on the supervisor's voice notes: they could not be played or transcribed on this machine, so this document is based on research and the current code. Section 10 lists the points to confirm against what he actually said. Line Manager is treated as required, as he asked.

---

## 1. The idea in one paragraph

Access answers "may this person do this action". Approval answers "may it happen without a second person agreeing". An action that is risky (changes who someone is, who can do what, or who gets paid or documented) is not applied straight away. The person who starts it (the maker) creates a request. A different person chosen by a rule (the checker) approves or rejects it. Only then does the change take effect. Everything is logged.

This is the maker-checker (four-eyes) pattern. Reference products and standards all agree on three points: the rule must be enforced by the system and not left to policy, the maker must supply the context the checker needs, and the level of review must match the risk.

## 2. What the reference products do

| Product | What it does | Take for HRM |
| --- | --- | --- |
| [BambooHR](https://bamboohr.screenstepslive.com/m/58956/l/587357-set-up-information-update-approvals) | Admins choose which fields need approval and who is notified (the manager from Reports To, or named people). Multi-level chains are sequential: only the first approver is notified; approving notifies the next; a denial at any level ends the process and tells the employee. Approvers can see who is next in line. | Per-field approval, sequential chain, deny ends the chain, show the chain to everyone involved |
| [Workday](https://doc.workday.com/admin-guide/en-us/manage-workday/business-processes/delegate-business-processes/concept-delegation-routing-restrictions.html) | Each business process is a list of steps. Routing restrictions exclude prior approvers and the initiator, and a delegate counts as a prior approver. If a delegate is blocked, it routes to an alternate. | Nobody approves their own request, nobody approves the same request twice, delegation cannot bypass these rules |
| [Personio](https://support.personio.de/hc/en-us/articles/21453114449053-Set-up-employee-data-change-approval-workflows) | Employee data change workflows: approval tasks run in the order defined; only the named approver sees pending requests on the profile. | Pending requests are visible only to the people who must act or who made them |
| Rippling | Approvals routed by employee attributes (department, tenure); re-routes when the approver is away. | Approver chosen by rule, with a fallback |
| [Delegation guidance](https://www.formaloo.com/blog/approval-delegation-out-of-office-rules) and Microsoft/Ramp approvals | Out-of-office delegate with start and end dates; keep delegation to one hop, then fall back to a named group or escalation owner. | One delegate hop, then escalate to a role |
| [Maker-checker](https://en.wikipedia.org/wiki/Maker-checker) | One person initiates, a different person approves before the effect. Works only when the system enforces it; scale review to risk; keep an emergency path. | Risk tiers, enforced in code, an audited break-glass route |

Not found in public sources: delegation and escalation timers for BambooHR, HiBob's own approval documentation. These are design choices here, not copies.

## 3. What HRM has today

- **Profile correction requests**: an employee submits changes, each field has its own pending, approved or rejected decision, reviewers are limited by reach, and nobody reviews their own (just built). This is already a maker-checker flow, but only for profiles.
- **My approvals** page: exists but is an empty placeholder ("approval sources are not built yet").
- **Document responses** (employee declines or asks, HR responds): a conversation, not an approval.
- **Everything else is single-person**: an Admin adds an employee, changes a role, deletes master data, publishes a template, imports a CSV, or sends 200 documents with no second pair of eyes.

## 4. What needs approval (proposed policy table)

Each row is a policy. A Super Admin can switch any row on or off and change its approvers on a screen (section 7). The default column is what ships.

| # | Action | Maker | Default approval chain | Why |
| --- | --- | --- | --- | --- |
| 1 | Profile correction, personal fields (address, phone, emergency contact) | Employee | Line Manager | Low risk, the manager knows the person |
| 2 | Profile correction, identity fields (legal name, NID or passport, date of birth, bank) | Employee | Line Manager, then HR (Admin with the sensitive-data key) | High risk, fraud target |
| 3 | Employee added | Admin | None by default. Optional: Super Admin | Day-to-day HR work; switch on for strict companies |
| 4 | Work details change (department, position, grade, employment type, reporting manager) | Admin | Current Line Manager informed; Super Admin for grade changes | Affects pay and reporting lines |
| 5 | Role or access change for a user (including making someone an Admin) | Admin | Super Admin | Privilege change; maker-checker is the standard control |
| 6 | Role matrix edit (what a role may do) | Super Admin | Second Super Admin, only if the company has more than one | Protects the control itself |
| 7 | User deactivated or reactivated | Admin | None by default. Optional: Super Admin | Security-relevant |
| 8 | Master data delete (department, position, grade, document type) | Super Admin only today | None (already protected) | Protected key already blocks Admin |
| 9 | Template publish or archive | Admin | None by default. Optional: Super Admin | Wording becomes legal text |
| 10 | Document sent to many people (more than N, default 25) | Admin | Super Admin | Bulk action, hard to undo |
| 11 | Revoke a signed document | Admin | Super Admin | Legal effect |
| 12 | Employee import (CSV) | Admin | Super Admin confirms the preview | Bulk create |
| 13 | Export of sensitive data (reports with NID, salary) | Admin | Super Admin | Data leaving the system |
| 14 | Direct report change for someone (line manager moved) | Admin | Old and new Line Manager informed | Avoids silent team changes |

"None by default" rows still go through the same engine, so a company can turn them on without new code.

## 5. How an approval works

### 5.1 Life of a request

```
Maker submits
   |
   v
[Pending, step 1] -- approver resolved by rule -- notified
   |  approve                         |  reject (reason required) --> [Rejected]  maker told, nothing applied
   v                                  |  no answer by deadline  --> escalate to fallback role, maker told
[Pending, step 2 ...] (same)          |  maker withdraws       --> [Cancelled]
   |
   v
[Approved] --> change applied once, in one database transaction --> [Applied]
```

States: `pending`, `approved`, `rejected`, `cancelled`, `expired`, `applied`.
Rules:
- The change is stored on the request and applied only at the end, in one transaction. If applying fails, the request stays approved with an error and is retried or reopened. Nothing is half-applied.
- A rejection at any step ends the request (same as BambooHR). The maker can edit and resubmit, which creates a new request that links to the old one.
- Approval is on the whole request for most types. Profile corrections keep the per-field decisions they have today (partial approval).

### 5.2 Who is the approver (resolver)

A step names a resolver, not a person, so it keeps working when people change.

| Resolver | Meaning |
| --- | --- |
| `line_manager` | The maker's reporting manager (from Role, grade and reporting) |
| `skip_manager` | The manager's manager |
| `department_head` | Head of the maker's department (needs a department head field, section 9) |
| `role:<name>` | Anyone holding that role (for example Super Admin) |
| `permission:<key>` | Anyone holding that key, inside their reach (for example `profile_changes.approve`) |
| `user:<id>` | A named person |

If a resolver finds nobody (no manager set, or the only approver is the maker), the step falls back in this order: skip manager, then the policy's fallback role, then Super Admin. This stops requests getting stuck, which is the most common failure in these systems.

### 5.3 Hard rules enforced in code

1. The maker can never approve their own request, directly or through a delegate (Workday-style routing restriction).
2. One person approves at most one step of a request.
3. An approver must hold the approve permission and have the maker inside their reach. Approving does not need the right to do the action itself, only to decide on it.
4. Approvers cannot be a lower rank than the maker for access or role changes.
5. Rejection needs a written reason; approval may have a comment.
6. The maker sees the full chain and where it is waiting. Approvers see the maker's reason and exactly what will change (before and after).
7. Only people in the chain, the maker, and Super Admin can see a request. Admins outside the chain cannot (Personio-style).
8. Every step, decision, delegation, escalation and override goes to the audit log with actor and time.

### 5.4 Delegation, escalation, break-glass

- **Delegation**: an approver can name one delegate for a date range (out of office). One hop only. The delegate is still barred by rules 1 and 2. If the delegate is blocked, it goes to the fallback role.
- **Escalation**: each policy has a deadline (default 3 working days). On expiry, a reminder goes at 50% and an escalation to the fallback role at 100%. Nothing auto-approves, because silent approval defeats the control.
- **Break-glass**: Super Admin can approve or reject any step on someone's behalf with a mandatory reason. It is marked in red in the audit log and the maker and the missing approver are notified. This covers an approver who has left the company.

## 6. Permission keys to add

These plug into the existing matrix (`config/access.php`).

| Key | Meaning | Protected? |
| --- | --- | --- |
| `approvals.view` | See "My approvals" and requests addressed to you | No |
| `approvals.decide` | Approve or reject requests addressed to you, inside your reach | No |
| `approvals.configure` | Edit approval rules (who approves what) | Yes (Super Admin only) |
| `approvals.override` | Break-glass on behalf of someone | Yes (Super Admin only) |

Per-action permission to make a request stays as it is today (for example `add_employee.create`). The new check is: allowed to start it, and if a policy is on, it becomes a request instead of an instant change.

`profile_changes.view` and `profile_changes.approve` become the profile-correction approvers inside the same system, so no one loses existing access.

## 7. Screens

1. **My approvals** (already in the sidebar, currently empty): tabs "Waiting for me", "I requested", "Decided". Each row shows type, maker, what changes (before and after), age, and the chain with a marker on the current step. Bulk approve only for identical low-risk types.
2. **Request detail**: the chain as steps (BambooHR shows who is next), the reason, the diff, the comments, and Approve and Reject buttons for the current approver only.
3. **Approval rules** (new, under Reporting and admin, Super Admin only): one row per action from section 4 with an on/off switch, the chain (add or reorder steps, pick a resolver), the deadline, the fallback role, and a threshold where it applies (bulk size). Saves with an audit entry showing before and after, same as the role matrix.
4. **Delegation** (under Account and security): choose a delegate and dates.
5. **Line manager view**: because a Line Manager has reach "team", their My approvals shows their team's requests only. The Line Manager role already exists as a preset and is created from Roles and access.

Sidebar follows the access rule already built: the entries appear only for roles with the key.

## 8. Data model

New tables:
- `approval_policies`: company, action key, enabled, steps (JSON list of resolvers), deadline hours, fallback role, threshold.
- `approval_requests`: company, type, subject (polymorphic), maker, status, current step, payload (the change), reason, applied_at, parent request (for resubmits).
- `approval_steps`: request, order, resolver, assigned approver, status, decided_by, decided_at, comment, delegated_from.
- `approval_delegations`: user, delegate, from, to.

Code:
- `ApprovalService`: `submit()`, `decide()`, `escalate()`, `withdraw()`, `override()`. One place enforces section 5.3, so screens cannot bypass it.
- Each approvable action implements `ApprovableAction::apply(request)` so applying is the same code that runs today for an instant change.
- A scheduled job runs reminders and escalation.
- Existing `ProfileChangeRequest` is migrated into the same tables, or wrapped so both views agree, in phase 2.

## 9. Line Manager and organisation data needed

- **Line Manager** is a real role now: reach "team" through `reporting_manager_id`. This proposal gives it the approval inbox for its team, and the first step of the profile-correction chain.
- Needed and not yet in the data: a **department head** per department (for `department_head`), and a clear **"no manager" fallback**. Employees without a manager (top of the tree) fall to the fallback role.
- Optional later: HR partner per department, so identity changes go to a specific HR owner and not every Admin.

## 10. Questions to confirm against the supervisor's voice notes

I could not hear them, so please check each against what he said. Anything he contradicts replaces my default.
1. Which actions need approval? (Section 4 is my proposal.)
2. Is the chain one step or several, and in what order (Line Manager, then HR, then Super Admin)?
3. Does the requester wait for approval, or does the action happen and get reviewed after? (Proposed: wait.)
4. Can Admin approve things, or only Super Admin? (Proposed: Admin can approve profile requests in reach; Super Admin approves access and bulk actions.)
5. What happens when nobody answers: escalate (proposed) or auto-approve?
6. Should Line Manager see and approve only their direct reports (proposed) or their whole tree?
7. Does the Super Admin need to approve their own matrix edits? (Proposed: a second Super Admin if one exists.)

## 11. Rollout

1. **Phase 1, engine and inbox**: the four tables, `ApprovalService`, My approvals, request detail, hard rules, audit, tests. Move profile corrections onto it with their current behaviour.
2. **Phase 2, high-risk policies**: role changes, bulk document send, import confirm, identity-field corrections with a two-step chain, rules screen for the Super Admin.
3. **Phase 3, comfort**: delegation, reminders and escalation, break-glass, resubmit with history, department head, HR partner.

Existing users keep working at every phase because every policy ships with the same behaviour as today, except rows 5, 10 and 12, which are on by default.

## 12. Risks

- Requests stuck with a missing approver: solved by the resolver fallback chain plus escalation.
- Too many approvals making people ignore them: keep defaults to the high-risk rows only; bulk approve only for identical low-risk types.
- Splitting "may start" from "may approve" confuses admins: the rules screen shows each policy in plain words ("Admin starts, Super Admin approves").
- Applying a change twice: apply once inside a transaction, guarded by the `applied_at` column.
