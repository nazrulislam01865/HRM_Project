# HRM role-based access: design proposal

Status: built (18-12-2026). The tree lives in `config/access.php`; roles, ranks and reach are edited on Roles and access.
Line Manager is ready but not created: a Super Admin makes it with New role > Start from "Line Manager (ready-made)".
Not built yet: several roles per user, "preview as role", temporary elevated access.

## 1. What the two reference products teach (your Role Matrix guide)

| Idea | FlowTrack | NextPlay Admin | Take for HRM |
| --- | --- | --- | --- |
| Unit of access | Module x 9 actions | One key per action (`products.view`, `orders.manage`) | Module -> menu branch -> action keys |
| Row-level limit | 5 scopes: None, Own, Assigned, Department, All | None | Yes, for people-data modules (own, team, department, all) |
| Delete | Per module | One protected `records.delete` only Super Admin can grant | Protected delete, Super Admin by default |
| Super Admin | Unrestricted | All 76 boxes locked on | Locked, cannot be edited or removed |
| Auto rules | Any action turns View on | None | Yes, same rule |
| Multi-role | Union of roles | Not stated | One role per user now, union later |
| Save | Auto-save | Manual "Save Role Matrix" | Manual save with a diff and an audit entry (permission edits are high risk) |

## 2. How established HR products do it (research)

- **BambooHR**: built-in access levels plus custom access levels, grouped by area (Employees, Files, Payroll, Reports, Security, Settings), with field-level control, for example a manager who sees performance data but not salary. A "manage access levels" right can move people between existing levels but cannot grant more than the granter has.
- **Workday**: security groups attached to domain security policies. "Constrained" groups apply a context (own organisation, assigned organisations) to the data; "unconstrained" groups do not. This is our record scope.
- **Rippling**: permission profiles with a scope (a reporting line, a department) and dynamic groups; per-field restriction such as salary visible, SSN hidden.
- **HiBob**: access per field; sensitive fields (SSN, full date of birth) need both View and Edit on that field.
- **Personio**: named permission groups such as Salary and Compensation, separate from general employee data.
- **NIST RBAC**: core roles, role hierarchy (senior inherits junior), and separation of duties (one person cannot both create and approve).

Sources: bamboohr.com/blog/role-based-permissions, doc.workday.com (configurable security framework, security group configuration and constraints), rippling.com/permissions, apidocs.hibob.com (field level permissions), personio.com/blog/access-rights, csrc.nist.gov/rbac.

Common pattern across all of them: roles carry actions on branches, a scope narrows which records, and sensitive fields are protected separately from the page.

## 3. Where HRM is today

- 12 coarse permission keys in `config/permissions.php`; each role is a list of keys.
- Two roles: Admin (system role, always everything) and Employee (`profile.self`).
- One role per user. No Super Admin above Admin, no rank.
- Routes are guarded by `can:<key>`. Livewire methods inside a page are not individually guarded.
- No record scope: HR sees all people, the employee sees only themself.
- No field-level protection (NID, salary in documents, personal contact details are all or nothing).

## 4. Proposed model

### 4.1 Roles and rank

| Role | Rank | Who creates it | Notes |
| --- | --- | --- | --- |
| Super Admin | 100 | Setup command / another Super Admin | Locked full access. At least one must always exist. |
| Admin (HR) | 50 | Super Admin | Matrix-driven. Adds employees. Create, read, update; no delete by default. |
| Employee | 10 | Admin | Self service plus read-only basic directory. |
| Custom roles (HR Manager, Document Officer, Line Manager) | set by Super Admin | Super Admin | Same matrix, optional later. |

Rank rule: you can only create, edit, deactivate or reassign users with a lower rank than yours, and you cannot grant a key you do not hold.

### 4.2 The tree

`module -> branch (a menu) -> action`. Key format: `module.branch.action`.

Actions: `view`, `create`, `update`, `delete`, `export`, plus special verbs per branch (`approve`, `assign`, `invite`). Rules:

1. Any action other than view automatically turns view on.
2. `delete` is a single protected key (`records.delete`) grantable only by Super Admin; "archive" counts as update.
3. Baseline items every signed-in user has and that are not in the matrix: own notifications, own account and security, own dashboard.

### 4.3 Record scope

Only for branches that hold people records: employee profile, employee documents, profile change requests, reports.

`None < Own < Team (reports to me) < Department < All`

Configuration branches (departments, grades, templates) are always All.

### 4.4 Field tiers

| Tier | Fields | Default visibility |
| --- | --- | --- |
| Basic | Name, photo, job title, department, work email, work phone, office | Everyone (directory) |
| Work | Employee ID, join date, manager, grade, employment type | Admin, and the person themself |
| Personal | Personal email and phone, addresses, education, employment history | Admin, and the person themself |
| Sensitive | NID or passport number and file, salary and bonus in documents | Admin with the sensitive key, and the person themself |

Tiers apply on screen, in exports, in PDFs and in Sent emails.

### 4.5 Default matrix (V view, C create, U update, D delete, X export, A approve or assign)

| Branch | Super Admin | Admin | Employee |
| --- | --- | --- | --- |
| Role dashboard | V | V | V (own) |
| My approvals | V A | V A | - |
| Notifications, My profile, Account | V U (own) | V U (own) | V U (own) |
| Employee directory (basic fields) | V X | V X | V |
| Employee profile (full detail) | V (all) | V (all) | V U (own) |
| Add employee, Invite to portal | V C U A | V C U A | - |
| Edit work details | V U | V U | - |
| Profile correction requests | V A | V A (not own) | - |
| Document templates | V C U D | V C U | - |
| Assign document, Tracking | V C U A | V C U A | - |
| My HR documents | V U (own) | V U (own) | V U (own) |
| Departments, positions, grades | V C U D | V C U | - |
| Role, grade and reporting | V U | V U | - |
| Onboarding checklist | V U | V U | - |
| Document setup, requirements, types | V C U D | V C U | - |
| Reports | V X | V X | - |
| Import employees | C | C | - |
| Company settings | V U | V | - |
| Users and accounts | V C U D | V C U (employee accounts only) | - |
| Roles and access | V C U D | V | - |
| Audit log | V X | V | - |
| Sent emails | V | - | - |

Why Sent emails is Super Admin only: invite emails contain the temporary password.

### 4.6 Safety rules (separation of duties)

- A person cannot approve their own profile change request or document response.
- Last Super Admin cannot be demoted, deactivated or deleted.
- Cannot change your own role (already enforced today).
- Every permission edit, role assignment and denied attempt goes to the audit log with before and after.
- Optional later: temporary elevated access with an expiry date.

## 5. Where it is enforced (defence in depth)

1. **Menu**: branches you cannot open are shown locked (already done for employees).
2. **Route**: `can:<key>` middleware.
3. **Livewire method**: every public action method that changes data calls the gate itself, so a view-only role cannot post an action to a page it can open.
4. **Query**: record scope applied as a query scope, so counts, search, export and pagination cannot leak.
5. **Field**: tier filter in one helper used by screens, CSV, PDF and email.
6. **Audit**: allow and deny decisions on sensitive branches.

## 6. Moving from today's 12 keys

| Today | Becomes |
| --- | --- |
| `master-data.manage` | `master.*` view, create, update (delete: protected) |
| `company.manage` | `company.view`, `company.update` |
| `roles.manage` | `roles.matrix.*` |
| `users.manage` | `users.*` with rank guard |
| `employees.view` | `employees.directory.view` |
| `employees.manage` | `employees.profile.view` (all), `employees.create`, `employees.update_work`, onboarding keys |
| `profile.self` | `profile.own.update` |
| `profile-changes.review` | `changes.view`, `changes.approve` |
| `documents.manage` | `documents.templates.*`, `documents.assign`, `documents.tracking.*` |
| `reports.view` | `reports.view`, `reports.export` |
| `imports.manage` | `imports.run` |
| `audit.view` | `audit.view`, `audit.export`, `emails.view` |

Data migration: the existing system Admin role is renamed Super Admin (same users keep full access), a new Admin role is created with the default matrix above, Employee stays. Old keys are kept as aliases for one release so nothing breaks on the live server.

## 7. Matrix screen (replaces Roles and access)

- Role picker with a "compare roles" side-by-side view.
- Collapsible tree: module, then branch rows, then action checkboxes, a scope dropdown on people-data rows, a sensitive-fields toggle.
- Super Admin column locked.
- Manual "Save changes" with a summary of what changes, then an audit entry.
- "Preview as role" to see the sidebar and pages exactly as that role.

## 8. Rollout

1. **Foundation**: key tree config, Super Admin and Admin defaults, new matrix screen, migration with aliases, tests that every route has a key.
2. **Enforcement**: Livewire method gates, field tiers on directory, profile, export and PDF, rank guard in users, separation of duties, Sent emails restricted.
3. **Scopes and managers**: team and department scope, Line Manager role, multi-role union, access review report, temporary elevated access.

## 9. Decisions needed

1. Should Admin be able to see the Roles and access screen read-only (proposed) or not at all?
2. One role per user (proposed for now) or several roles with union from the start?
3. Should Admin ever delete? Proposed: no, only Super Admin, grantable per role.
4. Do you want a Line Manager role (sees own team) in phase 3?
5. Should an Admin who is also an employee manage their own profile like any employee (proposed) and have their own change requests approved by another admin?
