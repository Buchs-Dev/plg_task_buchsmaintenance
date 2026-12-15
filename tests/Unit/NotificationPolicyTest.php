<?php

namespace Buchs\Maintenance\Tests\Unit;

use Buchs\Maintenance\Tests\Support\Fixtures;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Severity;
use Buchs\Plugin\Task\Buchsmaintenance\Service\NotificationPolicy;
use Buchs\Plugin\Task\Buchsmaintenance\Service\Settings;
use PHPUnit\Framework\TestCase;

final class NotificationPolicyTest extends TestCase
{
    private NotificationPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new NotificationPolicy();
    }

    public function testSecurityUpdateIsDueOnceThenDeduplicated(): void
    {
        $obs = Fixtures::observation(Severity::High);
        $now = Fixtures::time();

        self::assertCount(1, $this->policy->alertsDue([$obs], new Settings(), $now));

        $obs->notifiedSeverity = Severity::High->value;

        self::assertCount(0, $this->policy->alertsDue([$obs], new Settings(), $now));
    }

    public function testSeverityEscalationAlertsAgainButDowngradeDoesNot(): void
    {
        $obs                   = Fixtures::observation(Severity::Critical);
        $obs->notifiedSeverity = Severity::Medium->value;

        self::assertCount(1, $this->policy->alertsDue([$obs], new Settings(), Fixtures::time()));

        $obs->severity         = Severity::Low;
        $obs->notifiedSeverity = Severity::High->value;

        self::assertCount(0, $this->policy->alertsDue([$obs], new Settings(), Fixtures::time()));
    }

    public function testUnknownSeverityOnlyAlertsWhenConfigured(): void
    {
        $obs = Fixtures::observation(Severity::Unknown);

        self::assertCount(0, $this->policy->alertsDue([$obs], new Settings(), Fixtures::time()));
        self::assertCount(1, $this->policy->alertsDue([$obs], new Settings(unknownImmediate: true), Fixtures::time()));

        $obs->unknownNotifiedAt = Fixtures::time();

        self::assertCount(0, $this->policy->alertsDue([$obs], new Settings(unknownImmediate: true), Fixtures::time()));
    }

    public function testResolvedObservationsAreNeverDue(): void
    {
        $obs             = Fixtures::observation(Severity::Critical);
        $obs->resolvedAt = Fixtures::time();

        self::assertCount(0, $this->policy->alertsDue([$obs], new Settings(), Fixtures::time()));
    }

    public function testBoundedBackoffAfterFailedSends(): void
    {
        $obs                = Fixtures::observation(Severity::High);
        $obs->attempts      = 2;
        $obs->lastAttemptAt = Fixtures::time('2026-12-01 08:00:00');

        self::assertSame(7200, NotificationPolicy::backoffSeconds(2));
        self::assertSame(86400, NotificationPolicy::backoffSeconds(20));
        self::assertFalse($this->policy->retryAllowed($obs, Fixtures::time('2026-12-01 09:59:00')));
        self::assertTrue($this->policy->retryAllowed($obs, Fixtures::time('2026-12-01 10:00:00')));

        $obs->attempts = NotificationPolicy::MAX_ATTEMPTS;

        self::assertFalse($this->policy->retryAllowed($obs, Fixtures::time('2027-01-01 00:00:00')));
    }

    public function testDigestTiming(): void
    {
        $s   = new Settings();
        $now = Fixtures::time('2026-12-08 08:00:00');

        self::assertTrue($this->policy->digestDue(null, $s, $now, 1), 'First digest goes out on the first run with updates.');
        self::assertFalse($this->policy->digestDue(null, $s, $now, 0), 'Never an empty all-clear digest.');
        self::assertFalse($this->policy->digestDue(Fixtures::time('2026-12-03 08:00:00'), $s, $now, 3));
        self::assertTrue($this->policy->digestDue(Fixtures::time('2026-12-01 08:30:00'), $s, $now, 3), 'Tolerates scheduler drift.');
        self::assertFalse($this->policy->digestDue(null, new Settings(digestEnabled: false), $now, 3));
    }

    public function testFailureAlertThresholdAndRepeat(): void
    {
        $s   = new Settings(failureThreshold: 3);
        $now = Fixtures::time('2026-12-10 08:00:00');

        self::assertFalse($this->policy->failureAlertDue(2, null, $s, $now));
        self::assertTrue($this->policy->failureAlertDue(3, null, $s, $now));
        self::assertFalse($this->policy->failureAlertDue(4, Fixtures::time('2026-12-09 08:00:00'), $s, $now));
        self::assertTrue($this->policy->failureAlertDue(10, Fixtures::time('2026-12-03 08:00:00'), $s, $now));
    }
}
