# Pilot checklist: buchs.dk and buchslabels.dk

Nothing may be deployed to production without explicit approval (spec §13.5). Work through
sections 1–4 on **staging copies** first.

## 0. Before you start

- [ ] Staging copy of each site, with a backup you have **restored successfully** at least once.
- [ ] Joomla version ≥ 6.2.0 and CLI PHP ≥ 8.3. Record both for each host.
- [ ] Outgoing mail works (Global Configuration → Mail → Send Test Mail).
- [ ] Record the current state of:
  - the core "Joomla Update Notification" task (enabled? recipients?);
  - Joomla Update → Options → Automated Updates;
  - the list of disabled update sites.

## 1. Install

- [ ] Install `plg_task_buchsmaintenance.zip` and enable the plugin.
- [ ] System → Maintenance → Database shows no problems for the plugin.
- [ ] Both tables exist (`#__buchsmaintenance_observations`, `#__buchsmaintenance_state`).

## 2. Configure and verify mail

- [ ] Create the *Send test email* task (manual), click Run Test, and confirm the mail arrives.
- [ ] In the test mail, both links open the administrator, including through the login screen.
- [ ] Create the *Check for updates* task (24 h). Set Site URL to the staging URL for now.
- [ ] Set up the cPanel cron for `cli/joomla.php scheduler:run --all` with the verified PHP binary.
- [ ] After the first cron run, the task log shows `Discovery complete` and the next run time is
      set.

## 3. Behaviour on staging

- [ ] With an outdated extension installed (e.g. an older JCE ZIP), the digest arrives and lists
      it. The review link opens Extensions → Update filtered to it.
- [ ] Run Test again: no duplicate mail.
- [ ] Install the update through the native screen. The next scan resolves it, and the item is
      gone from the next digest.
- [ ] Failure path: temporarily add an update site that returns 404, or disable networking for
      PHP.
  - The task log shows `Discovery partial`.
  - After 3 runs a single "Update check failing" mail arrives.
  - Restore the site, and the counter resets.
- [ ] Security path (optional): use a test update server XML with `<security>3</security>` for a
      test extension. One "Security updates" mail arrives, and it is not repeated.
- [ ] Danish mail: set Email language = Dansk and Run Test.
- [ ] Switch the site template and Run Test. The behaviour is unchanged (no template dependency).
- [ ] Uninstall and reinstall. The tables are kept, and alerts are not repeated.

## 4. Feedback (spec §13.3)

- [ ] Are the native update screens enough, or is the Phase 2 review/approval UI needed? Record the
      decision here.

## 5. Production (only after approval)

- [ ] Install separately on buchs.dk and on buchslabels.dk.
- [ ] Set Site URL to the production URL and the real recipients.
- [ ] Run the test task, then a scan. Verify the cron run.
- [ ] Leave the core notification task on for one full digest cycle, then disable it.
- [ ] Confirm unattended installation stays off: automated core updates off if semi-automatic
      management is wanted, never changed silently.
- [ ] Record the outcome and dates in this file or in the release notes.

## Rollout to customer sites

Repeat sections 0–2 and section 5 for each site: one ZIP install, one test task and one scan task,
with that site's own URL and recipients. No central infrastructure is needed.
