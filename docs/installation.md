# Install, configure, upgrade, uninstall

## Requirements

- Joomla 6.2.0 or later. Developed against 6.2.2.
- PHP 8.3 or later.
- MySQL/MariaDB or PostgreSQL.
- Working outgoing mail in Global Configuration → Server → Mail.

The installer refuses older Joomla or PHP versions. It also refuses downgrades.

## Install

1. Download `plg_task_buchsmaintenance.zip` from the GitHub release.
2. Go to System → Install → Extensions and upload the ZIP. Install from URL also works.
3. Go to System → Manage → Plugins, search for "Buchs Maintenance" and **enable** it. Joomla
   installs third-party plugins disabled, and nothing runs until you enable the plugin and create a
   task.

Installing creates two tables, `#__buchsmaintenance_observations` and
`#__buchsmaintenance_state`. No template, core file or other extension is changed. Installation is
the same on buchs.dk and buchslabels.dk, whichever template each site uses.

## Create the tasks

System → Manage → Scheduled Tasks → New:

**1. "Buchs Maintenance - Send test email"** (do this first)

- Execution rule: *Manual*.
- Fill in **Recipients** and **Site URL**.
- Save, then use **Run Test**. Check that the mail arrives and that both links open the
  administrator.

**2. "Buchs Maintenance - Check for updates"**

- Execution rule: *Interval, hours = 24*. Use 6 if you want the optional shorter interval.
- Settings:

  | Field | Value |
  |---|---|
  | Recipients | One or more maintenance addresses (required) |
  | Site URL | e.g. `https://buchs.dk` (required; links in emails are never taken from the incoming request) |
  | Monitor core / extensions | Yes / Yes |
  | Send digest | Yes, every 7 days |
  | Alert unknown severity immediately | No. Unknown updates go in the digest; they are never reported as safe |
  | Excluded extensions | Empty. Use the *Identity* line printed in emails, e.g. `plugin\|example\|system\|0` |
  | Failure alert after | 3 consecutive incomplete or failed checks |
  | Retention | 90 days |
  | Email language | Default (the admin default language), or Dansk / English |
  | Use admin login URL plugins | No. Turn on only if an admin-protection plugin blocks the plain links. This puts its secret parameter in the email |

- Run it once with **Run Test**. Then open the task log (Scheduled Tasks → the task → log) and look
  for `Discovery complete`.

Frequency is set by the native scheduler; this plugin has no scheduler of its own. Do not create
two scan tasks on one site. A second one would only be skipped by the plugin's lock.

## Run the scheduler from cron (recommended)

On low-traffic sites the lazy scheduler (triggered by page visits) is unreliable. Use the CLI
scheduler from cPanel → Cron Jobs:

```sh
# every 15 minutes; the scheduler itself decides which tasks are due
*/15 * * * * /usr/local/bin/php /home/ACCOUNT/public_html/cli/joomla.php scheduler:run --all >/dev/null 2>&1
```

- **Check the PHP binary on each host.** The PHP used on the command line may differ from the
  web PHP. Run `/usr/local/bin/php -v` (or e.g. `/opt/cpanel/ea-php83/root/usr/bin/php -v`) and use
  a binary that is version 8.3 or later.
- Test it once by hand over SSH:
  `php cli/joomla.php scheduler:list` and `php cli/joomla.php scheduler:run --id=<task id>`.
- Once cron works, you may turn off the lazy scheduler: System → Scheduled Tasks →
  Options → Lazy Scheduler.
- There is **no public cron URL**. Do not enable the scheduler web cron unless you need it, and if
  you do, protect its key.

## Coordinate with native Joomla features

- **Joomla Update Notification task** (core, mails Super Users about core updates): leave it
  running until Buchs Maintenance has worked for at least one full cycle on the site. Then disable
  that task to avoid duplicate mails. Disabling it is a deliberate manual step and is never done
  automatically.
- **Automated core updates** (System → Joomla Update → Options → Automated Updates): for
  semi-automatic management on the pilot sites, decide this explicitly and switch it off there if
  semi-automatic management is wanted. This plugin never changes the setting.
- **Update sites** (System → Update Sites): every disabled site is reported in emails, because
  extensions on a disabled site are not checked.

## Upgrade

Upgrade through System → Update → Extensions (the plugin has its own update server) or by
uploading the newer ZIP. Settings, tasks and state are kept. Database changes ship as
`sql/updates/<driver>/<version>.sql` and are applied by Joomla. Check System → Maintenance →
Database afterwards.

The plugin never updates itself. Its own update shows in the native list like any other extension
and is installed by an administrator.

**Rolling back the plugin itself:** Joomla blocks downgrades. Uninstall it (state is kept, see
below), then install the older ZIP. If the newer version changed the schema, restore the site
backup instead.

## Uninstall

System → Manage → Extensions → select "Task - Buchs Maintenance" → Uninstall.

- Delete the scheduled tasks first. Tasks whose routine no longer exists show up as orphaned in the
  scheduler.
- **Data retention:** uninstalling deliberately **keeps** the two tables. A reinstall therefore
  keeps the deduplication history and does not repeat security alerts. The tables only hold
  extension names, versions, timestamps and sanitised error text. They contain no personal data
  apart from what the task configuration holds, and no secrets.
- To remove the data completely, take a database backup, then remove the tables
  `<prefix>_buchsmaintenance_observations` and `<prefix>_buchsmaintenance_state` with your
  database tool (phpMyAdmin or similar).
- The task log entries belong to Joomla's scheduler log and follow its own retention.
