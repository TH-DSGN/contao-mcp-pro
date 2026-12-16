<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Support;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\Page\PageRegistry;
use Contao\Model\Registry;
use Contao\PageModel;

/**
 * The URL path and host of a page as Contao routes it (URL prefix, alias, URL
 * suffix), without parameters, e.g. "/en/about.html".
 */
class PagePaths
{
    /**
     * @var array<int, array{host: string, path: string}|null>
     */
    private array $cache = [];

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly PageRegistry $pageRegistry,
    ) {
    }

    /**
     * @return array{host: string, path: string}|null null if the page does not exist or has no route
     */
    public function of(int $id, bool $fresh = false): array|null
    {
        if (!$fresh && \array_key_exists($id, $this->cache)) {
            return $this->cache[$id];
        }

        if ($fresh) {
            // The writer changes the database, not the models Contao keeps in its registry
            $registry = Registry::getInstance();
            $model = $registry->fetch('tl_page', $id);

            if (null !== $model) {
                $registry->unregister($model);
            }
        }

        $page = $this->framework->getAdapter(PageModel::class)->findWithDetails($id);

        if (!$page instanceof PageModel || !$this->pageRegistry->isRoutable($page)) {
            return $this->cache[$id] = null;
        }

        try {
            $route = $this->pageRegistry->getRoute($page);
            $static = $route->compile()->getStaticPrefix();

            $prefix = '' !== $route->getUrlPrefix() ? '/'.$route->getUrlPrefix() : '';

            // Like the PageUrlGenerator: the "index" alias is the start page "/"
            if ($static === $prefix.'/index' || $static === $prefix.'/index'.$route->getUrlSuffix()) {
                return $this->cache[$id] = ['host' => $route->getHost(), 'path' => $prefix.'/'];
            }

            $path = str_ends_with($static, $route->getUrlSuffix()) ? $static : $static.$route->getUrlSuffix();
        } catch (\Throwable) {
            return $this->cache[$id] = null;
        }

        return $this->cache[$id] = ['host' => $route->getHost(), 'path' => '/'.ltrim($path, '/')];
    }

    /**
     * URL prefix and suffix that Contao adds to pages below the given page.
     *
     * @return array{prefix: string, suffix: string}|null
     */
    public function affixes(int $id): array|null
    {
        $page = $this->framework->getAdapter(PageModel::class)->findWithDetails($id);

        if (!$page instanceof PageModel) {
            return null;
        }

        return ['prefix' => (string) $page->urlPrefix, 'suffix' => (string) $page->urlSuffix];
    }
}
