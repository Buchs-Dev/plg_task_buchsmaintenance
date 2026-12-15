<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Service;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class MailSendException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $transient = true, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
