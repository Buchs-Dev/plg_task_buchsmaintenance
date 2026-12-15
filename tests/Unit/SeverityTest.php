<?php

namespace Buchs\Maintenance\Tests\Unit;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\Severity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SeverityTest extends TestCase
{
    public static function rawValues(): array
    {
        return [
            'null (no metadata)'        => [null, Severity::Unknown],
            'empty string'              => ['', Severity::Unknown],
            'zero is not "safe"'        => [0, Severity::Unknown],
            'string zero'               => ['0', Severity::Unknown],
            'garbage'                   => ['high', Severity::Unknown],
            'out of range'              => [9, Severity::Unknown],
            'negative'                  => [-1, Severity::Unknown],
            'low'                       => [1, Severity::Low],
            'medium as string'          => ['2', Severity::Medium],
            'high'                      => [3, Severity::High],
            'critical'                  => [4, Severity::Critical],
        ];
    }

    #[DataProvider('rawValues')]
    public function testMapsJoomlaSecurityColumn(mixed $raw, Severity $expected): void
    {
        self::assertSame($expected, Severity::fromJoomla($raw));
    }

    public function testOnlyClassifiedLevelsCountAsSecurity(): void
    {
        self::assertFalse(Severity::Unknown->isSecurity());
        self::assertTrue(Severity::Low->isSecurity());
        self::assertTrue(Severity::Critical->isSecurity());
    }
}
