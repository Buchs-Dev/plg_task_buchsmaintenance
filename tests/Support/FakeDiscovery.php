<?php

namespace Buchs\Maintenance\Tests\Support;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\DiscoveryResult;
use Buchs\Plugin\Task\Buchsmaintenance\Service\DiscoveryInterface;
use Buchs\Plugin\Task\Buchsmaintenance\Service\Settings;

final class FakeDiscovery implements DiscoveryInterface
{
    public int $calls = 0;

    public function __construct(public DiscoveryResult $next)
    {
    }

    public function discover(Settings $settings, \DateTimeImmutable $now): DiscoveryResult
    {
        $this->calls++;

        return $this->next;
    }
}
