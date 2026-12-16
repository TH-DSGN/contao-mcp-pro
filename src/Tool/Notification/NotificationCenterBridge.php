<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Reads notification types and token definitions from terminal42/notification_center
 * without a hard dependency: the services are injected only when the bundle is
 * installed and are called through their public API.
 */
final class NotificationCenterBridge
{
    public const CONTEXTS = ['email', 'text', 'html', 'file'];

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly object|null $notificationCenter = null,
        private readonly object|null $typeRegistry = null,
    ) {
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        $all = [$this->typeRegistry, 'all'];

        if (!\is_callable($all)) {
            return [];
        }

        $types = $all();

        return \is_array($types) ? array_map('strval', array_keys($types)) : [];
    }

    /**
     * Tokens of a notification type with the field contexts they may be used in
     * (email = recipient and address fields, text = subject and text, html = HTML
     * body, file = attachment tokens).
     *
     * @return list<array{name: string, label: string, contexts: list<string>}>
     */
    public function tokens(string $type): array
    {
        $definitions = [$this->notificationCenter, 'getTokenDefinitionsForNotificationType'];

        if (!\is_callable($definitions) || !\in_array($type, $this->types(), true)) {
            return [];
        }

        $tokens = [];

        foreach ($this->definitions($definitions, $type, '') as $name => $label) {
            $tokens[$name] = ['name' => $name, 'label' => $label, 'contexts' => []];
        }

        foreach (self::CONTEXTS as $context) {
            foreach (array_keys($this->definitions($definitions, $type, $context)) as $name) {
                if (isset($tokens[$name])) {
                    $tokens[$name]['contexts'][] = $context;
                }
            }
        }

        return array_values($tokens);
    }

    /**
     * Sends a notification through the Notification Center and returns one entry per
     * message: delivered or the reason it was not.
     *
     * @param array<string, string> $tokens
     *
     * @return list<array{message_id: int|null, delivered: bool, error: string|null}>
     */
    public function send(int $notificationId, array $tokens, string|null $locale): array
    {
        $send = [$this->notificationCenter, 'sendNotification'];

        if (!\is_callable($send)) {
            return [];
        }

        $receipts = [];

        $result = $send($notificationId, $tokens, $locale);

        foreach (is_iterable($result) ? $result : [] as $receipt) {
            $delivered = [$receipt, 'wasDelivered'];
            $exception = [$receipt, 'getException'];
            $parcel = [$receipt, 'getParcel'];
            $messageId = null;

            if (\is_callable($parcel) && \is_callable($config = [$parcel(), 'getMessageConfig']) && \is_callable($id = [$config(), 'getId'])) {
                $messageId = (int) $id();
            }

            $error = \is_callable($exception) ? $exception() : null;

            if ($error instanceof \Throwable) {
                $error = $error->getPrevious() ?? $error;
            }

            $receipts[] = [
                'message_id' => $messageId,
                'delivered' => \is_callable($delivered) && true === $delivered(),
                'error' => $error instanceof \Throwable ? self::safeMessage($error->getMessage()) : null,
            ];
        }

        return $receipts;
    }

    /**
     * Transport errors may contain a DSN with credentials.
     */
    public static function safeMessage(string $message): string
    {
        return (string) preg_replace('~([a-z][a-z0-9+.-]*://)[^@\s/]+@~i', '$1***@', $message);
    }

    /**
     * @return array<string, string> token name => label
     */
    private function definitions(callable $definitions, string $type, string $context): array
    {
        $result = [];

        foreach ((array) $definitions($type, $context) as $definition) {
            $name = [$definition, 'getTokenName'];
            $key = [$definition, 'getTranslationKey'];

            if (!\is_callable($name)) {
                continue;
            }

            $result[(string) $name()] = \is_callable($key) ? $this->label($key()) : '';
        }

        return $result;
    }

    private function label(mixed $key): string
    {
        if ($key instanceof TranslatableInterface) {
            return $key->trans($this->translator);
        }

        if (!\is_string($key) || '' === $key) {
            return '';
        }

        $id = 'nc_tokens.'.$key;
        $label = $this->translator->trans($id, [], 'contao_nc_tokens');

        return $label === $id ? '' : $label;
    }
}
