<?php

namespace Buchs\Maintenance\Tests\Unit;

use Buchs\Plugin\Task\Buchsmaintenance\Service\UrlSanitizer;
use PHPUnit\Framework\TestCase;

final class UrlSanitizerTest extends TestCase
{
    public function testAllowsOnlyHttpUrls(): void
    {
        self::assertNull(UrlSanitizer::external('javascript:alert(1)'));
        self::assertNull(UrlSanitizer::external('ftp://example.com/x'));
        self::assertNull(UrlSanitizer::external('https://exa mple.com'));
        self::assertNull(UrlSanitizer::external('"><script>'));
        self::assertNull(UrlSanitizer::external(''));
        self::assertSame('https://example.com/notes', UrlSanitizer::external('https://example.com/notes'));
    }

    public function testStripsCredentialsAndDownloadKeys(): void
    {
        $url = UrlSanitizer::external('https://user:pw@vendor.com/dl?dlid=SECRET&version=2&api_token=x&ID=5');

        self::assertSame('https://vendor.com/dl?version=2&ID=5', $url);
        self::assertStringNotContainsString('SECRET', (string) $url);
    }

    public function testScrubTextRemovesUrlsAndMarkup(): void
    {
        $text = UrlSanitizer::scrubText('Could not open update site #4 &quot;Vendor&quot;, URL: <b>https://vendor.com/updates.xml?dlid=abc</b>');

        self::assertSame('Could not open update site #4 "Vendor", URL: [URL]', $text);
    }

    public function testScrubTextDoesNotResurrectEncodedMarkup(): void
    {
        $text = UrlSanitizer::scrubText('Vendor &lt;script&gt;alert(1)&lt;/script&gt; &amp;lt;img src=x onerror=alert(1)&amp;gt;');

        self::assertStringNotContainsString('<script', $text);
        self::assertStringNotContainsString('<img', $text);
    }

    public function testScrubTextTruncates(): void
    {
        self::assertSame(20, mb_strlen(UrlSanitizer::scrubText(str_repeat('x', 100), 20)));
    }
}
