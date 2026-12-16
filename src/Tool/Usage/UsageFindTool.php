<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Usage;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\File\FileRepository;
use ThDsgn\ContaoMcpBundle\Tool\Template\TemplateRepository;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Usage\Usage;
use ThDsgn\ContaoMcpBundle\Usage\UsageFinder;
use ThDsgn\ContaoMcpBundle\Writer\FileWriter;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class UsageFindTool implements ToolInterface
{
    private const MAX_USAGES = 200;

    public function __construct(
        private readonly PermissionGuard $guard,
        private readonly UsageFinder $finder,
        private readonly RecordWriter $writer,
        private readonly FileWriter $fileWriter,
        private readonly FileRepository $files,
        private readonly Connection $connection,
        private readonly TemplateRepository $templates,
    ) {
    }

    public function getName(): string
    {
        return 'usage_find';
    }

    public function getDescription(): string
    {
        return 'Finds what still points to a record or file: reference fields (e.g. a module in a layout, a form in a content element, a page as redirect target), insert tags such as {{link::42}} or {{file::…}} in texts, file paths in texts, and paths in style sheets and templates. For records, subrecords and child records that would be deleted together are included. Use it before deleting, moving or renaming, and name the results to the user. Give either table and id, file, or template (an identifier: records with it as custom template and templates that extend or include it).';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'table' => ['type' => 'string', 'pattern' => '^tl_[a-z0-9_]+$', 'description' => 'Table of the record, e.g. "tl_page", "tl_module", "tl_form", "tl_layout".'],
                'id' => ['type' => 'integer', 'minimum' => 1],
                'file' => ['type' => 'string', 'maxLength' => 1024, 'description' => 'UUID or path of a file or folder (instead of table and id).'],
                'template' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Template identifier, e.g. "content_element/text/highlight" or "ce_text_custom" (instead of table and id).'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Find usages', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        if (isset($arguments['file'])) {
            $this->guard->denyUnlessModule('files');
            $row = $this->files->resolve((string) $arguments['file']);

            return $this->response(['file' => (string) $row['path']], $this->fileWriter->usages((string) $row['path']));
        }

        if (isset($arguments['template'])) {
            $this->templates->denyUnlessAnyAccess();
            $identifier = (string) $arguments['template'];

            return $this->response(['template' => $identifier], $this->finder->findTemplate($identifier));
        }

        $table = (string) ($arguments['table'] ?? '');
        $id = (int) ($arguments['id'] ?? 0);

        if ('' === $table || $id < 1) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Give either table and id, file, or template.');
        }

        try {
            $this->guard->loadDca($table);
        } catch (\Throwable) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Unknown table "%s".', $table));
        }

        if (!\is_array($GLOBALS['TL_DCA'][$table]['fields'] ?? null) || !\in_array(strtolower($table), array_map('strtolower', $this->connection->createSchemaManager()->listTableNames()), true)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Unknown table "%s".', $table));
        }

        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $this->connection->quoteIdentifier($table)), [$id]);

        if (false === $row || !$this->guard->canRead($table, $row)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Record %d of "%s" not found.', $id, $table));
        }

        $scope = $this->writer->deletionScope($table, $id);

        return $this->response(['table' => $table, 'id' => $id, 'included' => array_map('count', $scope)], $this->finder->findRecords($scope));
    }

    /**
     * @param array<string, mixed> $target
     * @param list<Usage>          $usages
     *
     * @return array<string, mixed>
     */
    private function response(array $target, array $usages): array
    {
        return [
            'target' => $target,
            'count' => \count($usages),
            'usages' => array_map(static fn (Usage $usage): array => $usage->toArray(), \array_slice($usages, 0, self::MAX_USAGES)),
            'truncated' => \count($usages) > self::MAX_USAGES,
            '_untrusted_fields' => ['usages'],
        ];
    }
}
