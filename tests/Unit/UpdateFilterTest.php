<?php

namespace Buchs\Maintenance\Tests\Unit;

use Buchs\Maintenance\Tests\Support\Fixtures;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Severity;
use Buchs\Plugin\Task\Buchsmaintenance\Service\Settings;
use Buchs\Plugin\Task\Buchsmaintenance\Service\UpdateFilter;
use PHPUnit\Framework\TestCase;

final class UpdateFilterTest extends TestCase
{
    public function testDropsRowsThatAreNotNewer(): void
    {
        $items = UpdateFilter::apply([
            Fixtures::item(core: true, installed: '6.2.2', target: '6.2.2'),
            Fixtures::item(element: 'old', installed: '2.0.0', target: '1.9.0'),
            Fixtures::item(element: 'new', installed: '1.0.0', target: '1.0.1'),
        ], new Settings());

        self::assertSame(['component|new||1'], array_map(static fn ($i) => $i->identity, $items));
    }

    public function testExclusionsAndMonitorFlags(): void
    {
        $all = [Fixtures::item(core: true, installed: '6.2.1', target: '6.2.2'), Fixtures::item(element: 'jce')];

        self::assertCount(1, UpdateFilter::apply($all, Settings::fromParams(['exclusions' => 'component|jce||1'])));
        self::assertCount(1, UpdateFilter::apply($all, Settings::fromParams(['monitor_core' => 0])));
        self::assertCount(1, UpdateFilter::apply($all, Settings::fromParams(['monitor_extensions' => 0])));
        self::assertTrue(UpdateFilter::apply($all, Settings::fromParams(['monitor_extensions' => 0]))[0]->isCore);
    }

    public function testKeepsHighestVersionAndHighestSeverityPerIdentity(): void
    {
        $items = UpdateFilter::apply([
            Fixtures::item(target: '2.9.1', severity: Severity::High),
            Fixtures::item(target: '2.9.2', severity: Severity::Unknown),
        ], new Settings());

        self::assertCount(1, $items);
        self::assertSame('2.9.2', $items[0]->targetVersion);
        self::assertSame(Severity::High, $items[0]->severity);
    }

    public function testHidesPackageChildrenAndInheritsTheirSeverity(): void
    {
        $items = UpdateFilter::apply([
            Fixtures::item(element: 'pkg_vendor', eid: 50, type: 'package'),
            Fixtures::item(element: 'com_vendor', eid: 51, packageId: 50, severity: Severity::Critical),
            Fixtures::item(element: 'orphan_child', eid: 61, packageId: 60),
        ], new Settings());

        $byIdentity = [];

        foreach ($items as $item) {
            $byIdentity[$item->identity] = $item;
        }

        self::assertArrayHasKey('package|pkg_vendor||1', $byIdentity);
        self::assertArrayNotHasKey('component|com_vendor||1', $byIdentity);
        self::assertArrayHasKey('component|orphan_child||1', $byIdentity, 'Child stays when its package has no update.');
        self::assertSame(Severity::Critical, $byIdentity['package|pkg_vendor||1']->severity);
    }

    public function testSortsCoreFirstThenBySeverity(): void
    {
        $items = UpdateFilter::apply([
            Fixtures::item(element: 'a'),
            Fixtures::item(element: 'b', severity: Severity::High),
            Fixtures::item(core: true, installed: '6.2.1', target: '6.2.2', eid: 211),
        ], new Settings());

        self::assertTrue($items[0]->isCore);
        self::assertSame(Severity::High, $items[1]->severity);
    }
}
