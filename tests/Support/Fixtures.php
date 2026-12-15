<?php

namespace Buchs\Maintenance\Tests\Support;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\Observation;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Severity;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\UpdateItem;

final class Fixtures
{
    public static function item(
        string $element = 'jce',
        string $installed = '2.9.0',
        string $target = '2.9.1',
        Severity $severity = Severity::Unknown,
        int $eid = 100,
        int $packageId = 0,
        bool $core = false,
        string $name = '',
        string $type = 'component',
    ): UpdateItem {
        return new UpdateItem(
            identity: $core ? 'file|joomla||0' : UpdateItem::makeIdentity($type, $element, '', 1),
            extensionId: $eid,
            name: $name !== '' ? $name : ($core ? 'Joomla CMS' : ucfirst($element)),
            installedVersion: $installed,
            targetVersion: $target,
            severity: $severity,
            infoUrl: 'https://example.com/' . $element . '/release',
            isCore: $core,
            packageId: $packageId,
        );
    }

    public static function observation(Severity $severity = Severity::Unknown, ?\DateTimeImmutable $at = null): Observation
    {
        return Observation::fromItem(self::item(severity: $severity), $at ?? self::time());
    }

    public static function time(string $when = '2026-12-01 08:00:00'): \DateTimeImmutable
    {
        return new \DateTimeImmutable($when, new \DateTimeZone('UTC'));
    }
}
