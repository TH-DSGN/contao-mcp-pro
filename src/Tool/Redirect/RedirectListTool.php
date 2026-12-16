<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Redirect;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\ListArguments;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class RedirectListTool implements ToolInterface
{
    public function __construct(private readonly RedirectStore $store)
    {
    }

    public function getName(): string
    {
        return 'redirect_list';
    }

    public function getDescription(): string
    {
        return 'Lists redirects: URL rewrites of terminal42/contao-url-rewrite and redirect pages in the site structure, in one shape (id, kind, source path, hosts, target, status code, active). Search source, target and name with q. Check them for chains and loops with redirect_check.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'q' => ['type' => 'string', 'description' => 'Search in source, target and name.'],
                'kind' => ['type' => 'string', 'enum' => [RedirectStore::REWRITE, RedirectStore::PAGE]],
                'active' => ['type' => 'boolean'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => ListArguments::MAX_LIMIT],
                'offset' => ['type' => 'integer', 'minimum' => 0],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List redirects', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $q = mb_strtolower(trim((string) ($arguments['q'] ?? '')));

        $items = array_values(array_filter(
            $this->store->all(),
            static function (array $item) use ($arguments, $q): bool {
                if (isset($arguments['kind']) && $item['kind'] !== $arguments['kind']) {
                    return false;
                }

                if (isset($arguments['active']) && $item['active'] !== (bool) $arguments['active']) {
                    return false;
                }

                return '' === $q || str_contains(mb_strtolower($item['source'].' '.$item['target'].' '.$item['name']), $q);
            },
        ));

        return [
            'default_kind' => $this->store->defaultKind(),
            ...ListArguments::fromArguments(array_intersect_key($arguments, ['limit' => true, 'offset' => true]))->paginate($items),
            '_untrusted_fields' => ['items'],
        ];
    }
}
