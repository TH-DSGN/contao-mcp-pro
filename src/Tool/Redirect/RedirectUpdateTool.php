<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Redirect;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\WriteResult;

final class RedirectUpdateTool implements ToolInterface
{
    public function __construct(private readonly RedirectStore $store)
    {
    }

    public function getName(): string
    {
        return 'redirect_update';
    }

    public function getDescription(): string
    {
        return 'Changes a redirect (see redirect_list for the ID, e.g. "url_rewrite:5" or "page:12"): source path, target, status code, active state or name. Only the passed values change; each save creates a version.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'string', 'description' => 'Redirect ID from redirect_list.'],
                ...[
                    'source' => ['type' => 'string', 'description' => 'Old path, e.g. "/alte-seite.html" (a full URL is reduced to its path).'],
                    'target' => ['type' => 'string', 'description' => 'New URL or path; insert tags like {{link_url::12}} work.'],
                    'target_page_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Target page ID instead of "target" (stays valid when the page alias changes).'],
                    'status_code' => ['type' => 'integer', 'enum' => RedirectStore::REWRITE_CODES, 'description' => 'URL rewrites: 301, 302, 303, 307 or 410 (gone). Redirect pages: 301 (permanent) or 303 (temporary). Default 301.'],
                    'active' => ['type' => 'boolean'],
                    'name' => ['type' => 'string', 'description' => 'Label in the back end (default: the source path).'],
                    'hosts' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'URL rewrites only: limit to these domains (default: all).'],
                ],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Update redirect', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $result = $this->store->update((string) ($arguments['id'] ?? ''), $arguments, $context, (bool) ($arguments['dry_run'] ?? false));

        return $this->response($result);
    }

    /**
     * @return array<string, mixed>
     */
    private function response(WriteResult $result): array
    {
        $kind = 'tl_url_rewrite' === $result->table ? RedirectStore::REWRITE : RedirectStore::PAGE;

        $response = WriteSchema::response($result);
        $response['id'] = RedirectStore::id($kind, $result->id);

        if (null !== $result->record && !$result->dryRun) {
            $response['redirect'] = $this->store->present($kind, $this->store->find($response['id'])[1]);
            $response['_untrusted_fields'][] = 'redirect';
        }

        return $response;
    }
}
