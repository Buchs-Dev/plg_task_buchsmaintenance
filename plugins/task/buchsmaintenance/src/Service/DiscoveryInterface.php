<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Service;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\DiscoveryResult;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

interface DiscoveryInterface
{
    /**
     * Refresh native update information and return the offered updates.
     * Must not throw: failures are reported through DiscoveryResult::$status.
     */
    public function discover(Settings $settings, \DateTimeImmutable $now): DiscoveryResult;
}
