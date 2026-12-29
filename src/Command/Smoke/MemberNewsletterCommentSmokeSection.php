<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\Comment\CommentEntities;
use ThDsgn\ContaoMcpBundle\Tool\News\NewsEntities;
use ThDsgn\ContaoMcpBundle\Tool\Newsletter\NewsletterEntities;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * Members, newsletters and comments: administrator, editor with one channel and
 * one news archive, user without the modules. Nothing is sent.
 */
final class MemberNewsletterCommentSmokeSection implements SmokeSectionInterface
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
        return 'members, newsletter and comments';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;
        $title = 'MCP smoke %s '.$f->suffix;

        $hasNewsletter = $this->extensions->has(NewsletterEntities::BUNDLE);
        $hasComments = $this->extensions->has(CommentEntities::BUNDLE) && $this->extensions->has(NewsEntities::BUNDLE);

        if (!$hasNewsletter) {
            $runner->assert('extension_not_available' === $this->error($runner->call('newsletter_channel_list')), 'newsletter_channel_list without the newsletter bundle returns extension_not_available');
        }

        if (!$this->extensions->has(CommentEntities::BUNDLE)) {
            $runner->assert('extension_not_available' === $this->error($runner->call('comment_list')), 'comment_list without the comments bundle returns extension_not_available');
        }

        try {
            $channels = [0, 0];
            $comments = [0, 0];

            if ($hasNewsletter) {
                $channels = [
                    $f->insert('tl_newsletter_channel', ['tstamp' => time(), 'title' => \sprintf($title, 'own')]),
                    $f->insert('tl_newsletter_channel', ['tstamp' => time(), 'title' => \sprintf($title, 'foreign')]),
                ];
            }

            if ($hasComments) {
                $archives = [
                    $f->insert('tl_news_archive', ['tstamp' => time(), 'title' => \sprintf($title, 'own')]),
                    $f->insert('tl_news_archive', ['tstamp' => time(), 'title' => \sprintf($title, 'foreign')]),
                ];

                foreach ($archives as $i => $archive) {
                    $news = $f->insert('tl_news', ['pid' => $archive, 'tstamp' => time(), 'headline' => 'Commented', 'alias' => 'mcp-smoke-comment-'.$i.'-'.$f->suffix, 'date' => time(), 'time' => time()]);
                    $comments[$i] = $f->insert('tl_comments', ['tstamp' => time(), 'source' => 'tl_news', 'parent' => $news, 'date' => time(), 'name' => 'Visitor', 'email' => 'visitor@example.invalid', 'comment' => '<p>Hello</p>', 'published' => 0]);
                }
            }

            $this->members($runner, $title);

            if ($hasNewsletter) {
                $this->newsletters($runner, $channels[0], $title);
            }

            if ($hasComments) {
                $this->comments($runner, $comments[0]);
            }

            $this->editor($runner, $channels, $comments, $archives ?? [0, 0]);
        } finally {
            $like = \sprintf($title, '%').'%';

            $this->purge('tl_member', $this->connection->fetchFirstColumn('SELECT id FROM tl_member WHERE email LIKE ?', ['mcp-smoke-%-'.$f->suffix.'@example.invalid']));
            $this->purge('tl_member_group', $this->connection->fetchFirstColumn('SELECT id FROM tl_member_group WHERE name LIKE ?', [$like]));

            if ($hasNewsletter) {
                foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_newsletter_channel WHERE title LIKE ?', [$like]) as $channel) {
                    $this->purge('tl_newsletter', $this->connection->fetchFirstColumn('SELECT id FROM tl_newsletter WHERE pid = ?', [(int) $channel]));
                    $this->purge('tl_newsletter_recipients', $this->connection->fetchFirstColumn('SELECT id FROM tl_newsletter_recipients WHERE pid = ?', [(int) $channel]));
                }
            }

            $this->purge('tl_comments', array_filter($comments));

            $f->cleanup();
        }
    }

    /**
     * Deletes records created during the test together with their versions.
     *
     * @param array<mixed> $ids
     */
    private function purge(string $table, array $ids): void
    {
        foreach ($ids as $id) {
            $this->connection->delete('tl_version', ['fromTable' => $table, 'pid' => (int) $id]);
            $this->connection->delete($table, ['id' => (int) $id]);
        }
    }

    private function members(SmokeRunner $runner, string $title): void
    {
        $f = $this->fixtures;

        $group = $runner->call('member_group_create', ['fields' => ['name' => \sprintf($title, 'group')]]);
        $groupId = (int) ($group->data['id'] ?? 0);
        $member = $runner->call('member_create', ['fields' => ['firstname' => 'Erika', 'lastname' => 'Smoke', 'country' => 'DE', 'email' => 'mcp-smoke-erika-'.$f->suffix.'@example.invalid', 'groups' => [$groupId]]]);
        $memberId = (int) ($member->data['id'] ?? 0);
        $runner->assert(!$group->isError && !$member->isError && $memberId > 0, 'member_create creates a member in a group');

        $list = $runner->call('member_list', ['filters' => ['group_id' => $groupId]]);
        $runner->assert(!$list->isError && [$memberId] === $runner->idsOf($list->data), 'member_list filters by member group');

        $get = $runner->call('member_get', ['id' => $memberId]);

        $runner->assert(!$get->isError && !\array_key_exists('password', $get->data) && !\array_key_exists('secret', $get->data) && [$groupId] === array_map('intval', (array) ($get->data['groups'] ?? [])), 'member_get returns groups but no password or 2FA data');
        $runner->assert('field_not_allowed' === $this->error($runner->call('member_update', ['id' => $memberId, 'fields' => ['password' => 'secret123']])), 'member_update refuses to set a password');
        $runner->assert('validation_failed' === $this->error($runner->call('member_create', ['fields' => ['firstname' => 'x', 'email' => 'no-address']])), 'member_create validates the e-mail address');

        $dry = $runner->call('member_delete', ['id' => $memberId, 'dry_run' => true]);
        $runner->assert(!$dry->isError && 1 === ($dry->data['deleted_count'] ?? null) && 1 === (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_member WHERE id = ?', [$memberId]), 'member_delete dry run keeps the member');
    }

    private function newsletters(SmokeRunner $runner, int $channel, string $title): void
    {
        $newsletter = $runner->call('newsletter_create', ['channel_id' => $channel, 'fields' => ['subject' => 'Smoke newsletter', 'content' => '<p>Hi</p>']]);

        $runner->assert(!$newsletter->isError, 'newsletter_create creates a draft');
        $runner->assert('field_not_allowed' === $this->error($runner->call('newsletter_update', ['id' => (int) ($newsletter->data['id'] ?? 0), 'fields' => ['sent' => true]])), 'newsletter_update cannot mark a newsletter as sent');

        $recipient = $runner->call('newsletter_recipient_create', ['channel_id' => $channel, 'fields' => ['email' => 'reader@example.invalid', 'active' => true]]);

        $runner->assert(!$recipient->isError, 'newsletter_recipient_create adds a recipient');
        $runner->assert('validation_failed' === $this->error($runner->call('newsletter_recipient_create', ['channel_id' => $channel, 'fields' => ['email' => 'reader@example.invalid']])), 'newsletter_recipient_create rejects a duplicate address');

        $channels = $runner->call('newsletter_channel_list', ['q' => \sprintf($title, 'own')]);
        $runner->assert(1 === ($channels->data['items'][0]['newsletter_count'] ?? null) && 1 === ($channels->data['items'][0]['recipient_count'] ?? null), 'newsletter_channel_list counts newsletters and recipients');
    }

    private function comments(SmokeRunner $runner, int $comment): void
    {
        $pending = $runner->call('comment_list', ['filters' => ['published' => false], 'q' => 'Visitor']);
        $runner->assert(!$pending->isError && \in_array($comment, $runner->idsOf($pending->data), true), 'comment_list shows comments waiting for approval');

        $reply = $runner->call('comment_update', ['id' => $comment, 'fields' => ['published' => true, 'addReply' => true, 'reply' => '<p>Thanks!</p>']]);
        $row = $this->connection->fetchAssociative('SELECT published, addReply, notified, notifiedReply FROM tl_comments WHERE id = ?', [$comment]);

        $runner->assert(!$reply->isError && 1 === (int) ($row['published'] ?? 0) && 1 === (int) ($row['addReply'] ?? 0), 'comment_update approves and answers a comment');
        $runner->assert(0 === (int) ($row['notified'] ?? 1) && 0 === (int) ($row['notifiedReply'] ?? 1), 'comment_update sends no notification e-mails');
    }

    /**
     * @param array{0: int, 1: int} $channels
     * @param array{0: int, 1: int} $comments
     * @param array{0: int, 1: int} $archives
     */
    private function editor(SmokeRunner $runner, array $channels, array $comments, array $archives): void
    {
        $f = $this->fixtures;
        $page = $f->page(0, 'root', 'Member editor root', ['dns' => 'mcp-member-'.$f->suffix.'.invalid', 'published' => 0]);

        $editor = $f->editor(
            'community',
            $page,
            ['newsletter', 'comments', 'news'],
            allowedFields: ['tl_comments::published', 'tl_newsletter::subject', 'tl_newsletter_recipients::email'],
            cud: ['tl_comments::update', 'tl_comments::delete', 'tl_newsletter::create', 'tl_newsletter::update', 'tl_newsletter_recipients::create'],
            groupFields: ['newsletters' => serialize([$channels[0]]), 'news' => serialize([$archives[0]])],
        );

        $without = $f->editor('nocommunity', $page, ['page']);

        $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));
        $withoutRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($without, 'smoke_test'));
        $hasNewsletter = $channels[0] > 0;
        $hasComments = $comments[0] > 0;

        $this->securityContext->runAs(
            $editor,
            function () use ($runner, $editorRunner, $channels, $comments, $hasNewsletter, $hasComments): void {
                $runner->assert('permission_denied' === $this->error($editorRunner->call('member_list')), 'member_list (editor) without the member module is denied');

                if ($hasNewsletter) {
                    $list = $editorRunner->call('newsletter_channel_list', ['q' => 'MCP smoke']);

                    $runner->assert(!$list->isError && [$channels[0]] === $runner->idsOf($list->data), 'newsletter_channel_list (editor) shows only the allowed channels');
                    $runner->assert(!$editorRunner->call('newsletter_create', ['channel_id' => $channels[0], 'fields' => ['subject' => 'Editor draft']])->isError, 'newsletter_create (editor) works in an allowed channel');
                    $runner->assert('not_found' === $this->error($editorRunner->call('newsletter_recipient_list', ['channel_id' => $channels[1]])), 'newsletter_recipient_list (editor) of a foreign channel returns not_found');
                }

                if ($hasComments) {
                    $list = $editorRunner->call('comment_list', ['q' => 'Visitor']);
                    $ids = $runner->idsOf($list->data);

                    $runner->assert(!$list->isError && \in_array($comments[0], $ids, true) && !\in_array($comments[1], $ids, true), 'comment_list (editor) shows only comments on allowed news');
                    $runner->assert('not_found' === $this->error($editorRunner->call('comment_update', ['id' => $comments[1], 'fields' => ['published' => true]])), 'comment_update (editor) of a foreign comment returns not_found');
                    $runner->assert('not_found' === $this->error($editorRunner->call('comment_delete', ['id' => $comments[1], 'dry_run' => true])), 'comment_delete (editor) of a foreign comment returns not_found');
                    $runner->assert('field_not_allowed' === $this->error($editorRunner->call('comment_update', ['id' => $comments[0], 'fields' => ['comment' => 'x']])), 'comment_update (editor) of a field without permission returns field_not_allowed');
                }
            },
        );

        $this->securityContext->runAs(
            $without,
            function () use ($runner, $withoutRunner, $hasNewsletter, $hasComments): void {
                $runner->assert('permission_denied' === $this->error($withoutRunner->call('member_group_list')), 'member_group_list without the module is denied');

                if ($hasNewsletter) {
                    $runner->assert('permission_denied' === $this->error($withoutRunner->call('newsletter_channel_list')), 'newsletter_channel_list without the module is denied');
                }

                if ($hasComments) {
                    $runner->assert('permission_denied' === $this->error($withoutRunner->call('comment_list')), 'comment_list without the module is denied');
                }
            },
        );
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
