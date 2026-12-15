# Test plan and results

Run the automated tests with `composer install && vendor/bin/phpunit`.

The unit suite covers the pure domain logic and the scan orchestration, using an in-memory store,
a fake mailer and fake discovery. Joomla-bound classes (`JoomlaUpdateDiscovery`,
`DatabaseStateStore`, `JoomlaMailTransport`, the plugin class) are checked for syntax, and their
Joomla imports were checked to exist in the 6.2.2 source. They have **not yet been run inside a
Joomla installation**. That is step 3 of the plan, on staging copies.

## Results at 0.1.0

The suite has 59 tests and 155 assertions and passes on PHP 8.5.13. CI runs it on the PHP version preinstalled on the GitHub Ubuntu runner (8.3 at the time of writing).

## Acceptance matrix (spec §12)

Status: **A** = automated test, **S** = manual on staging (see pilot-checklist.md), **—** = not
applicable in Phase 1.

| Case | Status | Where |
|---|---|---|
| Fresh install / upgrade / uninstall on 6.2.x | S | pilot checklist 1–3 |
| Works under both pilot templates and after a template switch | S | Plugin has no template dependency; verify per site |
| Core-only, extension-only, mixed, no-update | A + S | `UpdateFilterTest`, `MaintenanceRunnerTest::testNoUpdatesSendsNothing` |
| Unknown severity (incl. stored 0) | A | `SeverityTest`, `MailRendererTest::testUnknownIsNeverPresentedAsSafe` |
| Vendor security severity | A + S | `NotificationPolicyTest`; staging with a test update server using `<security>` |
| Package/child | A | `UpdateFilterTest::testHidesPackageChildrenAndInheritsTheirSeverity` |
| Unreachable or malformed feed, licence failure, partial discovery | A (policy) + S (detection) | `MaintenanceRunnerTest::testPartialScanPreservesLastKnownState…`; staging: point a test update site at a 404 and at invalid XML |
| Stale cache | S | Cache timeout comes from `com_installer`; verify that `last_check_timestamp` is honoured |
| Correct recipients, language, escaping | A | `testRecipientsAreTheConfiguredOnes`, `testDanishLanguageIsComplete`, `testVendorValuesAreEscaped…` |
| Weekly digest, deduplication, escalation | A | `MaintenanceRunnerTest` |
| Mail retries with bounded backoff | A | `RetryingMailTransportTest`, `testFailedSendIsNotMarkedAndRetriedWithBackoff` |
| GET email links don't mutate state | By design + S | Links go only to list views; install needs POST + CSRF (joomla-integration.md) |
| Unauthenticated / unauthorised / CSRF / expired review ID | — / S | Phase 1 relies on native Joomla auth; Phase 2 review IDs are not implemented |
| Simultaneous runs | A | `testConcurrentRunIsSkipped`; DB compare-and-set in `DatabaseStateStore::acquireLock()` |
| Duplicate installs, backup gate, installer failure, interrupted core update, health check | — | No custom execution in Phase 1; the native updater is responsible |
| Self-update exclusion | By design | The plugin never installs anything, including itself |
| No public endpoint, no secrets in logs or mail, no dependence on frontend traffic | A + by design | `UrlSanitizerTest`; CLI cron documented |
| Retention | A | `testRetentionPrunesOldResolvedRecords` |
