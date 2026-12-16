<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Redirect;

use Contao\CoreBundle\InsertTag\InsertTagParser;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

/**
 * Finds redirect loops, chains, duplicate sources and redirects to themselves
 * among the active redirects the user can see.
 */
final class RedirectCheckTool implements ToolInterface
{
    private const MAX_HOPS = 10;

    public function __construct(
        private readonly RedirectStore $store,
        private readonly InsertTagParser $insertTagParser,
    ) {
    }

    public function getName(): string
    {
        return 'redirect_check';
    }

    public function getDescription(): string
    {
        return 'Checks all active redirects (URL rewrites and redirect pages) for loops, chains (A → B → C, better point A to C directly), redirects to themselves, duplicate source paths and empty targets. Redirects with patterns or conditions cannot be followed and are listed as skipped. Fix the findings with redirect_update or redirect_delete.';
    }

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Check redirects', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $siteHosts = $this->store->siteHosts();
        $redirects = [];
        $skipped = [];
        $issues = [];

        foreach ($this->store->all() as $item) {
            if (!$item['active']) {
                continue;
            }

            $source = $item['source'];

            if (!\is_string($source)) {
                $skipped[] = ['id' => $item['id'], 'reason' => 'The redirect page has no URL, e.g. because a parent page is missing an alias.'];
                continue;
            }

            if (str_contains($source, '{') || ($item['has_conditions'] ?? false)) {
                $skipped[] = ['id' => $item['id'], 'reason' => 'The source has placeholders or conditions.'];
                continue;
            }

            if (410 === $item['status_code']) {
                continue;
            }

            $target = $this->resolve((string) $item['target']);

            if (null === $target) {
                $issues[] = ['type' => 'empty_target', 'ids' => [$item['id']], 'message' => \sprintf('%s (%s) has no resolvable target, e.g. a deleted target page.', $item['id'], $source)];
                continue;
            }

            $redirects[$item['id']] = [...$item, 'source' => self::key($source), 'resolved' => $target];
        }

        $bySource = [];

        foreach ($redirects as $id => $redirect) {
            $bySource[$redirect['source']][] = $id;
        }

        foreach ($bySource as $path => $ids) {
            if (\count($ids) > 1 && $this->sharesHost($ids, $redirects)) {
                $issues[] = ['type' => 'duplicate_source', 'ids' => $ids, 'message' => \sprintf('%d redirects for the same path %s; only one of them takes effect.', \count($ids), $path)];
            }
        }

        foreach ($redirects as $id => $redirect) {
            $chain = [$id];
            $current = $redirect;
            $intoLoop = false;

            while (true) {
                $target = $current['resolved'];

                if (null !== $target['host'] && !$this->isInternal($target['host'], $current['hosts'], $siteHosts)) {
                    break; // external target
                }

                $next = $this->next($target, $redirects);

                if (null === $next) {
                    break;
                }

                if ($next === $id) {
                    $issues[] = 1 === \count($chain)
                        ? ['type' => 'self', 'ids' => [$id], 'message' => \sprintf('%s redirects %s to itself.', $id, $redirect['source'])]
                        : ['type' => 'loop', 'ids' => $chain, 'message' => 'Loop: '.$this->describe($chain, $redirects).' → back to '.$redirect['source'].'.'];

                    break;
                }

                if (\in_array($next, $chain, true) || \count($chain) >= self::MAX_HOPS) {
                    $intoLoop = true; // the loop itself is reported from its own start

                    break;
                }

                $chain[] = $next;
                $current = $redirects[$next];
            }

            if (\count($chain) > 1 && !\in_array($id, array_merge(...array_column(array_filter($issues, static fn (array $i): bool => 'loop' === $i['type']), 'ids')), true)) {
                $final = $redirects[$chain[\count($chain) - 1]];

                if ($intoLoop) {
                    $issues[] = ['type' => 'chain', 'ids' => $chain, 'message' => 'Chain that ends in a loop: '.$this->describe($chain, $redirects).' → …', 'suggestion' => 'Fix the loop first, then point '.$id.' to the final page.'];

                    continue;
                }

                $issues[] = [
                    'type' => 'chain',
                    'ids' => $chain,
                    'message' => 'Chain of '.\count($chain).' redirects: '.$this->describe($chain, $redirects).' → '.$final['target'].'.',
                    'suggestion' => \sprintf('Point %s directly to %s.', $id, $final['target']),
                ];
            }
        }

        $issues = $this->unique($issues);

        return [
            'redirects_checked' => \count($redirects),
            'ok' => [] === $issues,
            'issues' => $issues,
            'skipped' => $skipped,
            '_untrusted_fields' => ['issues', 'skipped'],
        ];
    }

    /**
     * @return array{host: string|null, path: string}|null
     */
    private function resolve(string $target): array|null
    {
        $url = trim($this->insertTagParser->replaceInline($target));

        if ('' === $url) {
            return null;
        }

        $parts = parse_url($url);

        if (false === $parts) {
            return null;
        }

        return ['host' => isset($parts['host']) ? strtolower($parts['host']) : null, 'path' => self::key($parts['path'] ?? '/')];
    }

    /**
     * @param array{host: string|null, path: string} $target
     * @param array<string, array<string, mixed>>    $redirects
     */
    private function next(array $target, array $redirects): string|null
    {
        foreach ($redirects as $id => $redirect) {
            if ($redirect['source'] === $target['path'] && (null === $target['host'] || [] === $redirect['hosts'] || $this->hostMatches($target['host'], $redirect['hosts']))) {
                return $id;
            }
        }

        return null;
    }

    /**
     * An absolute target stays inside the site if its domain is one the redirect
     * applies to or, for redirects on every domain, one of the websites.
     *
     * @param list<string> $hosts
     * @param list<string> $siteHosts
     */
    private function isInternal(string $host, array $hosts, array $siteHosts): bool
    {
        return [] === $hosts ? \in_array($host, $siteHosts, true) : $this->hostMatches($host, $hosts);
    }

    /**
     * @param list<string> $hosts
     */
    private function hostMatches(string $host, array $hosts): bool
    {
        // Redirects without hosts apply to every domain, so a target on any domain may
        // hit them
        return [] === $hosts || \in_array($host, array_map('strtolower', $hosts), true);
    }

    /**
     * @param list<string>                        $ids
     * @param array<string, array<string, mixed>> $redirects
     */
    private function sharesHost(array $ids, array $redirects): bool
    {
        $seen = [];

        foreach ($ids as $id) {
            $hosts = $redirects[$id]['hosts'] ?: ['*'];

            foreach ($hosts as $host) {
                if (isset($seen[$host]) || isset($seen['*']) || ('*' === $host && [] !== $seen)) {
                    return true;
                }

                $seen[$host] = true;
            }
        }

        return false;
    }

    /**
     * @param list<string>                        $chain
     * @param array<string, array<string, mixed>> $redirects
     */
    private function describe(array $chain, array $redirects): string
    {
        return implode(' → ', array_map(static fn (string $id): string => $redirects[$id]['source'].' ('.$id.')', $chain));
    }

    /**
     * Chains that are part of a longer chain are reported only once.
     *
     * @param array<int, array<string, mixed>> $issues
     *
     * @return list<array<string, mixed>>
     */
    private function unique(array $issues): array
    {
        $chains = array_filter($issues, static fn (array $i): bool => 'chain' === $i['type']);
        $loops = [];

        foreach ($issues as $key => $issue) {
            if ('loop' === $issue['type']) {
                $sorted = $issue['ids'];
                sort($sorted);

                if (isset($loops[implode(',', $sorted)])) {
                    unset($issues[$key]);
                }

                $loops[implode(',', $sorted)] = true;

                continue;
            }

            if ('chain' !== $issue['type']) {
                continue;
            }

            foreach ($chains as $other) {
                if (\count($other['ids']) > \count($issue['ids']) && \array_slice($other['ids'], -\count($issue['ids'])) === $issue['ids']) {
                    unset($issues[$key]);
                    break;
                }
            }
        }

        return array_values($issues);
    }

    private static function key(string $path): string
    {
        $path = '/'.ltrim((string) (parse_url($path, PHP_URL_PATH) ?? $path), '/');

        return rawurldecode($path);
    }
}
