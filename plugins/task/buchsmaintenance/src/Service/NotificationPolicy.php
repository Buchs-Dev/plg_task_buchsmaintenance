<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Service;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\Observation;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Severity;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Pure decision logic: what to send, and when.
 */
final class NotificationPolicy
{
    /** After this many failed send attempts an alert is no longer retried (it still appears in the digest). */
    public const MAX_ATTEMPTS = 8;

    /** Repeated discovery-failure alerts are sent at most this often. */
    public const FAILURE_ALERT_REPEAT_DAYS = 7;

    /**
     * Observations that need an immediate alert.
     *
     * Security: once per identity + target version + severity; a higher severity re-alerts.
     * Unknown:  once per identity + target version, only when "notify unknown immediately" is enabled.
     *
     * @param  Observation[]  $unresolved
     *
     * @return Observation[]
     */
    public function alertsDue(array $unresolved, Settings $settings, \DateTimeImmutable $now): array
    {
        $due = [];

        foreach ($unresolved as $obs) {
            if ($obs->resolvedAt !== null) {
                continue;
            }

            $needed = false;

            if ($obs->severity->isSecurity()) {
                $needed = $obs->notifiedSeverity === null || $obs->severity->value > $obs->notifiedSeverity;
            } elseif ($obs->severity === Severity::Unknown && $settings->unknownImmediate) {
                $needed = $obs->unknownNotifiedAt === null && $obs->securityNotifiedAt === null;
            }

            if ($needed && $this->retryAllowed($obs, $now)) {
                $due[] = $obs;
            }
        }

        return $due;
    }

    public function retryAllowed(Observation $obs, \DateTimeImmutable $now): bool
    {
        if ($obs->attempts <= 0 || $obs->lastAttemptAt === null) {
            return true;
        }

        if ($obs->attempts >= self::MAX_ATTEMPTS) {
            return false;
        }

        $next = $obs->lastAttemptAt->modify('+' . self::backoffSeconds($obs->attempts) . ' seconds');

        return $now >= $next;
    }

    /**
     * Bounded exponential backoff between runs: 1h, 2h, 4h, 8h, 16h, then 24h.
     */
    public static function backoffSeconds(int $attempts): int
    {
        return (int) min(86400, 3600 * (2 ** max(0, $attempts - 1)));
    }

    /**
     * @param  int  $pendingCount  Unresolved updates; an empty digest is never sent (no false all-clear).
     */
    public function digestDue(?\DateTimeImmutable $lastDigest, Settings $settings, \DateTimeImmutable $now, int $pendingCount): bool
    {
        if (!$settings->digestEnabled || $pendingCount === 0) {
            return false;
        }

        if ($lastDigest === null) {
            return true;
        }

        // One hour of slack so a daily task drifting a few minutes does not slip the digest by a full day.
        $next = $lastDigest->modify('+' . $settings->digestIntervalDays . ' days')->modify('-1 hour');

        return $now >= $next;
    }

    public function failureAlertDue(int $consecutiveFailures, ?\DateTimeImmutable $lastFailureAlert, Settings $settings, \DateTimeImmutable $now): bool
    {
        if ($consecutiveFailures < $settings->failureThreshold) {
            return false;
        }

        if ($lastFailureAlert === null) {
            return true;
        }

        return $now >= $lastFailureAlert->modify('+' . self::FAILURE_ALERT_REPEAT_DAYS . ' days');
    }
}
