# HRMS check guide: leave and attendance (steps 1 to 4)

Go from top to bottom. Later tests use what earlier ones set up. Tick each box when you see the result.

---

## Part A. Before you start

### A1. Open the app

Keep Docker running and open the app on your computer as you normally do (`http://localhost:...`). Do **not** do these tests on the live server, because they create records.

### A2. Who to sign in as

| Short name in this guide | Email | Person | Used for |
|---|---|---|---|
| **EMPLOYEE** | li.wei@example.com | Li Wei | Asks for leave, checks in |
| **MANAGER** | manager@example.com | Rahim Ahmed | Li Wei's approver |
| **HR** | hr.admin@example.com | Farhana Islam | Setup and month end |
| **SUPER** | admin@example.com | Demo Admin | Approves what HR cannot |
| **HR EXEC** | hr.executive@example.com | Nusrat Jahan | Role test only |
| **DEPT** | dept.manager@example.com | Tanvir Hasan | Role test and delegation |
| **AUDITOR** | auditor@example.com | Sadia Karim | Role test only |

Passwords are in `database/seeders/DatabaseSeeder.php` (top of the file) and `DemoRolesSeeder.php`.

**Tip:** keep HR in a normal browser window and use a private window for the others. To change person, sign out with the icon at the bottom left, next to the name.

### A3. Where things are

| I want to see... | Sign in as | Menu path |
|---|---|---|
| My own leave balance | EMPLOYEE | **Leave > My leave** (the boxes at the top) |
| Somebody else's leave balance | HR | **Leave > Leave balances**, choose the employee and year |
| Why a balance changed | HR | Same page, **History**: one line per request, with each step, the days and the balance after it |
| Requests waiting for me | MANAGER, SUPER | **Workspace > My approvals** |
| Requests I sent | EMPLOYEE | **Workspace > My requests** |
| Messages | anyone | The bell at the top right |
| My attendance days | EMPLOYEE | **Attendance > My attendance history** |
| Everyone's attendance days | HR | **Attendance > Attendance dashboard** |

### A4. Run this once

In the project folder. It adds the yearly leave days that are due.

```
php artisan leave:daily
```

**Note about dates:** General Shift works Monday to Saturday. Sunday and 25 December are days off. Casual and Sick Leave for January 2027 are only possible from 1 January, after you run the command above again. Until then, use 31 December for Casual Leave (do B1 and B2 on 30 or 31 December), and use **Leave Without Pay** for January dates, because it has no balance.

---

## Part B. Step 1: Leave

### B1. Apply and approve

| # | Sign in | Go to | Do this | You should see |
|---|---|---|---|---|
| 1 | EMPLOYEE | Leave > My leave | Write down the **available** number for Casual Leave. | Boxes for Casual, Sick and Leave Without Pay |
| 2 | EMPLOYEE | same | **+ Apply for leave**: Casual Leave, the next working day (start and end), a reason. | The box says how many working days are charged. |
| 3 | EMPLOYEE | same | **Submit application** | The request is **Pending**. Available is 1 lower, pending is 1. |
| 4 | MANAGER | Workspace > My approvals | Find Li Wei's request, click **Approve**. | It leaves the list. |
| 5 | EMPLOYEE | Leave > My leave | Refresh. | Status **Approved**, used is 1 higher, pending 0. The bell has a message. |

- [ ] All five rows match.

### B2. Cancel approved leave (where the balance goes back up)

1. EMPLOYEE, **Leave > My leave**: on the leave you just approved, click **Cancel leave**. Status becomes **Cancellation pending**. This button only shows for leave that has not started.
2. MANAGER, **Workspace > My approvals**: approve the cancellation.
3. EMPLOYEE, **Leave > My leave**: status is **Cancelled** and the Casual Leave **available** number at the top is 1 higher again.
4. HR, **Leave > Leave balances**, choose Li Wei: under **History** the request shows **Requested**, **Approved** and **Cancellation approved, days returned**, with **No days used** on the right.

- [ ] Balance went back up.

### B3. Reject, withdraw and refused requests (EMPLOYEE)

- [ ] Apply for another working day (Leave Without Pay for a January date). MANAGER types a reason and clicks **Reject**. EMPLOYEE sees **Rejected** and the reason. The balance is unchanged.
- [ ] Apply again, then click **Withdraw** before anyone approves. Status **Withdrawn**.
- [ ] Choose a Sunday only. It says the dates are all weekends or holidays, and **Submit application** is greyed out. Nothing goes to the manager.
- [ ] Apply for 20 days of Casual Leave. It says not enough balance, and Submit is greyed out.
- [ ] Apply for Sick Leave for 3 days without a file. It asks for evidence, and Submit stays greyed out until a file is chosen.
- [ ] Tick **Half day** for one free date. It charges 0.5.

### B4. What the manager sees

- [ ] MANAGER, **Leave > Team leave requests**: the filter starts on **All** and waiting requests are on top.
- [ ] MANAGER, **Leave > Team leave calendar**: approved leave shows on its date. Waiting leave has a dashed border.

### B5. Leave setup (HR, Leave > Setup)

Just open each page and check it loads and shows data.

- [ ] Leave types: Casual, Sick, Leave Without Pay
- [ ] Holiday calendar: Christmas Day, 25 Dec 2026
- [ ] Work schedules: General Shift
- [ ] Leave plans: Standard Leave Plan
- [ ] Plan rules: days for each leave type
- [ ] Assignment rules: under **Test an employee** choose Li Wei. It shows the plan that applies.

### B6. Add days to a balance

1. HR, **Leave > Balance adjustments**: Employee Li Wei, Leave type Casual Leave, Change **Add days**, Days 1, a reason. Click **Send for approval**.
2. The list below shows it as waiting. HR cannot approve their own.
3. SUPER, **Workspace > My approvals**: approve it.
4. HR, **Leave > Leave balances**, Li Wei: the Casual Leave card shows 1 more day **left** and **Total** is 1 higher. History shows **Days added by HR**, +1 day.

- [ ] Balance went up by 1.

### B7. Export (HR)

- [ ] **Leave > Team leave requests > Export CSV** downloads a file without the private reasons.
- [ ] **Leave > Leave balances > Export CSV** downloads a file.

### B8. Cover while the approver is away (skip on a Sunday or holiday)

1. HR, **Approval Workflows > Approval delegation > + Create Delegation Rule**: turn on **Sync automatically with Approved Leave**, Primary Approver Rahim Ahmed, Delegate To Tanvir Hasan, **Save Rule**.
2. MANAGER, **Leave > My leave**: apply for leave **for today**.
3. SUPER, **Workspace > My approvals**: approve the manager's leave.
4. EMPLOYEE: apply for leave on a free working day (Leave Without Pay for a January date).
5. DEPT, **Workspace > My approvals**: Li Wei's request is there, marked **covering for Rahim Ahmed**. Approve it.
6. HR: on the delegation page, **Switch off** the rule.

- [ ] The delegate could approve.

---

## Part C. Step 2: Daily attendance

Do C1 to C7 in order. Quoted text is what the screen says. **Your numbers, times and dates will differ**; the wording and the statuses should match.

### C1. The attendance rule

**Sign in:** HR. **Go to:** Attendance > Setup > Attendance policies.

A rule called **Standard Office** is already there, starting on 01 Jan 2027. Click **Edit** on it (or **+ Add** if it is missing) and make it say:

| Field | Put |
|---|---|
| Name | Standard Office |
| Effective from | 1 November 2026 |
| Late grace / Early exit grace | 10 / 10 |
| Required net minutes a day | 480 |
| After too many late days | Leave deduction |
| Late days in a month | 5 |
| How often | Every time the number is reached |
| Days to deduct | 1 |
| Leave type to deduct from | Casual Leave |
| For each absent day | Unpaid day (payroll adjustment) |
| Status | Active |

**Save.** You should see:

- [ ] "Saved."
- [ ] A card **Standard Office**, "Starts on 01 Nov 2026.", with **Late after** 10 min, **Early exit after** 10 min, **Full day** 8 h, **Half day** 4 h.
- [ ] **Late penalty:** "Every 5 late days: 1 day of Casual Leave". **Absent day:** "Unpaid day (payroll adjustment)". **Given to:** "1 assignment rule".

Now click **Test rules** on the card:

| Put | You should see |
|---|---|
| One day: shift starts 09:00, check in 09:11 | **Late**, "11 min after the start. Only 10 min is forgiven, so this day counts as late." |
| check in 09:05 | **On time** |
| One month: 10 late days | "10 late days in a month: 2 days of Casual Leave will be proposed for deduction." |

Test rules saves nothing. It only shows what the rule would do.

### C2. Give the rule to Li Wei only

**Sign in:** HR. **Go to:** Attendance > Setup > Attendance assignment.

There is already one rule that matches **Everyone**. Click **Edit** on it (or **+ Add** if the list is empty):

- Policy: **Standard Office**
- **One employee only: Li Wei**
- Effective from: **1 November 2026**
- Location: **Anywhere**

**Save.** Leaving "One employee only" on **Any** would mark every employee absent.

- [ ] "Saved." The row reads: Priority 0, Standard Office, Anywhere, Matches **one employee**, 01 Nov 2026, Employees **1**, **Active**.
- [ ] Under **Test an employee** choose Li Wei: "Li Wei: Standard Office · General Shift, 09:00 to 18:00 · Anywhere".

Because the rule starts in the past, Li Wei now shows **Absent** on earlier working days of the last month. That is expected: there are no punches for those days.

### C3. Office network check (do this before checking in)

| # | Sign in | Go to | Do this | You should see |
|---|---|---|---|---|
| 1 | HR | Attendance > Setup > Attendance locations | Write down the line **Your own address right now** (on your computer usually `127.0.0.1`). | The address |
| 2 | HR | same | **+ Add**: Name `Office Wi-Fi`, method **Web, office network only**, addresses `192.0.2.0/24`, Save. | "Saved.", a row with that network, Status Active |
| 3 | HR | Attendance assignment | **Edit** the rule, Location **Office Wi-Fi**, Save. | Location column says Office Wi-Fi |
| 4 | EMPLOYEE | Attendance > Check in and out | Just look. | "You can only check in from the office network. If that is not possible today, ask for a correction." **No Check in button.** |
| 5 | HR | Attendance locations | **Edit** Office Wi-Fi, replace the address with the one from step 1, Save. | "Saved." |
| 6 | EMPLOYEE | Check in and out | Refresh. | The **Check in** button is there. |

- [ ] Blocked with a wrong address, allowed with the right one.

**No block, or no button?** The block only works once C1 and C2 are done, because a rule that has not started yet is ignored. And if Li Wei already checked out today, the **Check in** button returns tomorrow; do step 6 and C4 then.

### C4. Check in and out

**Sign in:** EMPLOYEE. **Go to:** Attendance > Check in and out.

On the right you see **Today's shift**: General Shift, 09:00 to 18:00, Office Wi-Fi, Standard Office, "10 min late grace · 10 min early grace".

| Click | Message | Status under the timer | Added under Today's punches |
|---|---|---|---|
| (nothing yet) | | "Not checked in yet" | "Nothing recorded yet." |
| **Check in** | "You are checked in." | "Working", the timer counts | Check in, time, Office |
| **Take a break** | "Your break has started." | "On a break", the timer stops | Break started |
| **Resume work** | "You are back at work." | "Working" | Work resumed |
| **Check out**, then OK | "You are checked out." | "Checked out. See you next time." | Check out |

- [ ] All five lines match.
- [ ] **My attendance history:** today is listed with your check-in and check-out times. **Details** shows the punches.

Which status today gets:

| What you did | Status |
|---|---|
| Checked in after 09:10 | **Late** |
| On time, checked out before 17:50 | **Early exit** |
| On time, stayed to the end, but under 8 hours of work | **Insufficient hours** |
| On time and full day | **Present** |
| You were on approved leave that day | **Present**, note "Worked while on approved leave" |
| Sunday or holiday | **Present**, note "Worked on a weekly off" or "Worked on a holiday" |

### C5. Fix a wrong day

| # | Sign in | Go to | Do this | You should see |
|---|---|---|---|---|
| 1 | EMPLOYEE | Attendance > My attendance history | Find a recent day marked **Absent** and click **Correct**. | A box "Request correction" with that date |
| 2 | EMPLOYEE | same | What happened: **Device failure**, check in 09:00, check out 18:00, a reason, **Send for approval**. | "Correction sent for approval." Under **My corrections**: Original "No punches · Absent", Proposed "09:00 to 18:00", **Pending** |
| 3 | MANAGER | Attendance > Attendance corrections | Click **Approve**. | A card for Li Wei with the same details; after approving, "Approved." |
| 4 | EMPLOYEE | My attendance history | Refresh. | That day is **Regularized**; the correction says **Approved** |
| 5 | EMPLOYEE | same | Correct **another** Absent day the same way. | Pending |
| 6 | MANAGER | Attendance corrections | Click **Reject** with the reason box empty. | "Say why, so the employee knows." |
| 7 | MANAGER | same | Type `No proof`, **Reject**. | "Rejected." |
| 8 | EMPLOYEE | My attendance history | Refresh. | The day is still **Absent**; the correction says **Rejected**, note "No proof" |

- [ ] All rows match.

If no day is marked Absent, run `php artisan attendance:close` once and refresh.

### C6. Work from home

| # | Sign in | Go to | Do this | You should see |
|---|---|---|---|---|
| 1 | EMPLOYEE | Attendance > Work from home | **+ Ask for work from home**: a future working day without leave (for example 4 January 2027), a reason, **Send for approval**. | "Request sent for approval.", a row **Pending**, Working days 1 |
| 2 | MANAGER | Attendance > Work from home requests | **Approve**. | A card with the date, the reason and who else is at home; then "Approved." |
| 3 | EMPLOYEE | Work from home | Refresh. | Status **Approved**, with a **Cancel** button |
| 4 | EMPLOYEE | same | Ask for the same day again. | "You already have a request for some of these dates." |
| 5 | EMPLOYEE | same | Pick a Sunday only. | "These dates are all weekends or holidays." **Send for approval** is greyed out. |
| 6 | EMPLOYEE | same | Pick a day on which you have leave. | "You asked for leave on some of these dates." |

- [ ] All rows match.

On the approved day itself, the check-in page lets you choose **Working from home**.

### C7. Attendance dashboard

The dashboard opens on **today**. Change From and To to see other days.

| Sign in | You should see |
|---|---|
| MANAGER | Four cards (**Present or regularized, Late, Absent, Other exceptions**), **Days by status**, **Not checked in today**, and only Engineering people. **No Export CSV button.** |
| HR | The same for everyone, plus **Export CSV**, which downloads a file. |

- [ ] MANAGER: set From to the 1st of this month. Li Wei's days appear, and **Details** opens one.
- [ ] HR: **Export CSV** downloads.

---

## Part D. Step 4: Attendance machines

Do this before month end, because it gives you a full November. **Sign in:** HR, unless it says otherwise.

### D1. Set up the machine

1. **Attendance > Setup > Attendance locations > + Add**: Name `Dhaka HQ`, method **Attendance terminal only**, Save.
2. **Attendance assignment**: **Edit** the rule, Location **Dhaka HQ**, Save.
3. **Attendance terminals > + Add**: Name `HQ entrance`, Location Dhaka HQ, time zone `Asia/Dhaka`, Save.

- [ ] Each one says "Saved."
- [ ] EMPLOYEE, **Check in and out**: "Your attendance is recorded by the terminal at your workplace, not on this page." There are no buttons.

### D2. Import a file

**Go to:** Attendance > Setup > Import terminal punches.

| # | Do this | You should see |
|---|---|---|
| 1 | Click **Download sample**. | A small CSV file showing the format |
| 2 | Terminal **HQ entrance**, choose `docs/checking/terminal-november-2026.csv`, **Check file**. | **0 new, 0 already there, 49 with a problem**. "Numbers nobody is linked to": 101 and 999. |
| 3 | Choose **Li Wei** for 101, leave 999 empty, **Save links**. | "1 terminal ID(s) linked." Then **47 new, 2 with a problem**: one unknown number (999) and one badly written time, both on purpose. |
| 4 | **Import new punches**, then OK. | "47 added, 0 already there, 2 not imported." A line under **Earlier files**, status **Imported**. |
| 5 | Choose the same file again, **Check file**. | **0 new, 47 already there, 2 with a problem**. Click **Cancel**. |
| 6 | Attendance > Setup > **Terminal IDs** | HQ entrance, 101, Li Wei (EMP-004) |
| 7 | **Attendance dashboard**, From 1 Nov to 30 Nov 2026 | Present or regularized **18**, Late **5**, Absent **1**, Other exceptions **1** (a missing check-out) |

- [ ] All seven rows match.

---

## Part E. Step 3: Month end

All as **HR**, in **Attendance > Month end**. Set **Month = November 2026** on every page.

### E1. Penalties (Violations and adjustments)

First write down Li Wei's Casual Leave **available** (**Leave > Leave balances**). Below it is called **N**.

| # | Do this | You should see |
|---|---|---|
| 1 | **Check this month** | "2 proposal(s) waiting for a decision." **Late arrivals**, 5 days, Leave deduction (Casual Leave), 1. **Absence**, 1 day, Payroll adjustment, 1. Both **Waiting for HR**. |
| 2 | **Check this month** again | Still only those two |
| 3 | **Monthly closing**: type a note, **Close month**, OK | "2 item(s) are still waiting for a decision. Decide them first." |
| 4 | Back here, **Review** on Late arrivals | The dates 2 to 6 Nov, the rule "5 late days", and N days available |
| 5 | **Approve and post** with the reason empty | "Write the reason for your decision." |
| 6 | Type a reason, **Approve and post**, OK | "Posted." Status **Posted**. |
| 7 | **Leave balances**, Li Wei | Casual Leave is **N minus 1**. History shows **Attendance penalty**, −1 day. |
| 8 | **Details** on the late one, type a reason, **Take back**, OK | "Taken back." Status **Reversed**. Casual Leave is **N** again. |
| 9 | **Check this month** | "1 proposal(s) waiting for a decision." (only the absence; the reversed one is not proposed again) |
| 10 | **Review** the absence, type a reason, **Approve and post**, OK | "Posted." Keep Payroll adjustment and 1 day, so there is something for payroll. |
| 11 | EMPLOYEE: **My attendance history**, November | **Penalties this month**: Late arrivals **Reversed** and Absence **Posted**, each with your reason |

- [ ] All rows match.

The employee's cards for November should read: Present **24**, Late or early exit **5**, Absent **1**, Leave or holiday **0**, Net hours **189.5**.

### E2. Close the month (Monthly closing)

| # | Sign in | Do this | You should see |
|---|---|---|---|
| 1 | HR | Look before closing | **Open**. Days counted **30**, Late **5**, Absent **1**, Missing check-out **1**. Every line under **Before closing** says **OK**. |
| 2 | HR | Type a note, **Close month**, OK | "The month is closed. It can be exported for payroll now." Badge **Closed**; History shows Closed, your name and note. |
| 3 | EMPLOYEE | My attendance history, November | "This month is closed. Corrections are possible only after HR reopens it." No correction buttons. |
| 4 | HR | Choose the month that is running now | "This month is not over yet." **Close month** cannot be clicked. |

- [ ] All four rows match.

### E3. Payroll file (Payroll handoff)

| # | Do this | You should see |
|---|---|---|
| 1 | Choose November | Items **1**, Adjustment days **1**. Li Wei, 1, Absence, a reference like AV-2, **Ready** |
| 2 | **Export payroll CSV** | A file downloads with the columns Employee ID, Employee, Period, Adjustment days, Type, Reference. Status **Exported**. |
| 3 | **Monthly closing**: **Reopen** with the reason empty | "Write a note first." |
| 4 | Type a reason, **Reopen**, OK | "The month is open again. Close it once more when you are done." |
| 5 | **Payroll handoff** | "This month is still open. Close it first, then export." Status "Month still open", export button greyed out. |
| 6 | Close November again, export again | **Exported** |

- [ ] All six rows match.

Approved unpaid leave of a closed month also appears here, so you may have more than one item if you took Leave Without Pay in that month.

### E4. Reports (Leave and attendance reports)

Choose each report for November 2026, with Name `Li Wei`.

| Report | You should see |
|---|---|
| Attendance summary | Days worked 24, Late days 5, Early exits 0, Absent 1, Missing check-out 1, On leave 0, Net hours 189.5 |
| Leave balances of the year | One line per leave type, the same numbers as **Leave balances** |
| Leave taken and requested | Your requests from Part B that fall in the chosen month (none is possible for November) |
| Violations and deductions | Two lines: Late arrivals **Reversed**, Absence **Posted** |

- [ ] The Department and Name filters work.
- [ ] **Export CSV** downloads a file.

---

## Part F. Who can see what

Sign in as each person, look at the left menu, then type a blocked address after your site address. A blocked page shows **403**.

| Who | Can open | Type this, expect 403 |
|---|---|---|
| EMPLOYEE | My leave, Check in and out, My attendance history, Work from home | `/attendance/dashboard`, `/leave/balances` |
| MANAGER and DEPT | The above, plus Team leave requests, calendar, balances, Attendance dashboard, corrections, work from home requests, reports (their own people) | `/attendance/payroll`, `/attendance/policies`, `/leave/adjustments` |
| HR EXEC | Every leave and attendance page. May edit leave and attendance setup, send balance adjustments for approval, import punches and run **Check this month**. No button to approve a penalty, close a month or export payroll. | none |
| AUDITOR | Every leave and attendance page, to look only. No button to add, approve or close anything for others. | none |
| HR | Everything | none |

- [ ] EMPLOYEE  - [ ] MANAGER  - [ ] DEPT  - [ ] HR EXEC  - [ ] AUDITOR

---

## Part G. Look and feel

| Do this | You should see |
|---|---|
| Narrow the browser window, or use a phone | No sideways scrolling; tables turn into cards |
| On a phone, tap a notification | The side menu stays closed |
| Click **中文** at the top, then **EN** | Menus, buttons and messages turn Chinese and back. Names you typed do not change. |
| Save, upload or export something | A loader with a percentage |
| HR, **Reporting & Admin > Import preview and results**: download the template, choose it, **Check file** | A preview appears |

---

## Part H. Going live

1. Back up the live database.
2. Put the new code on the server.
3. `php artisan migrate --force`
4. `npm ci` then `npm run build` (or upload the built `public/build` folder).
5. `php artisan optimize:clear`
6. Make sure the scheduler runs every minute (`php artisan schedule:run`). Without it: no absences, no 2027 leave days, no reminders.
7. Create the real policy and assignment with a start date of **today or later**. An older date marks people absent for the past.
8. Keep penalty actions on **No action** until management agrees.

## Not included

- Live connection to machines, GPS, face or fingerprint checks (need real devices; GPS also needs HTTPS).
- Overtime, holiday work pay, night shifts past midnight.
- Late days are counted per month only.
- Payroll gets days, not money.
- HR applying for leave for somebody.

If something does not match, note the part and number (for example **E1, 6**) and send a screenshot.
