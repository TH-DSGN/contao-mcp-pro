<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use Isotope\CoreBundle\DataContainer\ProductData;

/**
 * The listeners of Isotope build the palette of a product from its product type
 * and require Isotope's own driver. Only loaded if Isotope is installed.
 */
final class IsotopeProductDataContainer extends ProductData implements WriterDataContainerInterface
{
    use McpDataContainerTrait;

    /**
     * Set by the constructor of the driver, which is skipped.
     *
     * @var string
     */
    protected $pidColumnName = 'pid';

    /**
     * @var string
     */
    protected $langColumnName = 'language';

    /**
     * MCP edits the record itself, never a translation. The driver would read the
     * language from the back end session.
     */
    public function getCurrentLanguage(): string
    {
        return '';
    }

    /**
     * @param array<string, mixed> $currentRecord
     *
     * @return array<string, mixed>
     */
    public function loadCurrentLanguageRecord(array $currentRecord): array
    {
        return $currentRecord;
    }
}
