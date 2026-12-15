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

final class RunReport
{
    public bool $lockBusy          = false;
    public ?DiscoveryStatus $status = null;
    public int $updatesSeen        = 0;
    public int $resolved           = 0;
    public int $alertItemsSent     = 0;
    public bool $digestSent        = false;
    public bool $failureAlertSent  = false;
    public int $mailFailures       = 0;
    public ?string $error          = null;

    /**
     * Whether the scheduler should record this run as failed.
     */
    public function isFailure(): bool
    {
        return $this->error !== null
            || $this->status === DiscoveryStatus::Failed
            || $this->mailFailures > 0;
    }
}
