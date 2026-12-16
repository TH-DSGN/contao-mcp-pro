<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use ThDsgn\ContaoMcpBundle\Config\McpConfig;
use ThDsgn\ContaoMcpBundle\Server\ServerFactory;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * The lazy mode: tools/list shows the base and meta tools, the others are reached
 * through tools_search, tool_describe and tool_call.
 */
final class LazyModeSmokeSection implements SmokeSectionInterface
{
    public function __construct(private readonly ServerFactory $serverFactory)
    {
    }

    public function getName(): string
    {
        return 'lazy mode';
    }

    public function run(SmokeRunner $runner): void
    {
        $config = new McpConfig(configured: true, lazyMode: true);
        $tools = $this->serverFactory->listedTools($config);

        $runner->assert(['ping', 'site_info', 'tool_call', 'tool_describe', 'tools_search'] === $this->sorted(array_keys($tools)), 'lazy mode lists only the base and meta tools');
        $runner->assert(\count($this->serverFactory->listedTools(new McpConfig(configured: true))) > 100, 'without lazy mode all tools are listed');

        $search = $this->call($runner, $tools, 'tools_search', ['q' => 'page create']);
        $runner->assert(!$search->isError && 'page_create' === ($search->data['items'][0]['name'] ?? null) && ($search->data['total'] ?? 0) > 1, 'tools_search finds page_create first for "page create"');

        $readOnly = $this->call($runner, $tools, 'tools_search', ['q' => 'page', 'read_only' => true, 'limit' => 50]);
        $runner->assert(!$readOnly->isError && [] === array_filter($readOnly->data['items'] ?? [], static fn (array $item): bool => true !== ($item['read_only'] ?? null)), 'tools_search filters read-only tools');

        $describe = $this->call($runner, $tools, 'tool_describe', ['names' => ['page_get']]);
        $runner->assert(!$describe->isError && 'object' === ($describe->data['items'][0]['input_schema']['type'] ?? null) && true === ($describe->data['items'][0]['read_only'] ?? null), 'tool_describe returns the schema and annotations');

        $call = $this->call($runner, $tools, 'tool_call', ['name' => 'page_list', 'arguments' => ['limit' => 1]]);
        $runner->assert(!$call->isError && \is_array($call->data['items'] ?? null), 'tool_call runs page_list');

        $invalid = $this->call($runner, $tools, 'tool_call', ['name' => 'page_list', 'arguments' => ['limit' => 'many']]);
        $runner->assert('validation_failed' === $this->error($invalid) && str_contains((string) ($invalid->data['message'] ?? ''), 'limit'), 'tool_call checks the arguments against the schema');

        $empty = $this->call($runner, $tools, 'tool_call', ['name' => 'page_list', 'arguments' => ['limit' => 1, 'filters' => []]]);
        $runner->assert(!$empty->isError, 'tool_call accepts an empty filters object');

        $missing = $this->call($runner, $tools, 'tool_call', ['name' => 'page_get', 'arguments' => ['id' => 999999999]]);

        $runner->assert('not_found' === $this->error($missing), 'tool_call passes on the error of the tool');

        $runner->assert('not_found' === $this->error($this->call($runner, $tools, 'tool_call', ['name' => 'tool_call', 'arguments' => []])), 'tool_call cannot call itself');

        $disabled = $this->serverFactory->listedTools(new McpConfig(configured: true, lazyMode: true, disabledTools: ['page_list']));

        $runner->assert('not_found' === $this->error($this->call($runner, $disabled, 'tool_call', ['name' => 'page_list'])), 'tool_call cannot run disabled tools');
        $runner->assert(!\in_array('page_list', array_column($this->call($runner, $disabled, 'tools_search', ['q' => 'page list'])->data['items'] ?? [], 'name'), true), 'tools_search does not find disabled tools');
    }

    /**
     * @param array<string, ToolInterface> $tools
     * @param array<string, mixed>         $arguments
     */
    private function call(SmokeRunner $runner, array $tools, string $name, array $arguments): ToolOutcome
    {
        return $runner->executor->execute($tools[$name], $arguments, $runner->context);
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function sorted(array $names): array
    {
        sort($names);

        return $names;
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
