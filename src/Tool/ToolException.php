<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool;

/**
 * Thrown by tools to return a structured error to the client. The message and hint are
 * sent to the client, so they must never contain paths, stack traces or secrets.
 */
final class ToolException extends \RuntimeException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        string $message,
        public readonly string|null $hint = null,
        public readonly array $details = [],
        \Throwable|null $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = ['error' => $this->errorCode->value, 'message' => $this->getMessage()];

        if (null !== $this->hint) {
            $data['hint'] = $this->hint;
        }

        if ([] !== $this->details) {
            $data['details'] = $this->details;
        }

        return $data;
    }
}
