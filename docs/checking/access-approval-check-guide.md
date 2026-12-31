# HRMS check guide: roles and approvals

Go from top to bottom. Later tests use what earlier ones set up. Tick each box when you see the result.

---

## Before you start

### 1. Run the last update

In the project folder:

```powershell
php artisan migrate
```

Then open the app on your computer as you normally do. Do **not** run these tests on the live server, because they create records.

### 2. Who to sign in as

| Short name | Email | Person |
|---|---|---|
| **SUPER** | admin@example.com | Demo Admin (also acts as HR Manager) |
| **HR** | hr.admin@example.com | Farhana Islam, HR Administrator |
| **MANAGER** | manager@example.com | Rahim Ahmed, Li Wei's manager |
| **EMPLOYEE** | li.wei@example.com | Li Wei |
| **DEPT** | dept.manager@example.com | Tanvir Hasan, Department Manager |
| **HR EXEC** | hr.executive@example.com | Nusrat Jahan, HR Executive |
| **AUDITOR** | auditor@example.com | Sadia Karim, Auditor |

Passwords are the demo ones in `database/seeders/DatabaseSeeder.php` and `DemoRolesSeeder.php`.

**Tip:** keep SUPER in your normal window and use a private window for the others. To sign out, use the icon at the bottom left, next to the name.

### 3. Good to know

- Li Wei has **0 days** of Casual and Sick Leave. Use **Leave Without Pay** until Test 10 adds days.
- Every approve and reject needs a written reason.
- If a date is refused because it is a holiday or a day off, pick the next working day.

---

## Part A. Look around (SUPER)

### Test 1. The new menu

1. Sign in as **SUPER**.
2. Open **Access & Approval** in the left menu.

- [ ] You see: Overview, Employee Access, Roles & Permissions, Approval Workflows, Approval Monitoring, Audit & History.
- [ ] Under **Workspace** you see **My Approvals** and **My Requests**.

3. Open **Overview**.

- [ ] Four totals: employees, active roles, published workflows, open exceptions.
- [ ] A setup checklist and a **Needs attention** list.

---

## Part B. Leave approval from start to end

### Test 2. Two approval levels

1. **EMPLOYEE**: **Leave > My leave > + Apply for leave**.
2. Choose **Leave Without Pay**, from and to **11 Jan 2027**, reason "Family event". Click **Submit application**.
3. Open **Workspace > My Requests**.

- [ ] The request is pending and is with Rahim Ahmed, level 1.

4. **MANAGER**: **Workspace > My Approvals**. Click **Approve** with the reason box empty.

- [ ] Refused: "Write the reason for your decision first."

5. Write "OK" and click **Approve**.

- [ ] "Approved. It goes on to the next level."

6. **HR**: **My Approvals**, write "OK", **Approve**.

- [ ] "Approved. The requester has been told."
- [ ] **EMPLOYEE** sees it as approved in My Requests.

### Test 3. Ask a question and get an answer

1. **EMPLOYEE**: apply for **12 Jan 2027** (same leave type).
2. **MANAGER**: in My Approvals, write "Who covers for you?" and click **Request information**.

- [ ] "Question sent. The request comes back once they answer."

3. **EMPLOYEE**: in My Requests you see the question. Write "Rafi does" and click **Resubmit**.

- [ ] "Sent again. The approval starts from the first level."

### Test 4. Reject, then create a new one

1. **MANAGER**: in My Approvals, write "Busy week" and click **Reject** on the 12 Jan request.
2. **EMPLOYEE**: open My Requests.

- [ ] It shows as rejected, with the reason.
- [ ] There is a **Create new request** button.

### Test 5. Withdraw and drafts (EMPLOYEE)

1. Apply for **13 Jan 2027** and submit.
2. In My Requests, write "Plans changed" on that request and click **Withdraw**.

- [ ] "Request withdrawn."

3. Apply for **14 Jan 2027**, but click **Save draft**.

- [ ] My Requests shows the draft with **Continue** and **Delete draft**.
- [ ] MANAGER does **not** see it in My Approvals.

---

## Part C. Stuck requests and cover

### Test 6. Approval Monitoring

1. **EMPLOYEE**: apply for **19 Jan 2027** and submit.
2. **SUPER**: **Access & Approval > Approval Monitoring**. Click **Details** on that request.
3. Write the reason "Manager is away", choose **Tanvir Hasan** and click **Reassign**.

- [ ] "Given to Tanvir Hasan. They have been told."

4. Open **Details** again, write "Too slow", click **Escalate now**.

- [ ] The request is now with the HR Administrator.

5. Open **Details** again, write "Urgent", click **Override current level**.

- [ ] Only level 1 is approved. The request is now at level 2 with HR.

### Test 7. Delegation (cover while away)

1. **MANAGER**: **My Approvals > My delegation > New delegation**.
2. Delegate to **Tanvir Hasan**, process **Leave Application**, reason "Annual leave", from today for 30 days. Click **Save delegation**.

- [ ] "Delegation saved."

3. **EMPLOYEE**: apply for **18 Jan 2027**.
4. **DEPT**: open My Approvals.

- [ ] The request is there, and DEPT can approve or reject it.

5. **MANAGER**: click **Revoke** on the delegation so it does not affect later tests.

---

## Part D. New employee, profile change, leave balance

### Test 8. A new employee needs approval before getting a login

1. **SUPER**: **Onboarding & Profile > Add employee**.
2. Name "Test Newhire", work email `test.newhire@example.com`, department **Engineering**, reporting manager **Rahim Ahmed**, and fill the other required fields. Keep "create login" on. Save.

- [ ] "Sent for onboarding approval. The login is created and emailed once it is approved."
- [ ] Test Newhire cannot sign in yet and is not listed in Employee Access.

3. **MANAGER**: approve in My Approvals.
4. **HR**: approve in My Approvals.

- [ ] The login now exists and Test Newhire is in Employee Access.
- [ ] **SUPER** can read the invitation in **Reporting & Admin > Sent emails**. **HR** sees that it was sent but not its text.

### Test 9. Employee changes their own details

1. **EMPLOYEE**: **My profile > Edit Personal Profile**, change the personal phone, click **Send change request to HR**.
2. **HR**: **Onboarding & Profile > Profile correction requests**. Tick the change, write a reason, click **Approve Selected**.

- [ ] The new phone shows on the profile only after the approval.

### Test 10. Adding leave days

1. **HR**: **Leave > Balance adjustments**. Choose Li Wei, **Casual Leave**, 5 days, reason "Opening balance". Click **Send for approval**.

- [ ] It is waiting for the HR Manager.

2. **SUPER**: approve it in My Approvals.

- [ ] It is approved and Li Wei has 5 days of Casual Leave.

(Only one approval is needed here: the second level is HR, and HR sent the request, so they cannot approve it.)

---

## Part E. Who can do what (SUPER)

### Test 11. Give and remove a role

1. **Access & Approval > Employee Access > Manage access** on **Li Wei**.
2. **Role to assign**: Auditor. **Expiry**: 10 days from today. Click **Assign role**.

- [ ] "Auditor assigned to Li Wei."
- [ ] Li Wei now has Employee and Auditor, and EMPLOYEE sees more menu items after a refresh.

3. Click **Remove** next to Auditor.

- [ ] "Role removed." The extra menu items are gone.

### Test 12. Suspend a login and record a change

1. **Manage access** on **Test Newhire**. Click **Suspend login** and confirm.

- [ ] "Test Newhire can no longer sign in."

2. Click **Employee lifecycle**, choose **Manager change**, pick another manager, today's date, a reason. Click **Save change**.

- [ ] "Manager change recorded."

### Test 13. Change what a role can do

1. **Access & Approval > Roles & Permissions > Configure** on **Line Manager**.
2. On the **Permissions** tab, find **Leave & attendance reports**, tick **View**, set **Data scope** to **Direct reports**, click **Save role**.

- [ ] The version number goes up.
- [ ] **MANAGER** now has **Attendance > Leave and attendance reports** after a refresh.

3. Untick it and save again.

- [ ] The menu item is gone for MANAGER. **Version history** lists each save.

### Test 14. Preview someone's access

1. **Overview > Preview access**. Choose **Rahim Ahmed**, then the employee **Li Wei**.

- [ ] You see what Rahim may do with Li Wei's records. Nothing is changed.

---

## Part F. Change the approval setup (SUPER)

### Test 15. Levels and publishing

1. **Access & Approval > Approval Workflows > Configure approval** on **Leave Application**.
2. Click **Remove level** on level 2, then **Publish**.

- [ ] A new version number. New leave requests need only the manager.
- [ ] Requests sent earlier keep their two levels.

3. Click **Add approval level**, approver **HR Administrator**, **Publish** again.

- [ ] Two levels again, and **Version history** shows both.

4. Open the **Test workflow** tab and choose **Li Wei**.

- [ ] It lists who would approve each level. No request is created.

### Test 16. Switch approval off and on

1. On the **Approval Workflows** list, set Leave Application to **Disabled**.
2. **EMPLOYEE**: try to apply for **20 Jan 2027**.

- [ ] "Leave Application is switched off. No new requests can be sent."

3. **SUPER**: set it to **Direct processing**. **EMPLOYEE** applies again.

- [ ] Approved at once, with no approver.

4. **SUPER**: set it back to **Approval required**.

### Test 17. History

1. **Access & Approval > Audit & History**.

- [ ] Your role changes, approvals and workflow changes are listed with who did them and when.

---

## Part G. The other roles

### Test 18. What each role must not be able to do

- [ ] **EMPLOYEE**: no **Access & Approval** group and no **Add employee**.
- [ ] **MANAGER**: cannot assign roles or change workflows.
- [ ] **HR**: can watch Approval Monitoring, but has no **Override current level**.
- [ ] **HR EXEC**: can prepare records but cannot approve or publish.
- [ ] **AUDITOR**: can look, with no buttons that change anything.

### Test 19. Chinese

1. Click **中文** at the top right and open a few of the new screens.

- [ ] Menu and screen text is in Chinese. Click **EN** to go back.

---

## If something does not match

Note the test number, who you were signed in as, and take a screenshot.

## Where this differs from the prototype

- Employees cannot create employees.
- Nobody can approve their own request, and this cannot be switched off.
- Only the Super Admin can read the text of sent emails, because it holds temporary passwords.
- Salary and bank permissions are listed but do nothing yet, because the app stores no such data.
- Only leave requests can be saved as drafts.
- A person needs a login before you can give them a role.
