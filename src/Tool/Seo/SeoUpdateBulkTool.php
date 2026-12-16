<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Seo;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;
use ThDsgn\ContaoMcpBundle\Writer\WriteResult;

/**
 * Changes the meta data of many pages in one all-or-nothing step.
 */
final class SeoUpdateBulkTool implements ToolInterface
{
    public const MAX_PAGES = 100;

    private const FIELDS = ['pageTitle', 'description', 'robots', 'canonicalLink', 'canonicalKeepParams'];

    public function __construct(
        private readonly PermissionGuard $guard,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'seo_update_bulk';
    }

    public function getDescription(): string
    {
        return 'Changes the SEO meta data (page title, description, robots, canonical link) of up to '.self::MAX_PAGES.' pages at once, e.g. to fix the findings of seo_audit. Each page is saved like in the back end (validation, permissions, versions). All-or-nothing: if one page fails, nothing is saved. Run with dry_run first to review the changes.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'pages' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => self::MAX_PAGES,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page ID.'],
                            'pageTitle' => ['type' => 'string', 'description' => 'Title for search engines; empty uses the page name.'],
                            'description' => ['type' => 'string', 'description' => 'Meta description, ideally '.SeoAuditTool::DESCRIPTION_MIN.'–'.SeoAuditTool::DESCRIPTION_MAX.' characters.'],
                            'robots' => ['type' => 'string', 'enum' => ['', 'index,follow', 'index,nofollow', 'noindex,follow', 'noindex,nofollow']],
                            'canonicalLink' => ['type' => 'string', 'description' => 'Custom canonical URL; empty uses the page URL.'],
                            'canonicalKeepParams' => ['type' => 'string', 'description' => 'Query parameters kept in the canonical URL, comma separated.'],
                        ],
                        'required' => ['id'],
                        'additionalProperties' => false,
                    ],
                ],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['pages'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Update SEO data of pages', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->loadDca('tl_page');
        $this->guard->denyUnlessModule('page');

        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        $updates = [];

        foreach (\is_array($arguments['pages'] ?? null) ? $arguments['pages'] : [] as $page) {
            $id = \is_array($page) ? (int) ($page['id'] ?? 0) : 0;
            $values = \is_array($page) ? array_intersect_key($page, array_flip(self::FIELDS)) : [];

            if ($id < 1 || [] === $values) {
                throw new ToolException(ErrorCode::ValidationFailed, 'Every entry needs an "id" and at least one of '.implode(', ', self::FIELDS).'.');
            }

            if (isset($updates[$id])) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Page %d is listed twice.', $id));
            }

            $updates[$id] = $values;
        }

        if ([] === $updates || \count($updates) > self::MAX_PAGES) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Pass 1 to %d pages.', self::MAX_PAGES));
        }

        $writer = $this->writer;

        /** @var list<WriteResult> $results */
        $results = $writer->batch(
            $dryRun,
            static function () use ($writer, $updates, $context, $dryRun): array {
                $results = [];

                foreach ($updates as $id => $values) {
                    try {
                        $results[] = $writer->update('tl_page', $id, $values, $context, $dryRun);
                    } catch (ToolException $e) {
                        throw new ToolException($e->errorCode, \sprintf('Page %d: %s Nothing was saved.', $id, $e->getMessage()), $e->hint, $e->details, $e);
                    }
                }

                return $results;
            },
        );

        $pages = array_map(static fn (WriteResult $r): array => ['id' => $r->id, 'changes' => $r->changes], $results);

        return [
            'dry_run' => $dryRun,
            'updated_count' => \count(array_filter($pages, static fn (array $p): bool => [] !== $p['changes'])),
            'pages' => $pages,
            '_untrusted_fields' => ['pages'],
        ];
    }
}
