<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Service;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\MailMessage;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

interface MailTransportInterface
{
    /**
     * Hand the message to the mailer. Success means the mailer accepted it, not that it was delivered.
     *
     * @param  string[]  $recipients
     *
     * @throws MailSendException
     */
    public function send(array $recipients, MailMessage $message): void;
}
