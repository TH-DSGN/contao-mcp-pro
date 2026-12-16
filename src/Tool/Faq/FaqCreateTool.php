<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Faq;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class FaqCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'faq_create';
    }

    public function getDescription(): string
    {
        return 'Creates a question with answer in an FAQ category (tl_faq). Required: question and answer (HTML). New questions are unpublished unless "published" is true; "position" sets the place in the category.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FaqEntities::faq();
    }
}
