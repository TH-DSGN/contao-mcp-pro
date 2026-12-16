<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Template;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class TemplateGetTool implements ToolInterface
{
    private const MAX_SIZE = 524288;

    public function __construct(private readonly TemplateRepository $repository)
    {
    }

    public function getName(): string
    {
        return 'template_get';
    }

    public function getDescription(): string
    {
        return 'Returns the source of a template, by identifier (the one Contao uses; a custom template wins over the one of a bundle) or by path from template_list, with its inheritance chain. To customize a Twig template, write a file with the same path below templates/ that starts with {% extends "@Contao/<identifier>.html.twig" %} and overrides only the needed blocks (template_write).';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'identifier' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Template identifier, e.g. "content_element/text" or "ce_text".'],
                'theme' => ['type' => 'string', 'description' => 'With identifier: the variant of this theme folder (slug).'],
                'path' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Path from template_list, e.g. "templates/content_element/text.html.twig" or a template of a bundle.'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Read template', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->repository->denyUnlessAnyAccess();

        if (isset($arguments['path']) && '' !== (string) $arguments['path']) {
            $template = $this->repository->findByPath(ltrim(str_replace('\\', '/', (string) $arguments['path']), '/'));
        } elseif (isset($arguments['identifier']) && '' !== (string) $arguments['identifier']) {
            $template = $this->repository->findByIdentifier((string) $arguments['identifier'], isset($arguments['theme']) ? (string) $arguments['theme'] : null);
        } else {
            throw new ToolException(ErrorCode::ValidationFailed, 'Pass "identifier" or "path".', 'Call template_list to find templates.');
        }

        if (null === $template || !$this->repository->canAccess($template['path'], 'read')) {
            throw new ToolException(ErrorCode::NotFound, 'The template does not exist or is not visible to you.', 'Call template_list (source "all") to find templates.');
        }

        $absolute = $this->repository->absolute($template['path']);

        if ((int) @filesize($absolute) > self::MAX_SIZE) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The template is too large to return (max. 512 KB).');
        }

        return [
            'identifier' => $template['identifier'],
            'path' => $template['path'],
            'name' => $template['name'],
            'type' => TemplateRepository::isTwig($template['path']) ? 'twig' : 'html5',
            'custom' => $template['custom'],
            'theme' => $template['theme'],
            'content' => (string) file_get_contents($absolute),
            'chain' => array_map(static fn (array $entry): array => ['path' => $entry['path'], 'name' => $entry['name'], 'custom' => $entry['custom'], 'theme' => $entry['theme']], $template['chain']),
            '_untrusted_fields' => ['content'],
        ];
    }
}
