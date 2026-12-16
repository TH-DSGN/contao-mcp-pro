<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\System;

use Contao\CoreBundle\InsertTag\InsertTagParser;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

/**
 * The insert tags registered in this installation (core, bundles and the
 * application). Tags of legacy replaceInsertTags hooks cannot be listed.
 */
final class InsertTagsListTool implements ToolInterface
{
    /**
     * Usage notes for the common core tags.
     */
    public const KNOWN = [
        'link' => '{{link::<page id or alias>}}: link to a page with its title; link_url, link_title, link_name, link_open/link_close for the parts.',
        'link_url' => '{{link_url::<page id or alias>}}: URL of a page; {{link_url::<id>|absolute}} for an absolute URL.',
        'article' => '{{article::<id or alias>}}: link to an article; article_url, article_title, article_teaser, article_open.',
        'insert_article' => '{{insert_article::<id or alias>}}: renders an article.',
        'insert_content' => '{{insert_content::<id>}}: renders a content element.',
        'insert_module' => '{{insert_module::<id>}}: renders a front end module.',
        'insert_form' => '{{insert_form::<id>}}: renders a form.',
        'news' => '{{news::<id or alias>}}: link to a news item; news_url, news_title, news_teaser, news_open.',
        'event' => '{{event::<id or alias>}}: link to an event; event_url, event_title, event_teaser, event_open.',
        'faq' => '{{faq::<id or alias>}}: link to a FAQ; faq_url, faq_title, faq_open.',
        'file' => '{{file::<uuid or path>}}: URL of a file.',
        'image' => '{{image::<uuid or path>?width=200&height=100&mode=crop}}: renders an image (legacy).',
        'picture' => '{{picture::<uuid or path>?size=<image size id>}}: renders a responsive picture.',
        'figure' => '{{figure::<uuid or path>?size=<image size id>}}: renders a figure with caption.',
        'email' => '{{email::<address>}}: obfuscated e-mail link; email_open, email_url.',
        'date' => '{{date}} or {{date::<format>}}: current date.',
        'format_date' => '{{format_date::<timestamp>::<format>}}: formats a timestamp.',
        'convert_date' => '{{convert_date::<date>::<from format>::<to format>}}: converts a date.',
        'last_update' => '{{last_update}} or {{last_update::<format>}}: date of the last change of the page.',
        'page' => '{{page::<field>}}: field of the current page, e.g. {{page::pageTitle}}.',
        'env' => '{{env::<key>}}: request data, e.g. {{env::host}}, {{env::path}}, {{env::request}}.',
        'user' => '{{user::<field>}}: field of the logged in member (page caching!).',
        'lang' => '{{lang::<language>}}text{{lang}}: marks text in another language.',
        'iflng' => '{{iflng::<language>}}text{{iflng}}: text only in this language.',
        'ifnlng' => '{{ifnlng::<language>}}text{{ifnlng}}: text in all languages except this one.',
        'abbr' => '{{abbr::<title>}}text{{abbr}}: abbreviation (deprecated).',
        'br' => '{{br}}: line break.',
        'label' => '{{label::<file>::<key>}}: translation from a language file.',
        'trans' => '{{trans::<key>::<domain>}}: Symfony translation.',
        'empty' => '{{empty}}: outputs nothing.',
        'fragment' => '{{fragment::<insert tag>}}: renders the tag as an uncached ESI fragment.',
        'asset' => '{{asset::<path>::<package>}}: URL of an asset.',
        'form_session_data' => '{{form_session_data::<field>}}: submitted value of a form field.',
        'form_confirmation' => '{{form_confirmation}}: confirmation message of a form.',
        'version' => '{{version}}: Contao version.',
    ];

    public function __construct(
        #[Autowire(service: 'contao.insert_tag.parser')]
        private readonly InsertTagParser $parser,
    ) {
    }

    public function getName(): string
    {
        return 'insert_tags_list';
    }

    public function getDescription(): string
    {
        return 'Lists the insert tags available in this installation ({{name::…}}), with usage notes for the common ones, and the flags ({{tag|flag}}). Use it before writing insert tags into content. usage_find shows where a record is referenced by insert tags.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'q' => ['type' => 'string', 'description' => 'Only tags whose name contains this text.'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List insert tags', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $q = strtolower(trim((string) ($arguments['q'] ?? '')));
        $tags = [];

        foreach (['inline' => 'subscriptions', 'block' => 'blockSubscriptions'] as $kind => $property) {
            foreach (array_keys($this->property($property)) as $name) {
                $name = (string) $name;

                if ('' !== $q && !str_contains($name, $q)) {
                    continue;
                }

                $tags[$name] = ['name' => $name, 'kind' => $kind, 'usage' => self::KNOWN[$name] ?? null];
            }
        }

        ksort($tags);

        $flags = array_map('strval', array_keys($this->property('flagCallbacks')));
        sort($flags);

        return [
            'total' => \count($tags),
            'items' => array_values($tags),
            'flags' => $flags,
            'documentation' => 'https://docs.contao.org/manual/en/article-management/insert-tags/',
        ];
    }

    /**
     * @return array<mixed>
     */
    private function property(string $name): array
    {
        try {
            $value = (new \ReflectionProperty(InsertTagParser::class, $name))->getValue($this->parser);
        } catch (\ReflectionException) {
            return [];
        }

        return \is_array($value) ? $value : [];
    }
}
