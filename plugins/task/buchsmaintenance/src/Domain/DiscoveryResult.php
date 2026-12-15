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

final class DiscoveryResult
{
    /**
     * @param  UpdateItem[]  $items     Updates offered in this scan
     * @param  string[]      $problems  Sanitised problem descriptions (no URLs, no secrets)
     */
    public function __construct(
        public readonly DiscoveryStatus $status,
        public readonly array $items,
        public readonly array $problems = [],
        public readonly int $disabledSites = 0,
    ) {
    }
}
