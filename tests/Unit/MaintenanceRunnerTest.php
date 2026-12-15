<?php

namespace Buchs\Maintenance\Tests\Unit;

use Buchs\Maintenance\Tests\Support\FakeDiscovery;
use Buchs\Maintenance\Tests\Support\FakeMailer;
use Buchs\Maintenance\Tests\Support\Fixtures;
use Buchs\Maintenance\Tests\Support\InMemoryStateStore;
use Buchs\Maintenance\Tests\Support\KeyTranslator;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\DiscoveryResult;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\DiscoveryStatus;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\RunReport;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Severity;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\UpdateItem;
use Buchs\Plugin\Task\Buchsmaintenance\Service\LinkBuilder;
use Buchs\Plugin\Task\Buchsmaintenance\Service\MailRenderer;
use Buchs\Plugin\Task\Buchsmaintenance\Service\MaintenanceRunner;
use Buchs\Plugin\Task\Buchsmaintenance\Service\NotificationPolicy;
use Buchs\Plugin\Task\Buchsmaintenance\Service\Settings;
use PHPUnit\Framework\TestCase;

final class MaintenanceRunnerTest extends TestCase
{
    private InMemoryStateStore $state;
    private FakeMailer $mailer;
    private FakeDiscovery $discovery;

    /** @var array<array{0: string, 1: string}> */
    private array $log = [];

    protected function setUp(): void
    {
        $this->state     = new InMemoryStateStore();
        $this->mailer    = new FakeMailer();
        $this->discovery = new FakeDiscovery(new DiscoveryResult(DiscoveryStatus::Complete, []));
    }

    /**
     * @param  UpdateItem[]  $items
     */
    private function scan(string $when, array $items, DiscoveryStatus $status = DiscoveryStatus::Complete, ?Settings $settings = null): RunReport
    {
        $settings ??= new Settings(recipients: ['drift@buchs.dk']);

        $this->discovery->next = new DiscoveryResult($status, $items, $status === DiscoveryStatus::Complete ? [] : ['Could not open update site']);

        $runner = new MaintenanceRunner(
            $this->discovery,
            $this->state,
            $this->mailer,
            new NotificationPolicy(),
            new MailRenderer(new KeyTranslator(), LinkBuilder::forSite('https://buchs.dk'), 'Buchs', 'buchs.dk'),
            $settings,
            function (string $message, string $priority): void {
                $this->log[] = [$priority, $message];
            },
        );

        return $runner->run(Fixtures::time($when));
    }

    public function testNoUpdatesSendsNothing(): void
    {
        $report = $this->scan('2026-12-01 08:00:00', []);

        self::assertSame([], $this->mailer->sent);
        self::assertFalse($report->isFailure());
        self::assertSame('complete', $this->state->get('last_scan_status'));
    }

    public function testSecurityAlertIsSentOnceAndDigestOnFirstRun(): void
    {
        $item = Fixtures::item(severity: Severity::High);

        $this->scan('2026-12-01 08:00:00', [$item]);
        self::assertSame([
            '[Buchs Maintenance] Security updates — buchs.dk',
            '[Buchs Maintenance] Weekly updates — buchs.dk',
        ], $this->mailer->subjects());

        $this->scan('2026-12-02 08:00:00', [$item]);
        self::assertCount(2, $this->mailer->sent, 'No repeat alert or digest the next day.');

        $this->scan('2026-12-08 08:00:00', [$item]);
        self::assertSame('[Buchs Maintenance] Weekly updates — buchs.dk', $this->mailer->subjects()[2], 'Weekly digest still lists it.');
        self::assertCount(3, $this->mailer->sent);
    }

    public function testEscalationAndNewTargetTriggerNewAlerts(): void
    {
        $this->scan('2026-12-01 08:00:00', [Fixtures::item(severity: Severity::Medium)]);
        $this->scan('2026-12-02 08:00:00', [Fixtures::item(severity: Severity::Critical)]);
        $this->scan('2026-12-03 08:00:00', [Fixtures::item(target: '2.9.2', severity: Severity::Critical)]);

        $alerts = array_values(array_filter($this->mailer->subjects(), static fn ($s) => str_contains($s, 'Security')));

        self::assertCount(3, $alerts);
        self::assertNotNull($this->state->find('component|jce||1', '2.9.1')?->resolvedAt, 'Superseded target is resolved.');
    }

    public function testOrdinaryUpdatesOnlyAppearInDigest(): void
    {
        $this->scan('2026-12-01 08:00:00', [Fixtures::item()]);

        self::assertSame(['[Buchs Maintenance] Weekly updates — buchs.dk'], $this->mailer->subjects());
    }

    public function testUnknownImmediateOptIn(): void
    {
        $settings = new Settings(recipients: ['drift@buchs.dk'], unknownImmediate: true, digestEnabled: false);

        $this->scan('2026-12-01 08:00:00', [Fixtures::item()], settings: $settings);
        $this->scan('2026-12-02 08:00:00', [Fixtures::item()], settings: $settings);

        self::assertSame(['[Buchs Maintenance] Updates with unknown security status — buchs.dk'], $this->mailer->subjects());
    }

    public function testFailedSendIsNotMarkedAndRetriedWithBackoff(): void
    {
        $item                  = Fixtures::item(severity: Severity::Critical);
        $this->mailer->failNext = 1;

        $report = $this->scan('2026-12-01 08:00:00', [$item], settings: new Settings(recipients: ['drift@buchs.dk'], digestEnabled: false));

        self::assertTrue($report->isFailure());
        self::assertSame([], $this->mailer->sent);
        $obs = $this->state->find('component|jce||1', '2.9.1');
        self::assertNull($obs->notifiedSeverity);
        self::assertSame(1, $obs->attempts);
        self::assertSame('SMTP connect() failed', $obs->lastError);

        $this->scan('2026-12-01 08:30:00', [$item], settings: new Settings(recipients: ['drift@buchs.dk'], digestEnabled: false));
        self::assertSame([], $this->mailer->sent, 'Backoff not yet elapsed.');

        $this->scan('2026-12-01 09:00:00', [$item], settings: new Settings(recipients: ['drift@buchs.dk'], digestEnabled: false));
        self::assertCount(1, $this->mailer->sent);
        self::assertSame(Severity::Critical->value, $this->state->find('component|jce||1', '2.9.1')->notifiedSeverity);
    }

    public function testPartialScanPreservesLastKnownStateAndCompleteScanResolves(): void
    {
        $this->scan('2026-12-01 08:00:00', [Fixtures::item()]);

        $this->scan('2026-12-02 08:00:00', [], DiscoveryStatus::Partial);
        self::assertNull($this->state->find('component|jce||1', '2.9.1')->resolvedAt, 'Partial scan must not conclude the update is gone.');

        $this->scan('2026-12-03 08:00:00', []);
        self::assertNotNull($this->state->find('component|jce||1', '2.9.1')->resolvedAt);
    }

    public function testRepeatedDiscoveryFailureAlertsOnceAtThreshold(): void
    {
        $settings = new Settings(recipients: ['drift@buchs.dk'], failureThreshold: 3);

        foreach (['01', '02', '03', '04'] as $day) {
            $this->scan("2026-12-$day 08:00:00", [], DiscoveryStatus::Failed, $settings);
        }

        self::assertSame(['[Buchs Maintenance] Update check failing — buchs.dk'], $this->mailer->subjects());
        self::assertSame('4', $this->state->get('consecutive_failures'));

        $this->scan('2026-12-05 08:00:00', [], DiscoveryStatus::Complete, $settings);
        self::assertSame('0', $this->state->get('consecutive_failures'));
        self::assertNull($this->state->get('failure_alert_at'));
    }

    public function testFailedDiscoveryIsReportedAsFailure(): void
    {
        self::assertTrue($this->scan('2026-12-01 08:00:00', [], DiscoveryStatus::Failed)->isFailure());
        self::assertFalse($this->scan('2026-12-02 08:00:00', [], DiscoveryStatus::Partial)->isFailure());
    }

    public function testConcurrentRunIsSkipped(): void
    {
        $this->state->lockToken = 'other-run';
        $this->state->lockUntil = Fixtures::time('2026-12-01 08:10:00');

        $report = $this->scan('2026-12-01 08:00:00', [Fixtures::item(severity: Severity::High)]);

        self::assertTrue($report->lockBusy);
        self::assertSame(0, $this->discovery->calls);
        self::assertSame([], $this->mailer->sent);

        $this->scan('2026-12-01 08:11:00', [Fixtures::item(severity: Severity::High)]);
        self::assertSame(1, $this->discovery->calls, 'Expired lock is taken over.');
        self::assertNull($this->state->lockToken, 'Lock released after run.');
    }

    public function testRetentionPrunesOldResolvedRecords(): void
    {
        $this->scan('2026-08-01 08:00:00', [Fixtures::item()]);
        $this->scan('2026-08-02 08:00:00', []);
        self::assertNotNull($this->state->find('component|jce||1', '2.9.1'));

        $this->scan('2026-11-15 08:00:00', []);
        self::assertNull($this->state->find('component|jce||1', '2.9.1'));
    }

    public function testRecipientsAreTheConfiguredOnes(): void
    {
        $this->scan('2026-12-01 08:00:00', [Fixtures::item()], settings: new Settings(recipients: ['a@buchs.dk', 'b@buchs.dk']));

        self::assertSame(['a@buchs.dk', 'b@buchs.dk'], $this->mailer->sent[0]['recipients']);
    }
}
