# Joomla integration findings

Discovery for this plugin was done against the **Joomla 6.2.2** source: tag `6.2.2`, commit
`c4e28fad1c78313343759b8af2d656706f8ed026` on github.com/joomla/joomla-cms. That was the latest
stable tag on 2026-12-15. The next line, 6.3.0, was at alpha1. Repeat this check when the target
release changes. The 4.4 and 5.1 trees in `~/PhpstormProjects/frameworks` are older and were not
used.

The notes below record what was found in the code. Do not treat older examples or proposals as
the source of truth.

## Scheduler (com_scheduler)

| Item | Finding |
|---|---|
| Plugin group | `task` |
| Trait | `Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait` |
| Events | `onTaskOptionsList` → `advertiseRoutines`, `onExecuteTask` → `standardRoutineHandler`, `onContentPrepareForm` → `enhanceTaskItemForm` |
| Routine map | `private const TASKS_MAP = [routineId => ['langConstPrefix', 'method', 'form']]`. The language strings are `<prefix>_TITLE` and `<prefix>_DESC`. Forms load from `forms/<form>.xml` |
| Routine method signature | `private function x(ExecuteTaskEvent $event): int`. The trait checks this with reflection |
| Parameters | `$event->getArgument('params')` (object) |
| Exit codes | `Joomla\Component\Scheduler\Administrator\Task\Status::OK` (0), `::KNOCKOUT` (5) |
| Logging | `logTask($message, $priority)` writes to the task log category |
| Locking | `Task::acquireLock()` sets `#__scheduler_tasks.locked`, so one task cannot overlap itself. We also keep our own lock in `#__buchsmaintenance_state`, because two separate tasks could both use the scan routine |
| CLI | `php cli/joomla.php scheduler:run` (`TasksRunCommand`), plus `scheduler:list` and `scheduler:state` |

Our plugin follows the structure of the core task `plg_task_updatenotification`.

## Native update notifications in 6.2.2

- `plg_task_updatenotification` (routine `update.notification`) covers **core only**. It mails
  Super Users with `sendEmail = 1`. It also skips sending while the core automated-update
  registration is `Subscribed` and checked in within the last 4 days.
- No core task notifies about **extension** updates in 6.2.2. The tracker item 48188 is not part
  of this release. `plg_quickicon_extensionupdate` only shows a dashboard icon.
- **Effect on this plugin:** we notify about both core and extensions. Turn off the core task only
  after this plugin has been verified on the site (see installation.md).

## Update discovery

| Purpose | API used |
|---|---|
| Core refresh | `$app->bootComponent('com_joomlaupdate')->getMVCFactory()->createModel('Update', 'Administrator', ['ignore_request' => true])->refreshUpdates(false)` |
| Extension refresh | `Joomla\CMS\Updater\Updater::getInstance()->findUpdates(array $eids, int $cacheTimeout, int $minimumStability)` |
| Core extension id | `ExtensionHelper::getExtensionRecord('joomla', 'file')->extension_id` |

How the core refresh behaves:

- It uses the `com_installer` `cachetimeout` (hours, default 6) and the `com_joomlaupdate`
  `minimum_stability`.
- It calls `findUpdates()` with `$includeCurrent = true`, so `#__updates` can hold a row whose
  version equals the installed one. We drop any row that is not newer than the installed version.
- Core updates come through the TUF adapter (`update.joomla.org/cms/`) unless a custom XML URL is
  configured.

How the extension refresh behaves:

- We pass the ids of all extensions that have an enabled update site, except core. Excluding core
  stops core being re-fetched with the installer's stability setting.
- The cache timeout is `3600 * com_installer.cachetimeout`, so a scan does not force a fetch on
  every run. Stability comes from `com_installer.minimum_stability`.
- Update sites are read only when `#__update_sites.enabled = 1`. Joomla applies vendor licence
  `extra_query` (download keys) itself. We never read or print that column.

How the results are read:

- We read `#__updates` with `INNER JOIN #__extensions ON extension_id`, keeping only
  `u.extension_id != 0`. That second condition drops "new install" rows.
- The installed version comes from `#__extensions.manifest_cache` → `version`. For core it is
  `JVERSION`.

Package relationships:

- The parent package is stored in `#__extensions.package_id`.
- When the parent package also has an update, the child row is hidden. The package then takes the
  child's severity if that is higher, so a security flag is never lost.

The stable identity of an extension is `type|element|folder|client_id`, taken from
`#__extensions`. We do not use `extension_id` for identity, because it changes on reinstall.

### Detecting failures

`Updater::findUpdates()` returns a single bool and gives no per-site result. Failures are visible in
two places:

1. **The application message queue.**
   - `UpdateAdapter::getUpdateSiteResponse()` enqueues `JLIB_UPDATER_ERROR_OPEN_UPDATE_SITE`
     (warning) on an HTTP error or a non-200 response.
   - `ExtensionAdapter::findUpdate()` enqueues `JLIB_UPDATER_ERROR_EXTENSION_PARSE_URL` when the
     XML is malformed.
   - `TufFetcher` enqueues TUF errors such as invalid metadata, freeze, rollback and signature
     threshold failures.

   Both `CMSApplication::getMessageQueue()` (web and lazy scheduler) and
   `ConsoleApplication::getMessageQueue()` (CLI, shaped `[type => [msg]]`) are supported. We
   compare the queue before and after the refresh.
2. **Log category `updater`.** We capture warnings and worse with a `callback` logger. These are
   used only when the message queue showed nothing.

Any problem marks the scan as **partial**, and an exception marks it as **failed**. All messages are
put through `UrlSanitizer::scrubText()` (URLs removed) before they are logged or mailed.

Important side effect: `findUpdates()` **deletes** an update site's cached `#__updates` rows before
fetching that site again. If the fetch fails, the previous offers for that site are gone. For this
reason only a **complete** scan may mark an observation as resolved. A partial or failed scan keeps
the last known state, and emails show "last confirmed …".

`#__update_sites.enabled = 0` is counted and reported. Those extensions are not checked.

## Security metadata (issue 48127, shipped in 6.2.0)

- Vendors add a `<security>` element to update XML. It is one of `UpdateAdapter::$updatecols` and
  is stored in `#__updates.security` (`tinyint DEFAULT NULL`).
- `ExtensionAdapter` collects every candidate release that has `security` set.
  `Updater::findHighestSeverity()` (private, `@since 6.2.0`) stores the highest severity among
  releases newer than the installed version on the latest-version row. This partly removes the
  "newer release hides an older security fix" problem, but only when the vendor's XML lists the
  older releases.
- `com_installer` shows the values as `COM_INSTALLER_SECURITY_SEVERITY_0..4`: None, Low, Medium,
  High, Critical. Values above 2 are styled as danger.
- **Pitfall:** `findHighestSeverity()` starts from `(int) $update->security`, so a missing value is
  stored as `0`. Because of this, 0 cannot be told apart from "no metadata". This plugin treats 0,
  NULL and unknown values as **Unknown**, never as safe.
- The core (TUF) path sets no `security` value, so core updates are always Unknown and come with the
  official release-news link.

## Mail

- `Joomla\CMS\Mail\MailerFactoryInterface::createMailer()` is used, so Global Configuration
  (SMTP, sender, "Send Mail" switch) is respected.
- We send multipart mail: `isHtml(true)` plus PHPMailer `AltBody`.
- `MailDisabledException` means mail is turned off in Global Configuration. It is treated as a
  permanent failure and is not retried.
- We do not use `com_mails` mail templates, for three reasons:
  - `MailTemplate::send()` follows the site's `mail_style` setting (default `plaintext`), so it
    cannot guarantee HTML plus plain text.
  - HTML escaping only applies to tags declared unsafe.
  - `MailTemplate::createTemplate()` is `@deprecated 6.2.0`.

  All text comes from the plugin's language files.
- The mail language is loaded en-GB first, then the configured language. This follows core, so an
  untranslated key never appears in a mail.

## Administrator routes (Phase 1 links)

| Target | Route | Notes |
|---|---|---|
| Core | `administrator/index.php?option=com_joomlaupdate` | Runs the native pre-update checks, backup prompt and multi-stage update |
| One extension | `administrator/index.php?option=com_installer&view=update&filter[search]=eid:<id>` | `UpdateModel::getListQuery()` supports the `eid:` search prefix. The filter is remembered in the user's session |
| All extensions | `administrator/index.php?option=com_installer&view=update` | |

- These are GET list or overview screens. Installing requires an explicit POST (`update.update`)
  with a CSRF token and `core.manage` on `com_installer` (Joomla's own checks). An email link
  opened by a mail scanner cannot install anything.
- After login, the target is kept: `mod_login` `LoginHelper::getReturnUri()` base64-encodes the
  current query as `return`, and `LoginModel` accepts it only if `Uri::isInternal()`.
- `onBuildAdministratorLoginURL(Uri &$uri)` is triggered by core's notification so that admin-URL
  protection plugins can add a secret parameter. We offer it as an **opt-in** only, because it puts
  that parameter in email.

## Installer

- Plugin manifests support `<install><sql>`, `<update><schemas>` (schema version taken from the
  highest `sql/updates/<driver>/<version>.sql`) and `<scriptfile>`.
- A script file may `return new class () implements InstallerScriptInterface { use InstallerScriptTrait; }`.
  The trait enforces `$minimumPhp` and `$minimumJoomla` and blocks downgrades. The legacy
  class-name form is deprecated in 6.x.
- Native extension updates run through `com_installer` `UpdateModel::update()`, which downloads,
  checks the checksum and calls `Installer::update()`. We do not call this ourselves (see the
  Phase 2 note).

## Not used and why

| Area | Reason |
|---|---|
| Programmatic installation (`UpdateModel::update()`, `com_joomlaupdate` `download()` / `finaliseUpgrade()`) | These are web-request and controller-bound flows with no stable public service API. Core updates are multi-stage (extract, then finalise and migrate). Under the spec, these stay in the native UI. Phase 2 is deferred. |
| `com_joomlaupdate` automated updates (`autoupdate`, `autoupdate_status`) | Read-only for us. We never change them. Pilot sites should decide this setting explicitly. |
| `onExtensionAfterUpdate` / `onJoomlaAfterUpdate` | Phase 1 does not start installs, so an installed update is seen by the next scan as "observed version change / resolved". It is not reported as plugin-confirmed success. |
