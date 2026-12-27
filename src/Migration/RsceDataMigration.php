<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Migration;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Contao\System;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use ThDsgn\ContaoMcpBundle\Tool\Rsce\RsceConfig;
use ThDsgn\ContaoMcpBundle\Tool\Rsce\RsceDataNormalizer;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;

/**
 * Earlier versions stored RSCE fields with several values (files, pages, options
 * …) as JSON arrays. RSCE expects serialized strings; its back end form fails
 * to load such an element.
 */
final class RsceDataMigration extends AbstractMigration
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly Extensions $extensions,
        private readonly RsceConfig $config,
        private readonly RsceDataNormalizer $normalizer,
    ) {
    }

    public function shouldRun(): bool
    {
        return [] !== $this->repaired();
    }

    public function run(): MigrationResult
    {
        $rows = $this->repaired();

        foreach ($rows as $id => $data) {
            $this->connection->update('tl_content', ['rsce_data' => $data], ['id' => $id]);
        }

        return $this->createResult(true, \sprintf('Repaired the data of %d RockSolid custom elements.', \count($rows)));
    }

    /**
     * @return array<int, string> element ID => repaired rsce_data
     */
    private function repaired(): array
    {
        if (!$this->extensions->has(RsceConfig::BUNDLE)) {
            return [];
        }

        try {
            // Only data with a list of plain values or an object inside can be affected
            $rows = $this->connection->fetchAllAssociative("SELECT id, type, rsce_data FROM tl_content WHERE type LIKE 'rsce\\_%' AND (rsce_data LIKE '%:[%' OR rsce_data LIKE '%:{%')");
        } catch (InvalidFieldNameException|TableNotFoundException) {
            return [];
        }

        if ([] === $rows) {
            return [];
        }

        $this->framework->initialize();
        $this->framework->getAdapter(System::class)->loadLanguageFile('default');

        $fields = [];
        $repaired = [];

        foreach ($rows as $row) {
            $type = (string) $row['type'];
            $fields[$type] ??= $this->fields($type);
            $data = json_decode((string) $row['rsce_data'], true);

            if (!\is_array($data)) {
                continue;
            }

            $new = $this->normalizer->repair($fields[$type], $data);

            if ($new !== $data) {
                $repaired[(int) $row['id']] = json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            }
        }

        return $repaired;
    }

    /**
     * @return array<string, mixed>
     */
    private function fields(string $type): array
    {
        try {
            $fields = $this->config->config($type)['fields'] ?? [];
        } catch (\Throwable) {
            // A broken element configuration must not block the database update
            return [];
        }

        return \is_array($fields) ? $fields : [];
    }
}
