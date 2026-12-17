# MEPCOM HRMIS user manual: Adjutant

## Who this is for

This manual is for Adjutants. In MEPCOM HRMIS you:

- record Coast Guard awards and decorations and Coast Guard schooling in members' Statement of Information (SOI);
- correct a submitted SOI, or reopen it so the member can correct it;
- see and decide leave, manage leave credits and record deployments for the members of your command or unit.

You work in the admin console. You see only approved members whose current assignment in the personnel master is in your command or unit (and the units under it). If a member is missing, HR has not recorded their assignment yet.

A note on rules: this manual explains how the system works. Award authorities, leave entitlements, day limits and credit amounts come from the PCG directives and HR.

## Contents

1. Sign in with the one-time code
2. Choose your own password
3. Find a member
4. Record Coast Guard awards and decorations
5. Record Coast Guard schooling
6. Remove an entry
7. Correct a submitted SOI (Edit SOI)
8. Reopen an SOI for the member
9. Leave for your unit
10. Leave credits and deployments
11. Troubleshooting and FAQ
12. Getting help

## 1. Sign in with the one-time code

1. Open `/adjutant/login`. The page says "For Adjutants".
2. Type your email and password and click **Sign in**.
3. Enter the second step:
   - **Emailed code** (the usual setup): the page **Check your email** opens. Type the 6-digit **Sign-in code** and click **Verify**. It works once and expires after a few minutes. If it does not arrive, check spam and click **Didn't get it? Send a new code** (once a minute).
   - **Authenticator app** (if your office uses it): at your first sign-in, scan the code on **Set up your authenticator** with an authenticator app and click **Turn on two-factor sign-in**. Keep the **recovery codes** shown once in a safe place, not on the same phone. Afterwards, enter the current 6-digit code at each sign-in.
4. The page **Coast Guard awards and schooling** opens.

To sign out, open the account menu at the top right and click **Sign out**.

## 2. Choose your own password

Your account is created with a temporary password sent by email. Nobody else sees it.

1. Sign in with it and complete the second step.
2. On **Choose your password**, type a **New password**: at least 12 characters, with letters and numbers, not a common password or your name or email, different from the temporary one.
3. Type it again and click **Save and continue**.

No other page opens until you do this.

## 3. Find a member

The menu section **Statement of Information** has **CG awards and schooling** and **SOI submissions**.

1. Open **CG awards and schooling**.
2. Type a **Name or serial number** and click **Search** (**Clear** resets the search).
3. The list shows each member's name, serial number, unit, and how many CG awards and CG schooling entries are recorded.
4. Click the member's name to open their page.

## 4. Record Coast Guard awards and decorations

What you add appears in the member's SOI right away, under **1. Coast Guard, a. Awards and Decorations** (step 6). Members cannot change these entries.

1. On the member's page, go to **Awards and decorations**.
2. Choose the **Award or decoration** from the list. Only the listed types are accepted.
3. Type the **Authority**, for example "General Orders No. 123, s. 2026".
4. Click **Add award**.

The award appears in the table with the authority and when it was recorded.

## 5. Record Coast Guard schooling

Schooling appears in the member's SOI under **3. Trainings / Seminars, a. Coast Guard** (step 4).

1. On the member's page, go to **Coast Guard schooling**.
2. Choose the **Training type**: Advance Training, Strategic Training or PCG Admiral Staff Course.
3. Type the **Course**, the **Authority (order)**, the **School / provider** and the **Period** (for example "06 Jan – 28 Feb 2026"). Add **Remarks** if needed.
4. Click **Add schooling**.

## 6. Remove an entry

1. In the awards or schooling table, click **Remove** on the entry.
2. Confirm.

You can remove only entries recorded through this page. Older entries the member typed before Adjutant records began show "Entered before Adjutant records began" in the SOI and have no **Remove** button; if one is wrong, contact HR. Every addition and removal is recorded in the audit log.

## 7. Correct a submitted SOI (Edit SOI)

Once a member submits the SOI, it is read-only for them. You can correct it yourself.

1. Open **SOI submissions**.
2. Use the tabs **Submitted** and **Not submitted**, or search by **Name or serial number**.
3. Click **Edit SOI** on the member's row.
4. The member's own six-step form opens, never locked for you. The top says whether the member submitted it.
5. Make the corrections. Each **Next step** saves the step you are on. On step 6, click **Save changes**.

The SOI stays submitted (and locked for the member). Each saved step is recorded in the audit log.

You cannot change these in the editor:

- **Current rank**: it changes only through a promotion recorded by HR.
- **Coast Guard awards and schooling**: manage them on the member's **CG awards and schooling** page (sections 4 to 6).

## 8. Reopen an SOI for the member

Reopen when the member should make the corrections and submit again.

1. Open **SOI submissions**.
2. On the member's row, type the **Reason**, for example "wrong date of appointment". It is required.
3. Click **Reopen** and confirm with **Reopen SOI**.

### What locks and why

A submitted SOI is locked so that HR and the unit work from a confirmed record. Reopening unlocks all six steps for the member. The member gets a notification "Your SOI is open for corrections" with your reason, and must submit again; the SOI locks again when they do. Your reason is recorded in the audit log.

## 9. Leave for your unit

The menu section **Leave** has **Leave requests**, **Leave credits**, **Readiness**, **Leave summary** and **Deployments**. Your awards page also shows a leave card with what is waiting.

Unit checkers normally decide their unit's leave. You can decide any request in your scope.

1. Open **Leave requests**. Filter by **Unit** or **Name or serial number** and click **Show**.
2. For a waiting request, click **Approve**, or write a **Note to the member** (required to decline) and click **Decline**, then confirm.
3. Click **Print leave form** to print a request.

The member gets a notification and an email. Leave types that use credits can be approved only if the member has enough credits. Health and personal leave types show to other members only as "On leave".

**Readiness** shows strength, available, on leave, deployed and in training for a chosen day; click a number to see who. **Leave summary** shows the month by unit and by type, with a CSV download (reasons are never included; downloads are audited).

## 10. Leave credits and deployments

### Leave credits

1. Open **Leave credits** and click a member.
2. Use **Set the opening balance** (ordinary leave credits from the leave card, with the **As of** date), **Add RNR days**, or **Adjust credits** (with a reason).

To set many opening balances at once, use the import: download the template, fill in **days** and **as_of**, upload it with **Check the file**, check the preview, then **Import**. Nothing is saved until you confirm, and the file is not stored.

The monthly credit and yearly allowances come from the PCG directive and HR.

### Deployments

1. Open **Deployments**.
2. Under **Record a deployment**, choose the member and the kind (Sea duty, Deployment, Detail / temporary duty), type where, enter **From** and (if ended) **To**, and optionally RNR days to add. Click **Record deployment**.
3. To end one, enter **Ended on** on its row, optionally RNR days to add, and click **Save**.

## 11. Troubleshooting and FAQ

**A member is not in my list.**
Only approved members with a current assignment in your command or unit are shown. Ask HR to record the member's assignment in the personnel master.

**The award I need is not in the list.**
Only the listed award types are accepted. Contact HR to have the list reviewed.

**The member says their rank is wrong.**
Rank changes only through a promotion recorded by HR. Refer the member to HR.

**I cannot remove an old award.**
It was entered by the member before Adjutant records began. Contact HR.

**Should I edit or reopen?**
Edit when the correction is small and you have the source document. Reopen when the member must supply or confirm the information.

**The sign-in code does not arrive.**
Check spam and ask for a new code after a minute. If you have recovery codes, you can enter one instead. If you lost access to your authenticator, ask the super admin to reset your two-factor sign-in.

## 12. Getting help

1. **Help page**: open `/admin/help` for this manual inside the system.
2. **Support ticket**: open `/admin/support` to report a problem or ask for help, and follow the answer there.
3. **HR office**: for policy questions, award authorities, member assignments and account access, contact HR or the super admin.
