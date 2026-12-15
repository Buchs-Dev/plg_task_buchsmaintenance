# Operations

## What a scan does

Each scan runs these steps in order:

1. **Take the lock.** Take the site-local lock (row `lock` in `#__buchsmaintenance_state`, valid for
   30 minutes). If another run holds it, log a warning and stop.
2. **Discover updates.** Refresh core and extension update information through Joomla's own
   updater (see [joomla-integration.md](joomla-integration.md)).
3. **Classify the scan:**
   - **complete**: every source answered.
   - **partial**: at least one update site, TUF or XML source failed.
   - **failed**: an exception occurred.
4. **Record observations.** Store one row per *identity + target version*. Only a **complete**
   scan marks rows that are no longer offered as resolved. A partial scan never produces a false
   all-clear; earlier offers stay listed with "last confirmed …".
5. **Check for repeated failures.** After *N* consecutive partial or failed scans (default 3), send
   one "Update check failing" mail. It repeats at most every 7 days, and the counter resets after a
   complete scan.
6. **Send alerts.** Mail one alert for every security-classified update not yet alerted at its
   current severity. A higher severity or a new target version triggers a new alert. Unknown
   severity is alerted immediately only if that option is on.
7. **Send the digest** when it is due (default every 7 days, and on the first scan that finds
   updates). It lists every outstanding update, whatever its severity. If nothing is outstanding,
   no digest is sent.
8. **Prune** resolved rows older than the retention period (default 90 days).

Nothing is ever installed.

## Seeing the result of a run

The plugin returns its log lines as the task output. You can read them in three places:

- the **Run Task** dialog in System → Scheduled Tasks;
- Joomla's scheduler notification emails. Open the task → **Notifications**: *Task Failure* (keep
  on) and, during the pilot, *Task Success*. The lines appear at the bottom of the mail;
- the log file `administrator/logs/task_<id>.log.php`, if *Individual Task Logs* is enabled on the
  task's Advanced tab.

## Mail delivery semantics

- An item is marked as notified **only after the mailer accepted the message**. Accepted does not
  mean delivered. Check a recipient inbox with the test task after changing mail settings.
- Transient mailer errors are retried twice within the run, after 2 s and then 5 s. After that,
  retries happen on later runs with backoff: 1 h, 2 h, 4 h, 8 h, 16 h, then 24 h.
- After 8 failed attempts the alert is no longer retried. It stays in the digest and an error is
  logged on every run.
- "Mail disabled in Global Configuration" is permanent and is not retried.
- A run with any mail failure, or a failed discovery, ends with status KNOCKOUT. This is visible in
  the scheduler. A partial discovery ends OK with warnings in the task log.

## Reading an email

| Field | Meaning |
|---|---|
| Installed → available | Version from the extension manifest → version offered by the update server |
| Security classification | *Security update: low/medium/high/critical* comes from the vendor's `<security>` metadata. *Unknown* means no metadata, which is **not** evidence the update is harmless. Joomla core is always Unknown; read the linked release notes |
| Review link | Opens the native Joomla screen (core: Joomla Update; extension: Extensions → Update filtered to that extension). Log in first if needed; the link survives login |
| Identity | Stable key for exclusions: `type\|element\|folder\|client` |
| Last confirmed … | The latest check could not confirm this item, because a source failed. This is the last known state |
| Major Joomla upgrade | Never apply directly. Plan it, test it on staging and follow the official migration notes |

## Applying an update (manual, native)

1. Confirm a recent, **restorable** files + database backup, e.g. an Akeeba Backup run from today
   that you know how to restore. Phase 1 does not check this for you.
2. Follow the link and log in as an administrator with update permissions.
3. Core: Joomla Update runs its pre-update checks; follow them. Extensions: select the row and
   choose Update.
4. Afterwards:
   - check System → Maintenance → Database;
   - open the homepage and a few key pages;
   - log in to the administrator.

   These checks do not prove that everything works.
5. The next scan sees the new version and marks the item resolved. This is an *observed version
   change*, not a plugin-confirmed install.

## Restore and escalation

There is no automatic rollback.

- If the site or administrator stops working after an update, restore the backup taken in step 1:
  - Akeeba Backup: use Kickstart or the restore option.
  - cPanel: use the hosting backup restore.
- Then disable the problem extension or pin the core version until the vendor fixes it. Add an
  exclusion if the notifications should pause.
- If the site cannot send mail after a fatal error, no mail will arrive. Missing mails are not proof
  that the site is healthy. Watch for the weekly digest and the failure alert.
- Escalate to the hosting provider (server/PHP errors), the vendor (extension errors) or the
  Joomla forum and security team (core).

## Troubleshooting

| Symptom | Check |
|---|---|
| No mails at all | Task log. Global Configuration → Mail. Run the test task. Is cron running (`scheduler:list` shows the last run)? |
| "No valid maintenance recipients" | Recipients field: addresses separated by commas or new lines |
| "No site URL configured" | Set Site URL in the task (required for CLI) |
| Discovery partial every day | Task log shows the failing update site (URLs are removed). Check System → Update Sites and the vendor licence or download key in that extension's options |
| Lock warning | A previous run is still running or crashed. The lock expires after 30 minutes |
| Duplicate core mails | Disable the core "Joomla Update Notification" task after verifying this plugin |

## Known limitations

- Joomla keeps only the latest compatible release per extension. Since 6.2 it stores the highest
  severity among newer releases, but only if the vendor lists them. An unflagged newer release can
  still hide an older security fix. This is not a vulnerability scanner.
- Extensions without an update server, extensions on disabled update sites, and licence-gated feeds
  that answer "no update" are invisible to Joomla and therefore to this plugin.
- Joomla core publishes no machine-readable severity, so core updates are always "Unknown".
- The `eid:` filter on the update list is stored in the admin user's session. Clear the search box
  to see all updates again.
