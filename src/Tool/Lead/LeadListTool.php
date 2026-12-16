<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Lead;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class LeadListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'lead_list';
    }

    public function getDescription(): string
    {
        return 'Lists stored form submissions (terminal42/contao-leads, tl_lead), newest first: form, date, language, member. Filter by form_id or by text in the values; read one submission with lead_get. Read only: submissions cannot be changed or deleted through MCP.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return LeadEntities::lead();
    }

    /**
     * Leads before 3.3 have no voter for tl_lead; like newer versions, a submission
     * is visible to users who may edit its form.
     */
    protected function isVisible(array $row): bool
    {
        return $this->services->guard->isGranted(ContaoCorePermissions::USER_CAN_EDIT_FORM, (int) $row['main_id']);
    }
}
