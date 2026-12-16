<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool;

use Psr\Log\LoggerInterface;
use ThDsgn\ContaoMcpBundle\Activity\ActivityLogger;
use ThDsgn\ContaoMcpBundle\License\LicenseGateInterface;

/**
 * Runs a tool and maps every failure to the fixed error format {error, message,
 * hint?}. Internal details only go to the log.
 */
final class ToolExecutor
{
    public function __construct(
        private readonly LicenseGateInterface $licenseGate,
        private readonly LoggerInterface|null $logger = null,
        private readonly ActivityLogger|null $activityLogger = null,
    ) {
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function execute(ToolInterface $tool, array $arguments, ToolContext $context): ToolOutcome
    {
        $start = hrtime(true);
        $outcome = $this->run($tool, $arguments, $context);

        $error = $outcome->isError ? ($outcome->data['error'] ?? ErrorCode::InternalError->value) : ActivityLogger::RESULT_OK;

        $this->activityLogger?->logToolCall(
            $context->user,
            $context->authMethod,
            $context->clientName,
            $tool->getName(),
            \is_string($error) ? $error : ErrorCode::InternalError->value,
            intdiv(hrtime(true) - $start, 1_000_000),
        );

        return $outcome;
    }

    /**
     * Nested JSON objects may arrive as stdClass; tools work with arrays only.
     *
     * @param array<mixed> $arguments
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $arguments): array
    {
        $normalize = static function (mixed $value) use (&$normalize): mixed {
            if ($value instanceof \stdClass) {
                $value = get_object_vars($value);
            }

            return \is_array($value) ? array_map($normalize, $value) : $value;
        };

        /** @var array<string, mixed> */
        return $normalize($arguments);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function run(ToolInterface $tool, array $arguments, ToolContext $context): ToolOutcome
    {
        try {
            $license = $this->licenseGate->status();

            if (!$license->active) {
                throw new ToolException(ErrorCode::LicenseInactive, 'The MCP license for this installation is not active.', $license->message ?? 'Ask the site administrator to renew the license.', ['state' => $license->state]);
            }

            return new ToolOutcome($tool->execute(self::normalize($arguments), $context), false);
        } catch (ToolException $e) {
            return new ToolOutcome($e->toArray(), true);
        } catch (\Throwable $e) {
            $this->logger?->error(
                'MCP tool "{tool}" failed: {message}',
                [
                    'tool' => $tool->getName(),
                    'message' => $e->getMessage(),
                    'exception' => $e,
                ],
            );

            return new ToolOutcome(
                (new ToolException(ErrorCode::InternalError, 'The tool failed unexpectedly. Details were written to the server log.'))->toArray(),
                true,
            );
        }
    }
}
