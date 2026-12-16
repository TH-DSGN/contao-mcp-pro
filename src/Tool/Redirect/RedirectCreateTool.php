<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Redirect;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\WriteResult;

final class RedirectCreateTool implements ToolInterface
{
    public function __construct(private readonly RedirectStore $store)
    {
    }

    public function getName(): string
    {
        return 'redirect_create';
    }

    public function getDescription(): string
    {
        return 'Creates a redirect from an old path to a new target. With terminal42/contao-url-rewrite installed it becomes a URL rewrite; otherwise a hidden redirect page in the site structure, which needs "parent_id" (the URL prefix and suffix of that website apply). Check the result with redirect_check to avoid chains.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                ...[
                    'source' => ['type' => 'string', 'description' => 'Old path, e.g. "/alte-seite.html" (a full URL is reduced to its path).'],
                    'target' => ['type' => 'string', 'description' => 'New URL or path; insert tags like {{link_url::12}} work.'],
                    'target_page_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Target page ID instead of "target" (stays valid when the page alias changes).'],
                    'status_code' => ['type' => 'integer', 'enum' => RedirectStore::REWRITE_CODES, 'description' => 'URL rewrites: 301, 302, 303, 307 or 410 (gone). Redirect pages: 301 (permanent) or 303 (temporary). Default 301.'],
                    'active' => ['type' => 'boolean'],
                    'name' => ['type' => 'string', 'description' => 'Label in the back end (default: the source path).'],
                    'hosts' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'URL rewrites only: limit to these domains (default: all).'],
                ],
                'parent_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Redirect pages only: page below which the redirect page is created.'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['source'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Create redirect', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        if (!isset($arguments['target']) && !isset($arguments['target_page_id']) && 410 !== (int) ($arguments['status_code'] ?? 301)) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Pass "target" or "target_page_id" (only status 410 needs no target).');
        }

        $result = $this->store->create($arguments, $context, (bool) ($arguments['dry_run'] ?? false));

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
