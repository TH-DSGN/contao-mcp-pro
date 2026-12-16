<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Server;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Logger handed to mcp/sdk. The SDK logs tool arguments and results in the log
 * context at debug level; with Contao's fingers_crossed handler those records
 * would be flushed to disk on the next error. This wrapper drops everything below
 * "warning" and never forwards the context, so no field content reaches the log.
 */
final class ContentFreeLogger extends AbstractLogger
{
    private const LEVELS = [LogLevel::WARNING, LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY];

    public function __construct(private readonly LoggerInterface $inner)
    {
    }

    /**
     * @param array<mixed> $context
     */
    public function log(mixed $level, \Stringable|string $message, array $context = []): void
    {
        if (\in_array($level, self::LEVELS, true)) {
            $this->inner->log($level, '[mcp/sdk] '.$message);
        }
    }
}
