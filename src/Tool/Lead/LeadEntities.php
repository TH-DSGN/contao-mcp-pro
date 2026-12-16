<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Lead;

use Doctrine\DBAL\Query\QueryBuilder;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * Form submissions stored by terminal42/contao-leads. Read only: the briefing
 * allows no changes to submissions through MCP.
 */
final class LeadEntities
{
    public const BUNDLE = 'Terminal42LeadsBundle';

    public const PACKAGE = 'terminal42/contao-leads';

    public static function lead(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_lead',
            label: 'form submission',
            module: 'lead',
            listTool: 'lead_list',
            getTool: 'lead_get',
            listColumns: ['form_id' => 'main_id', 'created' => 'created', 'language' => 'language', 'member_id' => 'member_id'],
            searchColumns: [],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            filters: [
                'form_id' => EntityFilter::equals('main_id', ['type' => 'integer', 'minimum' => 1, 'description' => 'Only submissions of this form (form_list). Forms that store into another form\'s leads count as that form.']),
                'contains' => new EntityFilter(
                    ['type' => 'string', 'minLength' => 2, 'description' => 'Only submissions with a field value containing this text.'],
                    static function (QueryBuilder $qb, mixed $value, string $param): void {
                        $qb
                            ->andWhere(\sprintf('EXISTS (SELECT 1 FROM tl_lead_data d WHERE d.pid = tl_lead.id AND d.value LIKE :%s)', $param))
                            ->setParameter($param, '%'.addcslashes((string) $value, '%_\\').'%')
                        ;
                    },
                ),
            ],
            orderBy: [['created', 'DESC'], ['id', 'DESC']],
            plural: 'form submissions',
        );
    }
}
