<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use Contao\CoreBundle\Monolog\ContaoContext;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Template\TemplateRepository;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Usage\UsageFinder;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Source;

/**
 * Writes and renames custom templates below templates/. Every change of an
 * existing template is backed up to var/mcp/template-backups first, the syntax is
 * checked before writing, and Contao's template hierarchy and the Twig cache are
 * refreshed afterwards.
 */
final class TemplateWriter
{
    public const BACKUP_DIRECTORY = 'var/mcp/template-backups';

    private const MAX_BACKUPS_PER_TEMPLATE = 20;

    private const MAX_SIZE = 524288;

    private readonly Filesystem $filesystem;

    public function __construct(
        private readonly TemplateRepository $repository,
        private readonly Environment $twig,
        private readonly UsageFinder $usageFinder,
        private readonly LoggerInterface $logger,
        private readonly string $projectDir,
    ) {
        $this->filesystem = new Filesystem();
    }

    /**
     * Creates or overwrites a custom template.
     *
     * @return array{path: string, created: bool, changed: bool, backup: string|null, dry_run: bool, size: int}
     *
     * @throws ToolException
     */
    public function write(string $path, string $content, ToolContext $context, bool $dryRun): array
    {
        $path = $this->repository->customPath($path);
        $absolute = $this->repository->absolute($path);
        $exists = is_file($absolute);

        $this->repository->denyUnlessAccess($path, $exists ? 'update' : 'create');

        if (\strlen($content) > self::MAX_SIZE) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The template is too large (max. 512 KB).');
        }

        $this->checkSyntax($path, $content);

        $old = $exists ? (string) file_get_contents($absolute) : null;
        $changed = $old !== $content;
        $backup = null;

        if (!$dryRun && $changed) {
            if (null !== $old) {
                $backup = $this->backup($path, $old);
            }

            $this->filesystem->dumpFile($absolute, $content);

            $this->refresh($path);
            $this->log(\sprintf('Template "%s" was %s%s', $path, $exists ? 'changed' : 'created', null === $backup ? '' : ' (backup '.$backup.')'), $context);
        }

        return ['path' => $path, 'created' => !$exists, 'changed' => $changed, 'backup' => $backup, 'dry_run' => $dryRun, 'size' => \strlen($content)];
    }

    /**
     * Renames or moves a custom template within templates/.
     *
     * @return array{old_path: string, path: string, old_identifier: string|null, identifier_still_available: bool, dry_run: bool}
     *
     * @throws ToolException
     */
    public function rename(string $path, string $newPath, ToolContext $context, bool $dryRun, bool $ignoreReferences): array
    {
        $path = $this->repository->customPath($path);
        $newPath = $this->repository->customPath($newPath);

        if (!is_file($this->repository->absolute($path))) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('The template "%s" does not exist.', $path), 'Call template_list with source "custom" to see the custom templates.');
        }

        if (TemplateRepository::isTwig($path) !== TemplateRepository::isTwig($newPath)) {
            throw new ToolException(ErrorCode::ValidationFailed, 'A template cannot change between Twig (.twig) and PHP (.html5).', 'Create a new template with template_write instead.');
        }

        if (is_file($this->repository->absolute($newPath))) {
            throw new ToolException(ErrorCode::Conflict, \sprintf('The template "%s" already exists.', $newPath), 'Choose another name, or change that template with template_write.');
        }

        $this->repository->denyUnlessAccess($path, 'update');

        $template = $this->repository->findByPath($path);
        $identifier = $template['identifier'] ?? null;

        // References by identifier only break if no other template (e.g. of a bundle)
        // takes its place
        $remaining = array_filter($template['chain'] ?? [], static fn (array $entry): bool => $entry['path'] !== $path && null === $entry['theme']);
        $stillAvailable = [] !== $remaining || null === $identifier;

        if (null !== $identifier && !$stillAvailable) {
            $usages = $this->usageFinder->findTemplate($identifier, [$path]);

            if ([] !== $usages) {
                if (!$ignoreReferences) {
                    throw RecordWriter::blockedByUsage('Template "'.$identifier.'"', $usages);
                }

                if (!$dryRun) {
                    $this->log(\sprintf('Template "%s" was renamed with ignore_references although %d references point to it', $path, \count($usages)), $context);
                }
            }
        }

        if (!$dryRun) {
            $this->filesystem->rename($this->repository->absolute($path), $this->repository->absolute($newPath));

            $this->refresh($newPath);
            $this->log(\sprintf('Template "%s" was renamed to "%s"', $path, $newPath), $context);
        }

        return ['old_path' => $path, 'path' => $newPath, 'old_identifier' => $identifier, 'identifier_still_available' => $stillAvailable, 'dry_run' => $dryRun];
    }

    /**
     * Backups, newest first, optionally of one template.
     *
     * @return list<array{backup: string, path: string, created_at: string, size: int}>
     */
    public function backups(string|null $path = null): array
    {
        $root = Path::join($this->projectDir, self::BACKUP_DIRECTORY);

        if (!is_dir($root)) {
            return [];
        }

        $backups = [];

        foreach ((new Finder())->files()->in($root)->ignoreDotFiles(false) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            $templatePath = explode('/', $relative, 2)[1] ?? '';

            if (null !== $path && $templatePath !== $path) {
                continue;
            }

            $backups[] = [
                'backup' => $relative,
                'path' => $templatePath,
                'created_at' => date(DATE_ATOM, (int) $file->getMTime()),
                'size' => (int) $file->getSize(),
            ];
        }

        usort($backups, static fn (array $a, array $b): int => strcmp($b['backup'], $a['backup']));

        return $backups;
    }

    /**
     * Writes a backup back (after backing up the current version).
     *
     * @return array{path: string, created: bool, changed: bool, backup: string|null, dry_run: bool, size: int}
     *
     * @throws ToolException
     */
    public function restore(string $backup, ToolContext $context, bool $dryRun): array
    {
        $backup = str_replace('\\', '/', trim($backup));

        foreach ($this->backups() as $entry) {
            if ($entry['backup'] === $backup) {
                return $this->write($entry['path'], (string) file_get_contents(Path::join($this->projectDir, self::BACKUP_DIRECTORY, $backup)), $context, $dryRun);
            }
        }

        throw new ToolException(ErrorCode::NotFound, \sprintf('The backup "%s" does not exist.', $backup), 'Call template_backup_list to see the backups.');
    }

    /**
     * @throws ToolException
     */
    private function checkSyntax(string $path, string $content): void
    {
        if (TemplateRepository::isTwig($path)) {
            try {
                $this->twig->parse($this->twig->tokenize(new Source($content, '@Contao_Global/'.substr($path, \strlen(TemplateRepository::DIRECTORY) + 1), $path)));
            } catch (SyntaxError $e) {
                throw new ToolException(ErrorCode::ValidationFailed, 'Twig syntax error: '.$e->getRawMessage(), \sprintf('Fix line %d and try again. Nothing was written.', $e->getTemplateLine()), ['line' => $e->getTemplateLine()]);
            }

            return;
        }

        try {
            $tokens = token_get_all($content, TOKEN_PARSE);
            unset($tokens);
        } catch (\ParseError $e) {
            throw new ToolException(ErrorCode::ValidationFailed, 'PHP syntax error: '.$e->getMessage(), \sprintf('Fix line %d and try again. Nothing was written.', $e->getLine()), ['line' => $e->getLine()]);
        }
    }

    private function backup(string $path, string $content): string
    {
        $id = date('Ymd-His').'-'.bin2hex(random_bytes(3));
        $relative = $id.'/'.$path;

        $this->filesystem->dumpFile(Path::join($this->projectDir, self::BACKUP_DIRECTORY, $relative), $content);

        foreach (\array_slice($this->backups($path), self::MAX_BACKUPS_PER_TEMPLATE) as $old) {
            $this->filesystem->remove(Path::join($this->projectDir, self::BACKUP_DIRECTORY, explode('/', $old['backup'], 2)[0]));
        }

        return $relative;
    }

    private function refresh(string $path): void
    {
        $this->repository->refresh();

        if (!TemplateRepository::isTwig($path) || null === ($template = $this->repository->findByPath($path))) {
            return;
        }

        try {
            $this->twig->removeCache($template['name']);
        } catch (\LogicException) {
            // The configured cache cannot remove single templates
        }
    }

    private function log(string $message, ToolContext $context): void
    {
        $this->logger->info($message.' (via MCP)', ['contao' => new ContaoContext(__METHOD__, ContaoContext::GENERAL, (string) $context->user->username, null, null, 'BE')]);
    }
}
