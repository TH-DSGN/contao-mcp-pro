<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\NewsCategory;

use Doctrine\DBAL\ArrayParameterType;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

final class NewsCategoryDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'news_category_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a news category with all its subcategories into the back end undo list. Refused with blocked_by_usage while news items, archives or modules use it. Try dry_run first.';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $row = $this->fetchReadable((int) ($arguments['id'] ?? 0));

        if (\array_key_exists('lid', $row)) {
            $ids = $this->services->writer->deletionScope(NewsCategoryEntities::TABLE, (int) $row['id'])[NewsCategoryEntities::TABLE] ?? [];

            // The multilingual driver of the back end deletes translations along with the
            // category, the writer would leave them behind
            if ((int) $this->services->connection->fetchOne('SELECT COUNT(*) FROM tl_news_category WHERE lid IN (?)', [$ids], [ArrayParameterType::INTEGER]) > 0) {
                throw new ToolException(ErrorCode::ValidationFailed, 'This category or one of its subcategories has translations and cannot be deleted through MCP.', 'Delete it in the back end: News > Categories.');
            }
        }

        return parent::execute($arguments, $context);
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsCategoryEntities::category();
    }

    protected function isVisible(array $row): bool
    {
        return !NewsCategoryEntities::isTranslation($row);
    }
}
