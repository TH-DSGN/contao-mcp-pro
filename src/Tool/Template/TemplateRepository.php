<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Template;

use Contao\CoreBundle\Twig\Loader\ContaoFilesystemLoader;
use Contao\CoreBundle\Twig\Loader\ThemeNamespace;
use Contao\TemplateLoader;
use Doctrine\DBAL\Connection;
use Symfony\Component\Filesystem\Path;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Templates as Contao's Twig filesystem loader sees them: custom templates in
 * templates/ (including theme folders) and the templates of the bundles.
 *
 * Only administrators may change templates: templates contain code (PHP templates
 * run any PHP code), and the template studio is limited to administrators as
 * well. Reading follows the back end: administrators read all templates, other
 * users what the voters of the legacy template editor (tl_templates, module
 * "Templates") allow, which in Contao 5.7 excludes Twig templates and does not
 * exist in Contao 6.
 */
final class TemplateRepository
{
    public const DIRECTORY = 'templates';

    private const PATH_PATTERN = '~^(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.(?:html5|[a-z0-9]+\.twig)$~';

    public function __construct(
        private readonly ContaoFilesystemLoader $loader,
        private readonly PermissionGuard $guard,
        private readonly Connection $connection,
        private readonly string $projectDir,
    ) {
    }

    /**
     * All templates: identifier => list of entries in inheritance order (the first
     * one wins).
     *
     * @return array<string, list<array{path: string, name: string, custom: bool, theme: string|null}>>
     */
    public function chains(): array
    {
        $chains = [];

        foreach ($this->allChains() as $identifier => $chain) {
            foreach ($chain as $absolute => $name) {
                $path = Path::makeRelative($absolute, $this->projectDir);

                $chains[(string) $identifier][] = [
                    'path' => $path,
                    'name' => $name,
                    'custom' => str_starts_with($path, self::DIRECTORY.'/'),
                    'theme' => 1 === preg_match('~^@Contao_Theme_([^/]+)/~', $name, $m) ? $m[1] : null,
                ];
            }
        }

        ksort($chains);

        return $chains;
    }

    /**
     * Finds a template by its project-relative path.
     *
     * @return array{identifier: string, path: string, name: string, custom: bool, theme: string|null, chain: list<array{path: string, name: string, custom: bool, theme: string|null}>}|null
     */
    public function findByPath(string $path): array|null
    {
        foreach ($this->chains() as $identifier => $chain) {
            foreach ($chain as $entry) {
                if ($entry['path'] === $path) {
                    return ['identifier' => $identifier, ...$entry, 'chain' => $chain];
                }
            }
        }

        return null;
    }

    /**
     * The template that wins for an identifier: the custom one of the theme if given,
     * otherwise the first one outside of themes.
     *
     * @return array{identifier: string, path: string, name: string, custom: bool, theme: string|null, chain: list<array{path: string, name: string, custom: bool, theme: string|null}>}|null
     */
    public function findByIdentifier(string $identifier, string|null $theme = null): array|null
    {
        $chain = $this->chains()[$identifier] ?? null;

        if (null === $chain) {
            return null;
        }

        foreach ($chain as $entry) {
            if ($entry['theme'] === $theme) {
                return ['identifier' => $identifier, ...$entry, 'chain' => $chain];
            }
        }

        return null;
    }

    /**
     * Normalizes a path below templates/ ("content_element/text/my.html.twig" or
     * "templates/mytheme/ce_text.html5") to a project-relative path.
     *
     * @throws ToolException
     */
    public function customPath(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path));
        $path = preg_replace('~^/?'.self::DIRECTORY.'/~', '', $path) ?? '';

        if (str_ends_with($path, '.html5') && !self::supportsPhpTemplates()) {
            throw new ToolException(ErrorCode::ValidationFailed, 'This Contao version has no PHP templates (.html5).', 'Use a Twig template (.html.twig) instead.');
        }

        if (1 !== preg_match(self::PATH_PATTERN, $path) || str_contains($path, '..')) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" is not a valid template path.', $path), 'Pass a path below templates/ ending in .html.twig (Twig) or .html5 (legacy PHP template), e.g. "content_element/text/highlight.html.twig". Folders and names: letters, digits, "_", "-" and ".".');
        }

        return self::DIRECTORY.'/'.$path;
    }

    /**
     * Contao 6 renders Twig templates only.
     */
    public static function supportsPhpTemplates(): bool
    {
        return class_exists(TemplateLoader::class);
    }

    public function absolute(string $path): string
    {
        return Path::join($this->projectDir, $path);
    }

    public static function isTwig(string $path): bool
    {
        return str_ends_with($path, '.twig');
    }

    /**
     * @param 'read'|'create'|'update' $action
     */
    public function canAccess(string $path, string $action): bool
    {
        if ($this->guard->isGranted('ROLE_ADMIN')) {
            return true;
        }

        if (!$this->hasLegacyEditor()) {
            return false;
        }

        // Changes are limited to administrators (see the class comment)
        if ('read' !== $action) {
            return false;
        }

        return $this->guard->canRead('tl_templates', ['id' => $path, 'pid' => \dirname($path)]);
    }

    /**
     * @param 'read'|'create'|'update' $action
     *
     * @throws ToolException
     */
    public function denyUnlessAccess(string $path, string $action): void
    {
        if ($this->canAccess($path, $action)) {
            return;
        }

        $hint = 'read' === $action
            ? 'Twig templates can only be read by administrators (like the template studio in the back end).'
            : 'Only administrators may change templates. Ask an administrator to make the change.';

        throw new ToolException(ErrorCode::PermissionDenied, \sprintf('You may not %s the template "%s".', 'read' === $action ? 'read' : 'change', $path), $hint);
    }

    /**
     * Administrators or users of the legacy template editor (Contao 5.3 and 5.7).
     *
     * @throws ToolException
     */
    public function denyUnlessAnyAccess(): void
    {
        if ($this->guard->isGranted('ROLE_ADMIN') || ($this->hasLegacyEditor() && $this->guard->canAccessModule('tpl_editor'))) {
            return;
        }

        throw new ToolException(ErrorCode::PermissionDenied, 'You have no access to templates.', 'Templates need an administrator or, in Contao 5.3 and 5.7, the back end module "Templates".');
    }

    public function refresh(): void
    {
        $this->loader->warmUp(true);
    }

    /**
     * The inheritance chains including all theme folders. Contao 5.3 only returns one
     * theme per call.
     *
     * @return array<string, array<string, string>>
     */
    private function allChains(): array
    {
        $parameter = (new \ReflectionMethod($this->loader, 'getInheritanceChains'))->getParameters()[0] ?? null;
        $type = $parameter?->getType();

        if ($type instanceof \ReflectionUnionType && \in_array('true', array_map(static fn ($t): string => $t instanceof \ReflectionNamedType ? $t->getName() : '', $type->getTypes()), true)) {
            // Contao 5.7+: all themes at once
            return $this->loader->getInheritanceChains(true);
        }

        $chains = $this->loader->getInheritanceChains();

        try {
            $folders = $this->connection->fetchFirstColumn("SELECT templates FROM tl_theme WHERE templates != ''");
        } catch (\Throwable) {
            $folders = [];
        }

        $namespace = new ThemeNamespace();

        foreach ($folders as $folder) {
            foreach ($this->loader->getInheritanceChains($namespace->generateSlug(Path::makeRelative((string) $folder, self::DIRECTORY))) as $identifier => $chain) {
                $chains[$identifier] = ($chains[$identifier] ?? []) + $chain;
            }
        }

        return $chains;
    }

    private function hasLegacyEditor(): bool
    {
        try {
            $this->guard->loadDca('tl_templates');
        } catch (\Throwable) {
            return false;
        }

        return isset($GLOBALS['TL_DCA']['tl_templates']['config']);
    }
}
