<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

/**
 * A field value was rejected (DCA validation or a save_callback).
 */
final class FieldError extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $notEditable = false,
    ) {
        parent::__construct($message);
    }
}
