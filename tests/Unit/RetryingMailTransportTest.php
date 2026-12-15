<?php

namespace Buchs\Maintenance\Tests\Unit;

use Buchs\Maintenance\Tests\Support\FakeMailer;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\MailMessage;
use Buchs\Plugin\Task\Buchsmaintenance\Service\MailSendException;
use Buchs\Plugin\Task\Buchsmaintenance\Service\RetryingMailTransport;
use PHPUnit\Framework\TestCase;

final class RetryingMailTransportTest extends TestCase
{
    public function testRetriesTransientFailuresWithBoundedDelays(): void
    {
        $inner          = new FakeMailer();
        $inner->failNext = 2;
        $slept          = [];
        $transport      = new RetryingMailTransport($inner, [2, 5], function (int $s) use (&$slept) {
            $slept[] = $s;
        });

        $transport->send(['a@b.dk'], new MailMessage('s', 'h', 't'));

        self::assertCount(1, $inner->sent);
        self::assertSame([2, 5], $slept);
    }

    public function testGivesUpAfterLastRetry(): void
    {
        $inner           = new FakeMailer();
        $inner->failNext = 3;
        $transport       = new RetryingMailTransport($inner, [1, 1], static function (): void {
        });

        $this->expectException(MailSendException::class);
        $transport->send(['a@b.dk'], new MailMessage('s', 'h', 't'));
    }

    public function testDoesNotRetryPermanentFailures(): void
    {
        $inner            = new FakeMailer();
        $inner->failNext  = 1;
        $inner->transient = false;
        $slept            = 0;
        $transport        = new RetryingMailTransport($inner, [1], function () use (&$slept) {
            $slept++;
        });

        try {
            $transport->send(['a@b.dk'], new MailMessage('s', 'h', 't'));
            self::fail('Expected exception');
        } catch (MailSendException) {
            self::assertSame(0, $slept);
        }
    }
}
