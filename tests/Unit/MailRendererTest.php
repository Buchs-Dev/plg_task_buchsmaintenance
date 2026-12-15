<?php

namespace Buchs\Maintenance\Tests\Unit;

use Buchs\Maintenance\Tests\Support\Fixtures;
use Buchs\Maintenance\Tests\Support\KeyTranslator;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\DiscoveryStatus;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Observation;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\ScanContext;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Severity;
use Buchs\Plugin\Task\Buchsmaintenance\Service\LinkBuilder;
use Buchs\Plugin\Task\Buchsmaintenance\Service\MailRenderer;
use PHPUnit\Framework\TestCase;

final class MailRendererTest extends TestCase
{
    private KeyTranslator $t;

    protected function setUp(): void
    {
        $this->t = new KeyTranslator();
    }

    private function renderer(string $tag = 'en-GB'): MailRenderer
    {
        $this->t = new KeyTranslator($tag);

        return new MailRenderer($this->t, LinkBuilder::forSite('https://buchs.dk'), 'Buchs <Site>', 'buchs.dk');
    }

    public function testSecurityAlertContent(): void
    {
        $obs = Observation::fromItem(Fixtures::item(element: 'jce', eid: 12, severity: Severity::High, name: 'JCE Editor'), Fixtures::time());
        $msg = $this->renderer()->securityAlert([$obs], new ScanContext(Fixtures::time(), DiscoveryStatus::Complete));

        self::assertSame('[Buchs Maintenance] Security updates — buchs.dk', $msg->subject);
        self::assertStringContainsString('JCE Editor', $msg->text);
        self::assertStringContainsString('2.9.0 → 2.9.1', $msg->text);
        self::assertStringContainsString('Security update: high', $msg->text);
        self::assertStringContainsString('option=com_installer&view=update&filter%5Bsearch%5D=eid%3A12', $msg->text);
        self::assertStringContainsString('option=com_installer&amp;view=update', $msg->html);
        self::assertStringContainsString('Buchs &lt;Site&gt;', $msg->html);
        self::assertSame([], $this->t->missing, 'Missing language keys: ' . implode(', ', $this->t->missing));
    }

    public function testVendorValuesAreEscapedAndSubjectHasNoLineBreaks(): void
    {
        $obs = Observation::fromItem(
            Fixtures::item(name: "<script>alert(1)</script>\r\nBcc: x@y.z", target: '2.0"><img src=x onerror=alert(1)>'),
            Fixtures::time()
        );
        $msg = $this->renderer()->digest([$obs], new ScanContext(Fixtures::time(), DiscoveryStatus::Complete));

        self::assertStringNotContainsString('<script>', $msg->html);
        self::assertStringNotContainsString('<img', $msg->html);
        self::assertStringContainsString('&lt;script&gt;', $msg->html);
        self::assertStringNotContainsString("\r", $msg->text);
        self::assertDoesNotMatchRegularExpression('/[\r\n]/', $msg->subject);
    }

    public function testUnknownIsNeverPresentedAsSafe(): void
    {
        $core = Observation::fromItem(Fixtures::item(core: true, installed: '6.2.1', target: '6.2.2', eid: 211), Fixtures::time());
        $msg  = $this->renderer()->digest([$core], new ScanContext(Fixtures::time(), DiscoveryStatus::Complete));

        self::assertStringContainsString('Unknown — Joomla does not publish a machine-readable severity', $msg->text);
        self::assertStringContainsString('Review Joomla update: https://buchs.dk/administrator/index.php?option=com_joomlaupdate', $msg->text);
        self::assertStringContainsString('Limitations:', $msg->text);
    }

    public function testPartialScanIsFlaggedAndStaleItemsMarked(): void
    {
        $obs = Observation::fromItem(Fixtures::item(), Fixtures::time('2026-11-20 08:00:00'));
        $ctx = new ScanContext(
            Fixtures::time(),
            DiscoveryStatus::Partial,
            ['Could not open update site #3 "Vendor", URL: [URL]'],
            2,
            Fixtures::time('2026-11-28 08:00:00'),
        );
        $msg = $this->renderer()->digest([$obs], $ctx);

        self::assertStringContainsString('INCOMPLETE', $msg->text);
        self::assertStringContainsString('Last complete check: 2026-11-28 08:00 UTC', $msg->text);
        self::assertStringContainsString('2 update site(s) are disabled', $msg->text);
        self::assertStringContainsString('last confirmed 2026-11-20 08:00 UTC', $msg->text);
        self::assertStringContainsString('Vendor', $msg->html);
    }

    public function testMajorCoreUpgradeIsFlagged(): void
    {
        $core = Observation::fromItem(Fixtures::item(core: true, installed: '6.4.0', target: '7.0.0', eid: 211), Fixtures::time());
        $msg  = $this->renderer()->digest([$core], new ScanContext(Fixtures::time(), DiscoveryStatus::Complete));

        self::assertStringContainsString('Major Joomla upgrade', $msg->text);
    }

    public function testDanishLanguageIsComplete(): void
    {
        $obs = Observation::fromItem(Fixtures::item(severity: Severity::Critical), Fixtures::time());
        $r   = $this->renderer('da-DK');
        $ctx = new ScanContext(Fixtures::time(), DiscoveryStatus::Failed, ['x'], 1, null, 3);

        $alert = $r->securityAlert([$obs], $ctx);
        $r->digest([$obs], $ctx);
        $r->failureAlert($ctx);
        $r->testMail(Fixtures::time());

        self::assertSame('[Buchs Maintenance] Sikkerhedsopdateringer — buchs.dk', $alert->subject);
        self::assertSame([], $this->t->missing);
    }
}
