# Buchs Maintenance — development specification

## 1. Objective
Build a small, standalone Joomla extension for semi-automatic maintenance of buchs.dk and buchslabels.dk, later reusable across customer sites. Detect Joomla core and third-party extension updates, notify maintainers by email, and let an authorized administrator review and explicitly approve an update. No unattended installation, central dashboard, Laravel, external API, SaaS, or template dependency.

## 2. Platform and deliverables
- Joomla 6.2+ (test against the actual installed stable release and supported PHP/database versions; PHP 8.3 minimum subject to target release requirements).
- Repository: `buchs-joomla-maintenance`.
- Primary extension: `plg_task_buchsmaintenance` (Joomla Task Scheduler plugin).
- Prefer native administrator update pages for the first working release. For dedicated review/approval and result tracking, add a minimal administrator-only component `com_buchsmaintenance` if required; distribute both as one installable `pkg_buchsmaintenance` ZIP. Do not force administrator routing into a task plugin or a frontend template.
- Deliver source, installable ZIP, automated tests, installation/upgrade/uninstall documentation, release workflow, and pilot deployment checklist. No production deployment by the agent without explicit approval.
- Use English and Danish Joomla language files; no third-party runtime dependencies unless justified.

## 3. Mandatory discovery before implementation
Inspect the exact Joomla release source and existing core update notification task, scheduler plugin conventions, `com_joomlaupdate`, `com_installer`, update discovery, installer events, mail templates and ACL/CSRF mechanisms. Record actual class names, methods, task events, update security metadata schema and supported call contexts in `docs/joomla-integration.md`. Do not assume previous example XML severity values or API signatures are correct. Verify whether native extension notifications already exist in the target release; reuse where useful rather than duplicating functionality. Verify whether native updater execution supports a safe authenticated handoff; avoid copying internal update algorithms.

## 4. Architecture
Suggested repository structure (adapt to Joomla conventions):

```text
buchs-joomla-maintenance/
  plugins/task/buchsmaintenance/
    services/provider.php
    src/Extension/
    src/Service/
    forms/
    language/
    buchsmaintenance.xml
  administrator/component/         # only if dedicated approval UI is needed
  packaging/
  tests/
  docs/
  .github/workflows/
  README.md
```

Separate update discovery, notification policy, mail rendering, state storage and approval/execution. Use Joomla dependency injection, database abstraction, native mailer/mail templates, logging and language APIs. Do not edit core files. All state is local to each Joomla installation.

## 5. Configuration
| Setting | Default |
|---|---|
| Enabled | No until administrator configures and enables task |
| Check frequency | Every 24 hours; configurable (6 hours optional) |
| Recipients | Explicit maintenance email address(es), required |
| Monitor core / extensions | Both enabled |
| Security alerts | Notify on next successful detection |
| Ordinary updates | Weekly digest |
| Unknown severity | Report as unknown, never as safe |
| Exclusions | None; configurable by stable extension identity |
| Approval | Authenticated administrator, explicit confirmation |
| Approval link validity | 48 hours for custom review records |
| Installation result email | Enabled |
| Unattended updates | Not supported |
| Backup gate | Verified backup or explicit operator confirmation of recent restorable backup |

Use native scheduled task configuration for timing; do not build a second scheduler. Document cPanel cron with Joomla CLI scheduler for reliable execution on low-traffic sites; lazy scheduler is optional. Verify exact PHP binary/path on each host. Do not introduce a public cron endpoint. Disable duplicate native notifications only after the new workflow is verified. Disable native automated core installation on pilot sites if semi-automatic management is desired; never change that setting silently.

## 6. Update discovery
1. Refresh native Joomla core and extension update information using supported APIs from the installed release. Respect configured update channel, enabled update sites, PHP/CMS compatibility, vendor licenses and cache behavior. Avoid forcing an excessive refresh.
2. Collect site identifier, extension identity/type/name, installed and offered versions, security classification, changelog link if available, discovery time and source status.
3. Use core security metadata if reliably available; otherwise classify as unknown and include official release notes link. For extension security metadata, map actual supported Joomla values; absence of metadata is not evidence that an update is harmless.
4. Recognize package/child relationships to avoid duplicate updates. Do not propose major Joomla upgrades for direct execution; link to manual upgrade review instead.
5. Distinguish no updates from failed/partial discovery. Preserve last known state with freshness indication; do not send a false all-clear.
6. Joomla may retain only the latest compatible extension release, so a newer unflagged release can obscure an older security fix. Document this limitation; do not claim comprehensive vulnerability detection.

## 7. Notification and deduplication
- Send HTML and plaintext emails with site/domain, scan time, installed → target version, severity (including unknown), release notes, and review link.
- Subject examples: `[Buchs Maintenance] Security updates — buchs.dk`; `[Buchs Maintenance] Weekly updates — buchslabels.dk`.
- Security alerts are sent once per newly observed site/extension/target version/severity combination, not on every scan. A severity escalation or new target can generate a new alert. Ordinary and unknown updates appear in a weekly digest; unknown-severity updates may optionally notify sooner.
- Maintain last seen/notified state, successful digest time, and mail delivery attempt status. Mark notified only after mailer success; retry transient failures with bounded backoff; avoid overlapping scheduler runs. A successful mailer call does not prove recipient delivery.
- Include a test email action in administrator configuration if practical. Log discovery failures and notify after repeated failures without flooding inboxes.
- Escape all vendor-provided names and metadata in email/UI. Never include download keys, API tokens, passwords or sensitive URLs.

Example email:

```text
Subject: [Buchs Maintenance] Updates available — buchs.dk

Joomla core: installed version → available version
Security classification: unknown / reported severity
[Review Joomla update]

JCE Editor: installed version → available version
Security classification: vendor-reported security update
[Review extension update]

[Open all updates in Joomla Administrator]
```

## 8. Approval workflow (critical)
### Phase 1 — minimal reliable implementation
Email links open native administrator update screens (verify actual routes on target release). Joomla authentication, ACL and native confirmation/update process remain responsible for installation. A GET request must never install anything. If a link cannot reliably select a single extension, link to the update list instead. This phase is useful without a custom component, token service or installer.

### Phase 2 — dedicated review and approval, if needed
Provide an administrator-only review page that shows exact current and proposed versions, security status, compatibility, backup state, and warnings. Email contains an opaque review identifier, not credentials. The maintainer logs in using normal Joomla authentication and confirms with an explicit POST protected by Joomla CSRF checks. Require Super User or explicitly authorized native update permissions; enforce server-side ACL on every action. Preserve destination through login safely; restrict redirects to local routes. Email possession alone does not grant authorization. Expire review records after 48 hours; make approval single-use with atomic consumption. Recheck installed version, current offered version, compatibility, permissions and backup immediately before approval/execution. If target changed, require a new review. Handle concurrent clicks and retries without duplicate installation.

Use supported native update workflow for both core and extensions. Core updates may require multi-stage extraction/finalization, integrity verification and database migrations; preserve the full native process, including pre-update checks. If no stable supported programmatic interface exists, hand off to native UI rather than bypassing safeguards. No custom archive extraction, arbitrary package URL, shell commands from requests, or credential-bearing public endpoints. Do not install multiple unrelated updates concurrently. Exclude self-update from custom execution; update the maintenance package via native extension manager.

## 9. Backups and recovery
- Before custom execution require a recent completed files+database backup with known restore path. Start with operator confirmation of a recent backup if automated integration is unavailable; clearly label this as manual confirmation, not technical verification.
- Optional later integration with Akeeba Backup only via supported interfaces and verified completion. No assumptions about installed edition/licenses.
- Record pre/post versions, outcome and timestamps; distinguish started, succeeded, failed and unknown/interrupted. Never report success merely because a request returned HTTP 200.
- Check version, database/update completion status, administrator and homepage availability after update where feasible; these checks do not prove full functionality. If site is unreachable, state may remain unknown until manual verification; local email cannot be guaranteed after a fatal failure.
- No automatic rollback in MVP. Document restore procedure and operator escalation. For native handoff, use supported completion events where verified; otherwise reconcile via the next scan and label as observed version change, not confirmed plugin-initiated success.

## 10. Persistence and logs
Use Joomla-managed schema migrations if dedicated tables are needed. Suggested logical records: update observations (stable identity, versions, severity, timestamps, notification state); review approvals (opaque ID, target, expiry, actor, status); execution/audit records (actor, version before/after, outcome, sanitized error, timestamps). Use unique keys, atomic state transitions and site-local lock. Retain logs 90 days by default, configurable. Uninstall behavior and data retention must be documented. Never log secrets. For simple Phase 1 use minimal persistent state rather than a full dashboard.

## 11. Distribution
Build versioned ZIP artifacts in GitHub Actions; validate manifest, PHP syntax, tests and ZIP layout. Publish tagged releases and Joomla update XML over HTTPS. If repository is private, determine an approved secure release distribution mechanism; never embed GitHub PATs in update XML or plugin source. No need to modify either website template or existing template deployment scripts. Install ZIP once per site, enable and configure task separately. Provide upgrade migrations and rollback instructions for the plugin itself. Support manual installation as fallback.

## 12. Acceptance tests
- Fresh install/upgrade/uninstall on supported Joomla release; plugin works under both pilot templates and when switching templates.
- Core-only, extension-only, mixed, no-update, unknown severity, vendor security severity and package-child cases.
- Unreachable or malformed update feed, license failure, partial discovery and stale cache.
- Correct recipients, language, escaped mail content, weekly digest, deduplication, severity escalation and mail retries.
- Email links scanned by automated clients or opened with GET do not mutate installation state.
- Unauthenticated, unauthorized, missing/invalid CSRF, expired/replayed review ID and changed target all fail safely.
- Two simultaneous approvals cannot trigger duplicate installs; no concurrent update of same site through custom workflow. Test interactions with native updater and document limits.
- Backup missing/failed, installer failure, interrupted core update, successful extension/core update, health check failure and self-update exclusion.
- Verify exact target versions after installation; no false success messages.
- No public unauthenticated execution endpoint, secrets in logs, or dependence on frontend traffic when cron is configured.

## 13. Implementation order and pilot
1. Inspect source and document integration findings; create local Joomla test environment and repository scaffold.
2. Implement scheduler, discovery, email, deduplication and native administrator links. Test and package Phase 1.
3. Demonstrate Phase 1 on staging copies of buchs.dk and buchslabels.dk. Obtain feedback on whether native update screens are sufficient.
4. Only if required, implement dedicated approval UI and supported update execution/result tracking. Test on disposable staging sites with known restorable backups.
5. Obtain approval for production deployment; install separately on the two sites. Verify scheduled run, test email and links; keep unattended installation disabled. Document rollout for customer sites.

## 14. Definition of done
One independently installable distribution, reproducible release build, no external infrastructure beyond existing hosting and release distribution, reliable per-site notifications, authorized review/approval of updates, clear failure behavior, test results and operational README. Report unsupported native APIs and any features deferred rather than simulating success.

## 15. References for agent verification
- Scheduler: https://guide.joomla.org/user-guide/scheduled-tasks
- CLI scheduler: https://guide.joomla.org/user-guide/scheduled-tasks/run-task-from-cli
- Update servers: https://manual.joomla.org/docs/next/building-extensions/install-update/update-server/
- Security metadata proposal/implementation: https://issues.joomla.org/tracker/joomla-cms/48127
- Native extension notification status: https://issues.joomla.org/tracker/joomla-cms/48188
- Installer: https://manual.joomla.org/docs/next/building-extensions/install-update/installation/install-process/
- Extension events: https://manual.joomla.org/docs/next/building-extensions/plugins/plugin-events/extension/
- Joomla CMS source: https://github.com/joomla/joomla-cms
- Existing notification plugin for reference: https://github.com/zero-24/plg_task_extensionupdates

These references include evolving documentation and proposals. Verify against installed stable source before coding. This document is a specification, not a tested implementation; no pilot sites or repositories have been inspected or modified.
