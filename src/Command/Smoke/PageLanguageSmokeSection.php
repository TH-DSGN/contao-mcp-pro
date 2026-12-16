<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\PageLanguage\LanguageLinks;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * ChangeLanguage: a German fallback root and an English root on their own test
 * domain; administrator and an editor of the English root only.
 */
final class PageLanguageSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
        private readonly Extensions $extensions,
    ) {
    }

    public function getName(): string
    {
        return 'language links';
    }

    public function run(SmokeRunner $runner): void
    {
        if (!$this->extensions->has(LanguageLinks::BUNDLE)) {
            $runner->assert('extension_not_available' === $this->error($runner->call('page_language_link_list', ['page_id' => 1])), 'page_language_link_list without ChangeLanguage returns extension_not_available');

            return;
        }

        $f = $this->fixtures;
        $dns = 'mcp-smoke-'.$f->suffix.'.invalid';

        try {
            $de = $f->page(0, 'root', 'Language DE', ['language' => 'de', 'fallback' => 1, 'dns' => $dns]);
            $en = $f->page(0, 'root', 'Language EN', ['language' => 'en', 'fallback' => 0, 'dns' => $dns, 'urlPrefix' => 'en']);
            $about = $f->page($de, 'regular', 'Ueber uns');
            $contact = $f->page($de, 'regular', 'Kontakt');
            $aboutEn = $f->page($en, 'regular', 'About us');
            $contactEn = $f->page($en, 'regular', 'Contact');

            $list = $runner->call('page_language_link_list', ['page_id' => $about]);
            $runner->assert(!$list->isError && ['en'] === ($list->data['missing_languages'] ?? null) && $de === ($list->data['fallback_root']['id'] ?? null), 'page_language_link_list shows the missing language');

            $dry = $runner->call('page_language_link_set', ['page_id' => $aboutEn, 'main_page_id' => $about, 'dry_run' => true]);
            $runner->assert(!$dry->isError && 0 === (int) $this->connection->fetchOne('SELECT languageMain FROM tl_page WHERE id = ?', [$aboutEn]), 'page_language_link_set dry run stores nothing');

            $set = $runner->call('page_language_link_set', ['page_id' => $aboutEn, 'main_page_id' => $about]);
            $runner->assert(!$set->isError && $about === (int) $this->connection->fetchOne('SELECT languageMain FROM tl_page WHERE id = ?', [$aboutEn]), 'page_language_link_set links the English page');

            $linked = $runner->call('page_language_link_list', ['page_id' => $aboutEn]);

            $runner->assert(!$linked->isError && [$about, $aboutEn] === array_column($linked->data['versions'] ?? [], 'id') && [] === ($linked->data['missing_languages'] ?? null), 'page_language_link_list lists both versions');

            $runner->assert('validation_failed' === $this->error($runner->call('page_language_link_set', ['page_id' => $contactEn, 'main_page_id' => $about, 'dry_run' => true])), 'page_language_link_set refuses a second link to the same page');
            $runner->assert('validation_failed' === $this->error($runner->call('page_language_link_set', ['page_id' => $contact, 'main_page_id' => $about, 'dry_run' => true])), 'page_language_link_set refuses pages of the fallback root');
            $runner->assert('validation_failed' === $this->error($runner->call('page_language_link_set', ['page_id' => $contactEn, 'main_page_id' => $aboutEn, 'dry_run' => true])), 'page_language_link_set refuses targets outside the fallback root');

            $editor = $f->editor('language', $en, ['page'], cud: ['tl_page::update']);
            $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));

            $this->securityContext->runAs(
                $editor,
                function () use ($runner, $editorRunner, $contactEn, $contact): void {
                    $runner->assert(!$editorRunner->call('page_language_link_list', ['page_id' => $contactEn])->isError, 'page_language_link_list works for an editor of the page');
                    $runner->assert('not_found' === $this->error($editorRunner->call('page_language_link_set', ['page_id' => $contactEn, 'main_page_id' => $contact, 'dry_run' => true])), 'page_language_link_set needs access to the fallback page');
                },
            );
        } finally {
            $f->cleanup();
        }
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
