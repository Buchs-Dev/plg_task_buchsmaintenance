<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Domain;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Freshness information rendered into every email.
 */
final class ScanContext
{
    /**
     * @param  string[]  $problems
     */
    public function __construct(
        public readonly \DateTimeImmutable $scanTime,
        public readonly DiscoveryStatus $status,
        public readonly array $problems = [],
        public readonly int $disabledSites = 0,
        public readonly ?\DateTimeImmutable $lastCompleteScan = null,
        public readonly int $consecutiveFailures = 0,
    ) {
    }
}
