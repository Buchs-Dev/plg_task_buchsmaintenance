<?php

namespace Buchs\Maintenance\Tests\Unit;

use Buchs\Plugin\Task\Buchsmaintenance\Service\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    public function testDefaultsMatchSpecification(): void
    {
        $s = Settings::fromParams(null);

        self::assertSame([], $s->recipients);
        self::assertTrue($s->monitorCore);
        self::assertTrue($s->monitorExtensions);
        self::assertTrue($s->digestEnabled);
        self::assertSame(7, $s->digestIntervalDays);
        self::assertFalse($s->unknownImmediate);
        self::assertSame([], $s->exclusions);
        self::assertSame(90, $s->retentionDays);
        self::assertFalse($s->useLoginUrlEvent);
    }

    public function testParsesAndValidatesRecipients(): void
    {
        $s = Settings::fromParams((object) ['recipients' => "drift@buchs.dk, ops@example.com\nnot-an-email; DRIFT@buchs.dk"]);

        self::assertSame(['drift@buchs.dk', 'ops@example.com'], $s->recipients);
        self::assertSame(['not-an-email'], $s->invalidRecipients);
    }

    public function testRejectsHeaderInjectionInRecipients(): void
    {
        $s = Settings::fromParams(['recipients' => "a@b.dk\r\nBcc: evil@example.com"]);

        self::assertSame(['a@b.dk', 'evil@example.com'], $s->recipients, 'Line breaks only separate entries; each entry must be a valid address.');
        self::assertSame(['Bcc:'], $s->invalidRecipients);
    }

    public function testNormalisesSiteUrl(): void
    {
        self::assertSame('https://www.buchs.dk', Settings::normaliseSiteUrl('https://www.buchs.dk/'));
        self::assertSame('https://buchs.dk/sub', Settings::normaliseSiteUrl('https://buchs.dk/sub/administrator/index.php'));
        self::assertSame('http://localhost:8080', Settings::normaliseSiteUrl('http://localhost:8080/administrator'));
        self::assertSame('', Settings::normaliseSiteUrl('javascript:alert(1)'));
        self::assertSame('', Settings::normaliseSiteUrl('buchs.dk'));
    }

    public function testExclusionsAreCaseInsensitiveAndIgnoreComments(): void
    {
        $s = Settings::fromParams(['exclusions' => "# comment\nPlugin|JCE|editors|0\n\n"]);

        self::assertTrue($s->isExcluded('plugin|jce|editors|0'));
        self::assertFalse($s->isExcluded('plugin|jce|editors|1'));
    }

    public function testClampsNumbersAndValidatesLanguage(): void
    {
        $s = Settings::fromParams(['digest_interval_days' => 0, 'retention_days' => 1, 'failure_threshold' => 999, 'language_override' => '../evil']);

        self::assertSame(1, $s->digestIntervalDays);
        self::assertSame(7, $s->retentionDays);
        self::assertSame(50, $s->failureThreshold);
        self::assertSame('', $s->language);
        self::assertSame('da-DK', Settings::fromParams(['language_override' => 'da-DK'])->language);
    }
}
