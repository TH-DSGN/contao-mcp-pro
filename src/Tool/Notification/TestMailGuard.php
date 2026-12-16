<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * While nc_send_test runs, every e-mail goes to the test address only: To, CC, BCC and
 * the SMTP envelope are replaced, whatever the message configuration says.
 *
 * E-mails that the mailer would put into the message queue are not queued: the
 * queued event only sees a copy, and a worker would later send the original
 * without this guard. They are rewritten and sent right away through the
 * transports instead, which dispatches the event again for the actual delivery.
 */
final class TestMailGuard
{
    public const HEADER = 'X-Contao-Mcp-Test';

    private string|null $address = null;

    private int $count = 0;

    public function __construct(
        #[Autowire(service: 'mailer.transports')]
        private readonly TransportInterface $transports,
    ) {
    }

    /**
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return array{0: T, 1: int} result and number of e-mails delivered to the test address
     */
    public function run(string $address, \Closure $operation): array
    {
        $this->address = $address;
        $this->count = 0;

        try {
            return [$operation(), $this->count];
        } finally {
            $this->address = null;
        }
    }

    #[AsEventListener(priority: -2048)]
    public function onMessage(MessageEvent $event): void
    {
        if (null === $this->address) {
            return;
        }

        $recipient = new Address($this->address);
        $message = $event->getMessage();

        if ($message instanceof Email) {
            $message->to($recipient)->cc()->bcc();
            $subject = (string) $message->getSubject();

            if (!str_starts_with($subject, '[TEST] ')) {
                $message->subject('[TEST] '.$subject);
            }

            if (!$message->getHeaders()->has(self::HEADER)) {
                $message->getHeaders()->addTextHeader(self::HEADER, '1');
            }
        }

        $envelope = new Envelope($event->getEnvelope()->getSender(), [$recipient]);

        if ($event->isQueued()) {
            // Throws on failure, so the Notification Center reports the delivery as failed
            $this->transports->send($message, $envelope);
            $event->reject();

            return;
        }

        $event->setEnvelope($envelope);
        ++$this->count;
    }
}
