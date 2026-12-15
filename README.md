# Buchs Joomla Maintenance

`plg_task_buchsmaintenance` is a Joomla 6.2+ Scheduled Task plugin for semi-automatic site
maintenance. It finds Joomla core and third-party extension updates and emails the maintainers.
Each email links to Joomla's **own** update screens, where an authenticated administrator reviews
and installs the update.

**It never installs anything by itself.** It needs no central dashboard, no external API and no
template changes. All of its state stays on the site.

Built for buchs.dk and buchslabels.dk and reusable on any Joomla 6.2+ site. The requirements are in
[BUCHS-JOOMLA-MAINTENANCE.md](BUCHS-JOOMLA-MAINTENANCE.md).

## Features (Phase 1)

- Uses Joomla's native update discovery:
  - core through `com_joomlaupdate` (TUF);
  - extensions through `Updater`, respecting update channel, stability, cache timeout, enabled
    update sites and vendor licence keys.
- Security classification from Joomla 6.2's `<security>` update metadata: low, medium, high or
  critical. **Missing metadata is reported as Unknown, never as safe.**
- **Security alerts** are sent once per extension, target version and severity. A higher severity
  or a new target sends a new alert.
- A **weekly digest** lists every outstanding update. Unknown-severity updates can optionally be
  alerted immediately.
- Each scan is labelled **complete**, **partial** or **failed**. Partial scans keep the last known
  state and never send a false all-clear. Repeated failures send an alert, at most once a week.
- Package/child de-duplication, exclusions by stable identity, and a major-upgrade warning for core.
- Notification state is recorded only after the mailer accepts the mail. Retries use bounded
  backoff, and a site-local lock prevents overlapping runs.
- HTML and plain-text email in English and Danish. Vendor data is escaped, and URLs are stripped of
  credentials and download keys.
- A test-email routine.

## Quick start

1. Install `plg_task_buchsmaintenance.zip` (from Releases, or run `php packaging/build.php`) and
   enable the plugin.
2. Scheduled Tasks → New → **Buchs Maintenance - Send test email**: set recipients and Site URL,
   then click Run Test.
3. Scheduled Tasks → New → **Buchs Maintenance - Check for updates**: same settings, every 24 hours.
4. Run the scheduler from cron:
   `php cli/joomla.php scheduler:run --all`.

The full guide is in [docs/installation.md](docs/installation.md).

## Documentation

| Document | Contents |
|---|---|
| [docs/joomla-integration.md](docs/joomla-integration.md) | What was verified in the Joomla 6.2.2 source: APIs, events, routes, security metadata |
| [docs/installation.md](docs/installation.md) | Install, task configuration, cPanel cron, upgrade, uninstall and data retention |
| [docs/operations.md](docs/operations.md) | How scans and mails behave, reading an email, applying updates, restore and escalation, troubleshooting, limitations |
| [docs/pilot-checklist.md](docs/pilot-checklist.md) | Staging and production rollout for buchs.dk and buchslabels.dk |
| [docs/testing.md](docs/testing.md) | Acceptance matrix and test results |
| [docs/release.md](docs/release.md) | Release workflow and private-repository distribution |

## Not implemented (deferred)

These items are deliberately left out of Phase 1. Nothing here simulates them.

- **Phase 2 review and approval UI** (`com_buchsmaintenance`): opaque review IDs, POST + CSRF
  approval, 48 h expiry, single-use consumption, backup gate and custom execution or result
  tracking. Joomla 6.2.2 offers no stable, supported programmatic interface for running core or
  extension updates outside its own controllers. Phase 1 therefore hands off to the native UI, as
  the spec requires. Build Phase 2 only if the pilot shows the native screens are not enough; it
  would then ship as `pkg_buchsmaintenance`.
- **Backup verification** (e.g. Akeeba Backup integration). Operators confirm backups manually; see
  docs/operations.md.
- **Plugin-confirmed install results.** A finished update shows up as an *observed version change*
  in the next scan.
- **Per-extension vulnerability detection** beyond what vendors publish in update metadata.

## Development

```sh
composer install          # dev tooling only (PHPUnit); the plugin has no runtime dependencies
composer test             # unit tests
composer lint             # PHP syntax
php packaging/build.php   # validate manifest/languages/SQL and build dist/*.zip
```

Repository layout:

```text
plugins/task/buchsmaintenance/   the installable plugin
  buchsmaintenance.xml           manifest (update server, SQL, script)
  script.php                     min Joomla 6.2 / PHP 8.3, no downgrades
  services/provider.php          DI registration
  forms/                         task forms (scan, testmail)
  language/{en-GB,da-DK}/
  sql/                           install + schema updates (MySQL, PostgreSQL)
  src/Domain/                    value objects (Severity, Observation, …)
  src/Service/                   discovery, policy, renderer, state store, mail, runner
  src/Extension/                 plugin class (task routines)
packaging/build.php              build + validation
tests/                           PHPUnit (no Joomla needed)
docs/
.github/workflows/               CI and tagged release + updates.xml
updates.xml                      Joomla update server XML
```

Licence: GPL-2.0-or-later.
