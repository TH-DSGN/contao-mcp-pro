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
 * ChangeLanguage links of news items, events and FAQs: a German main archive and
 * an English one; administrator and an editor without the field permission.
 */
final class EntryLanguageSmokeSection implements SmokeSectionInterface
{
    private const TYPES = [
        'news' => ['ContaoNewsBundle', 'tl_news_archive', 'tl_news', 'headline'],
        'event' => ['ContaoCalendarBundle', 'tl_calendar', 'tl_calendar_events', 'title'],
        'faq' => ['ContaoFaqBundle', 'tl_faq_category', 'tl_faq', 'question'],
    ];

    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
        private readonly Extensions $extensions,
    ) {
    }

    public function getName(): string
    {
        return 'language links of entries';
    }

    public function run(SmokeRunner $runner): void
    {
        if (!$this->extensions->has(LanguageLinks::BUNDLE)) {
            $runner->assert('extension_not_available' === $this->error($runner->call('entry_language_link_list', ['type' => 'news', 'id' => 1])), 'entry_language_link_list without ChangeLanguage returns extension_not_available');

            return;
        }

        $f = $this->fixtures;
        $dns = 'mcp-entries-'.$f->suffix.'.invalid';

        try {
            $de = $f->page(0, 'root', 'Entries DE', ['language' => 'de', 'fallback' => 1, 'dns' => $dns]);
            $en = $f->page(0, 'root', 'Entries EN', ['language' => 'en', 'fallback' => 0, 'dns' => $dns, 'urlPrefix' => 'en']);
            $readerDe = $f->page($de, 'regular', 'Leser');
            $readerEn = $f->page($en, 'regular', 'Reader', ['languageMain' => $readerDe]);

            foreach (self::TYPES as $type => [$bundle, $parentTable, $table, $titleField]) {
                if ($this->extensions->has($bundle)) {
                    $this->type($runner, $type, $parentTable, $table, $titleField, $readerDe, $readerEn);
                }
            }
        } finally {
            $f->cleanup();
        }
    }

    private function type(SmokeRunner $runner, string $type, string $parentTable, string $table, string $titleField, int $readerDe, int $readerEn): void
    {
        $f = $this->fixtures;
        $title = 'MCP smoke '.$f->suffix;

        $main = $f->insert($parentTable, ['tstamp' => time(), 'title' => $title.' DE', 'jumpTo' => $readerDe]);
        $english = $f->insert($parentTable, ['tstamp' => time(), 'title' => $title.' EN', 'jumpTo' => $readerEn, 'master' => $main]);

        $dates = match ($type) {
            'news' => ['date' => time(), 'time' => time()],
            'event' => ['startDate' => time(), 'startTime' => time(), 'endTime' => time()],
            default => [],
        };

        $entry = static fn (int $pid, string $name): int => $f->insert($table, ['pid' => $pid, 'tstamp' => time(), $titleField => $name, 'alias' => strtolower($name).'-'.$f->suffix, ...$dates]);

        $first = $entry($main, 'Eins');
        $second = $entry($main, 'Zwei');
        $one = $entry($english, 'One');
        $two = $entry($english, 'Two');
        $link = fn (int $id): int => (int) $this->connection->fetchOne("SELECT languageMain FROM $table WHERE id = ?", [$id]);

        $list = $runner->call('entry_language_link_list', ['type' => $type, 'id' => $first]);
        $runner->assert(!$list->isError && false === ($list->data['linked'] ?? null) && [$english] === array_column($list->data['missing'] ?? [], 'archive_id') && 'en' === ($list->data['missing'][0]['language'] ?? null), "entry_language_link_list ($type) shows the missing language");

        $dry = $runner->call('entry_language_link_set', ['type' => $type, 'id' => $one, 'main_id' => $first, 'dry_run' => true]);
        $runner->assert(!$dry->isError && 0 === $link($one), "entry_language_link_set ($type) dry run stores nothing");

        $set = $runner->call('entry_language_link_set', ['type' => $type, 'id' => $one, 'main_id' => $first]);
        $runner->assert(!$set->isError && $first === $link($one), "entry_language_link_set ($type) links the entry");

        $list = $runner->call('entry_language_link_list', ['type' => $type, 'id' => $one]);

        $runner->assert(!$list->isError && [$first, $one] === array_column($list->data['versions'] ?? [], 'id') && ['de', 'en'] === array_column($list->data['versions'] ?? [], 'language') && [] === ($list->data['missing'] ?? null), "entry_language_link_list ($type) lists both versions");

        $runner->assert('validation_failed' === $this->error($runner->call('entry_language_link_set', ['type' => $type, 'id' => $two, 'main_id' => $first])), "entry_language_link_set ($type) refuses a second link to the same entry");
        $runner->assert('validation_failed' === $this->error($runner->call('entry_language_link_set', ['type' => $type, 'id' => $second, 'main_id' => $first])), "entry_language_link_set ($type) refuses entries of the main archive");
        $runner->assert('validation_failed' === $this->error($runner->call('entry_language_link_set', ['type' => $type, 'id' => $two, 'main_id' => $one])), "entry_language_link_set ($type) refuses targets outside the main archive");

        $remove = $runner->call('entry_language_link_set', ['type' => $type, 'id' => $one, 'main_id' => 0]);
        $runner->assert(!$remove->isError && 0 === $link($one), "entry_language_link_set ($type) removes the link");

        if ('news' !== $type) {
            return;
        }

        $root = (int) $this->connection->fetchOne('SELECT pid FROM tl_page WHERE id = ?', [$readerEn]);

        $editor = $f->editor('entrylanguage', $root, ['news'], allowedFields: ['tl_news::headline'], cud: ['tl_news::update'], groupFields: ['news' => serialize([$main, $english])]);
        $foreign = $f->editor('entryforeign', $root, ['news'], allowedFields: ['tl_news::languageMain'], cud: ['tl_news::update'], groupFields: ['news' => serialize([$english])]);
        $without = $f->editor('entrynone', $root, ['page']);

        $arguments = ['type' => 'news', 'id' => $one, 'main_id' => $first];

        foreach ([['field_not_allowed', $editor, 'without the field permission'], ['not_found', $foreign, 'without access to the main archive'], ['permission_denied', $without, 'without the news module']] as [$code, $user, $label]) {
            $this->securityContext->runAs(
                $user,
                function () use ($runner, $user, $arguments, $code, $label): void {
                    $outcome = (new SmokeRunner($runner->registry, $runner->executor, new ToolContext($user, 'smoke_test')))->call('entry_language_link_set', $arguments);
                    $runner->assert($code === $this->error($outcome), "entry_language_link_set (editor) $label returns $code");
                },
            );
        }
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
