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

/**
 * Retries transient mailer failures a bounded number of times within one run.
 * Further retries happen on later runs (see NotificationPolicy::backoffSeconds()).
 */
final class RetryingMailTransport implements MailTransportInterface
{
    /** @var callable(int): void */
    private $sleeper;

    /**
     * @param  int[]  $delays  Seconds to wait before each retry
     */
    public function __construct(
        private readonly MailTransportInterface $inner,
        private readonly array $delays = [2, 5],
        ?callable $sleeper = null,
    ) {
        $this->sleeper = $sleeper ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    public function send(array $recipients, MailMessage $message): void
    {
        $attempt = 0;

        while (true) {
            try {
                $this->inner->send($recipients, $message);

                return;
            } catch (MailSendException $e) {
                if (!$e->transient || $attempt >= \count($this->delays)) {
                    throw $e;
                }

                ($this->sleeper)($this->delays[$attempt]);
                $attempt++;
            }
        }
    }
}
