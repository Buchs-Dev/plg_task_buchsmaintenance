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

enum DiscoveryStatus: string
{
    /** Every enabled update source answered. */
    case Complete = 'complete';

    /** At least one update source failed; results are incomplete. */
    case Partial = 'partial';

    /** Discovery threw; results cannot be trusted. */
    case Failed = 'failed';

    public function languageKey(): string
    {
        return 'PLG_TASK_BUCHSMAINTENANCE_DISCOVERY_' . strtoupper($this->value);
    }
}
