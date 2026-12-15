<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Service;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\DiscoveryStatus;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\MailMessage;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Observation;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\RunReport;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\ScanContext;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * One scheduled scan: discover → record → alert → digest → prune.
 * Never installs anything.
 */
final class MaintenanceRunner
{
    public const LOCK_TTL_SECONDS = 1800;

    /** @var callable(string, string): void */
    private $log;

    /**
     * @param  callable(string $message, string $priority): void  $log
     */
    public function __construct(
        private readonly DiscoveryInterface $discovery,
        private readonly StateStoreInterface $state,
        private readonly MailTransportInterface $mailer,
        private readonly NotificationPolicy $policy,
        private readonly MailRenderer $renderer,
        private readonly Settings $settings,
        callable $log,
    ) {
        $this->log = $log;
    }

    public function run(\DateTimeImmutable $now): RunReport
    {
        $report = new RunReport();
        $token  = bin2hex(random_bytes(12));

        if (!$this->state->acquireLock($token, $now->modify('+' . self::LOCK_TTL_SECONDS . ' seconds'), $now)) {
            $report->lockBusy = true;
            $this->log('Another Buchs Maintenance run holds the lock; skipping this run.', 'warning');

            return $report;
        }

        try {
            $this->execute($now, $report);
        } catch (\Throwable $e) {
            $report->error = UrlSanitizer::scrubText($e->getMessage());
            $this->log('Run aborted: ' . $report->error, 'error');
        } finally {
            $this->state->releaseLock($token);
        }

        return $report;
    }

    private function execute(\DateTimeImmutable $now, RunReport $report): void
    {
        // 1. Discovery
        $result         = $this->discovery->discover($this->settings, $now);
        $report->status = $result->status;
        $report->updatesSeen = \count($result->items);

        $this->log(sprintf('Discovery %s: %d update(s) offered.', $result->status->value, \count($result->items)), $result->status === DiscoveryStatus::Complete ? 'info' : 'warning');

        foreach ($result->problems as $problem) {
            $this->log('Discovery problem: ' . $problem, 'warning');
        }

        // 2. Record observations
        $known = [];

        foreach ($this->state->getObservations(true) as $obs) {
            $known[$obs->key()] = $obs;
        }

        $seen = [];

        foreach ($result->items as $item) {
            $obs = $known[$item->key()] ?? Observation::fromItem($item, $now);
            $obs->refreshFrom($item, $now);
            $this->state->saveObservation($obs);
            $seen[] = $item->key();
        }

        // Only a complete scan may conclude that an update has disappeared (installed or superseded).
        // A partial scan keeps the last known state; Joomla deletes cached rows of a site before fetching it.
        if ($result->status === DiscoveryStatus::Complete) {
            $report->resolved = $this->state->resolveMissing($seen, $now);
        }

        $this->state->set('last_scan_at', $this->fmt($now));
        $this->state->set('last_scan_status', $result->status->value);

        if ($result->status === DiscoveryStatus::Complete) {
            $this->state->set('last_complete_scan_at', $this->fmt($now));
            $this->state->set('consecutive_failures', '0');
            $this->state->set('failure_alert_at', null);
            $failures = 0;
        } else {
            $failures = (int) $this->state->get('consecutive_failures') + 1;
            $this->state->set('consecutive_failures', (string) $failures);
        }

        $ctx = new ScanContext(
            $now,
            $result->status,
            $result->problems,
            $result->disabledSites,
            $this->parse($this->state->get('last_complete_scan_at')),
            $failures,
        );

        $pending = $this->state->getObservations(false);

        // 3. Repeated discovery failure
        if ($this->policy->failureAlertDue($failures, $this->parse($this->state->get('failure_alert_at')), $this->settings, $now)) {
            if ($this->send($this->renderer->failureAlert($ctx), 'failure alert', $report)) {
                $report->failureAlertSent = true;
                $this->state->set('failure_alert_at', $this->fmt($now));
            }
        }

        // 4. Immediate alerts (security, optionally unknown)
        $due = $this->policy->alertsDue($pending, $this->settings, $now);

        foreach ($pending as $obs) {
            if ($obs->attempts >= NotificationPolicy::MAX_ATTEMPTS && !\in_array($obs, $due, true)) {
                $this->log(sprintf('Alert for %s %s was not delivered after %d attempts; it remains in the digest.', $obs->identity, $obs->targetVersion, $obs->attempts), 'error');
            }
        }

        if ($due) {
            if ($this->send($this->renderer->securityAlert($due, $ctx), 'security alert', $report, $error)) {
                foreach ($due as $obs) {
                    if ($obs->severity->isSecurity()) {
                        $obs->notifiedSeverity   = $obs->severity->value;
                        $obs->securityNotifiedAt = $now;
                    } else {
                        $obs->unknownNotifiedAt = $now;
                    }

                    $obs->attempts      = 0;
                    $obs->lastAttemptAt = null;
                    $obs->lastError     = null;
                    $this->state->saveObservation($obs);
                }

                $report->alertItemsSent = \count($due);
            } else {
                foreach ($due as $obs) {
                    $obs->attempts++;
                    $obs->lastAttemptAt = $now;
                    $obs->lastError     = mb_substr((string) $error, 0, 255);
                    $this->state->saveObservation($obs);
                }
            }
        }

        // 5. Digest of everything still outstanding (ordinary, unknown and security)
        if ($this->policy->digestDue($this->parse($this->state->get('last_digest_at')), $this->settings, $now, \count($pending))) {
            if ($this->send($this->renderer->digest($pending, $ctx), 'digest', $report)) {
                $report->digestSent = true;
                $this->state->set('last_digest_at', $this->fmt($now));
            }
        }

        // 6. Retention
        $pruned = $this->state->prune($now->modify('-' . $this->settings->retentionDays . ' days'));

        $this->log(sprintf(
            'Done: %d resolved, %d alert item(s) sent, digest %s, %d pruned.',
            $report->resolved,
            $report->alertItemsSent,
            $report->digestSent ? 'sent' : 'not due',
            $pruned
        ), 'info');
    }

    private function send(MailMessage $message, string $what, RunReport $report, ?string &$error = null): bool
    {
        try {
            $this->mailer->send($this->settings->recipients, $message);
            $this->log(sprintf('Mailer accepted %s for %d recipient(s).', $what, \count($this->settings->recipients)), 'info');

            return true;
        } catch (MailSendException $e) {
            $error = UrlSanitizer::scrubText($e->getMessage());
            $report->mailFailures++;
            $this->log(sprintf('Sending %s failed: %s', $what, $error), 'error');

            return false;
        }
    }

    private function log(string $message, string $priority): void
    {
        ($this->log)($message, $priority);
    }

    private function fmt(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function parse(?string $value): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));

        return $date ?: null;
    }
}
