<?php

namespace Buchs\Maintenance\Tests\Unit;

use Buchs\Maintenance\Tests\Support\Fixtures;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Observation;
use Buchs\Plugin\Task\Buchsmaintenance\Service\LinkBuilder;
use PHPUnit\Framework\TestCase;

final class LinkBuilderTest extends TestCase
{
    public function testBuildsNativeAdministratorRoutes(): void
    {
        $links = LinkBuilder::forSite('https://www.buchs.dk/');

        self::assertSame('https://www.buchs.dk/administrator/index.php?option=com_joomlaupdate', $links->core());
        self::assertSame('https://www.buchs.dk/administrator/index.php?option=com_installer&view=update', $links->allExtensionUpdates());
        self::assertSame(
            'https://www.buchs.dk/administrator/index.php?option=com_installer&view=update&filter%5Bsearch%5D=eid%3A42',
            $links->extension(42)
        );
    }

    public function testFallsBackToListWithoutExtensionId(): void
    {
        $links = LinkBuilder::forSite('https://buchs.dk');

        self::assertSame($links->allExtensionUpdates(), $links->extension(0));
    }

    public function testKeepsExistingQueryFromLoginUrlPlugins(): void
    {
        $links = new LinkBuilder('https://buchs.dk/administrator/index.php?secret=1');

        self::assertSame('https://buchs.dk/administrator/index.php?secret=1&option=com_joomlaupdate', $links->core());
    }

    public function testLinksForObservations(): void
    {
        $links = LinkBuilder::forSite('https://buchs.dk');
        $core  = Observation::fromItem(Fixtures::item(core: true, eid: 211, installed: '6.2.1', target: '6.2.2'), Fixtures::time());
        $ext   = Observation::fromItem(Fixtures::item(eid: 7), Fixtures::time());

        self::assertSame($links->core(), $links->forObservation($core));
        self::assertSame($links->extension(7), $links->forObservation($ext));
    }
}
