<?php

namespace Buchs\Maintenance\Tests\Support;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\MailMessage;
use Buchs\Plugin\Task\Buchsmaintenance\Service\MailSendException;
use Buchs\Plugin\Task\Buchsmaintenance\Service\MailTransportInterface;

final class FakeMailer implements MailTransportInterface
{
    /** @var array<array{recipients: string[], message: MailMessage}> */
    public array $sent = [];

    /** Number of upcoming send() calls that fail. */
    public int $failNext = 0;

    public bool $transient = true;

    public function send(array $recipients, MailMessage $message): void
    {
        if ($this->failNext > 0) {
            $this->failNext--;

            throw new MailSendException('SMTP connect() failed', $this->transient);
        }

        $this->sent[] = ['recipients' => $recipients, 'message' => $message];
    }

    /**
     * @return string[]
     */
    public function subjects(): array
    {
        return array_map(static fn (array $s) => $s['message']->subject, $this->sent);
    }
}
