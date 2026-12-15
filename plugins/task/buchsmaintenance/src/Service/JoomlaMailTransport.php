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
use Joomla\CMS\Mail\Exception\MailDisabledException;
use Joomla\CMS\Mail\FormatConfigurableMailerInterface;
use Joomla\CMS\Mail\MailerFactoryInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Sends through Joomla's configured mailer (Global Configuration → Server → Mail), as multipart HTML + plain text.
 */
final class JoomlaMailTransport implements MailTransportInterface
{
    public function __construct(private readonly MailerFactoryInterface $factory)
    {
    }

    public function send(array $recipients, MailMessage $message): void
    {
        if (!$recipients) {
            throw new MailSendException('No valid recipients configured.', false);
        }

        try {
            $mailer = $this->factory->createMailer();

            foreach ($recipients as $recipient) {
                $mailer->addRecipient($recipient);
            }

            $mailer->setSubject($message->subject);

            if ($mailer instanceof FormatConfigurableMailerInterface) {
                $mailer->isHtml(true);
                $mailer->setBody($message->html);

                // Joomla\CMS\Mail\Mail extends PHPMailer, which carries the plain-text alternative in AltBody.
                if (property_exists($mailer, 'AltBody')) {
                    $mailer->AltBody = $message->text;
                }
            } else {
                $mailer->setBody($message->text);
            }

            $result = $mailer->send();
        } catch (MailDisabledException $e) {
            throw new MailSendException('Joomla mail sending is disabled in Global Configuration.', false, $e);
        } catch (\Throwable $e) {
            throw new MailSendException($e->getMessage(), true, $e);
        }

        if ($result === false) {
            throw new MailSendException('The mailer reported failure.', true);
        }
    }
}
