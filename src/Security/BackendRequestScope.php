<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Security;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Session\Attribute\ArrayAttributeBag;
use Contao\DcaLoader;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * A back end form request with a throwaway session. DCA callbacks and voters of
 * extensions expect one, but MCP requests are stateless.
 */
class BackendRequestScope
{
    private const ATTRIBUTE = '_contao_mcp_scope';

    private string $dcaSwitchMethod = 'switchToCurrentRequest';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ContaoFramework $framework,
    ) {
    }

    /**
     * Runs the operation in such a request, unless there is one already.
     *
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    public function run(\Closure $operation): mixed
    {
        if ($this->requestStack->getCurrentRequest()?->attributes->get(self::ATTRIBUTE)) {
            return $operation();
        }

        $this->push();

        try {
            return $operation();
        } finally {
            $this->pop();
        }
    }

    /**
     * Contao 5.7+ keeps the DCA per request: switch it along with the form request,
     * so callbacks with sub-requests (e.g. the record preview) find it again. The
     * loaded DCAs are taken over into the form request.
     */
    public function push(): void
    {
        $current = $this->requestStack->getCurrentRequest();

        $request = Request::create(null !== $current ? $current->getSchemeAndHttpHost().'/contao' : '/contao', 'POST');
        $request->attributes->set('_scope', 'backend');
        $request->attributes->set(self::ATTRIBUTE, true);

        $session = new Session(new MockArraySessionStorage());

        foreach (['contao_backend' => '_contao_be_attributes', 'contao_frontend' => '_contao_fe_attributes'] as $name => $storageKey) {
            $bag = new ArrayAttributeBag($storageKey);
            $bag->setName($name);

            $session->registerBag($bag);
        }

        $request->setSession($session);

        $this->requestStack->push($request);

        if (!$this->hasDcaPerRequest()) {
            return;
        }

        $dca = $GLOBALS['TL_DCA'] ?? [];

        $this->switchDca();

        $GLOBALS['TL_DCA'] = [...$dca, ...$GLOBALS['TL_DCA'] ?? []];
    }

    public function pop(): void
    {
        $this->requestStack->pop();

        if ($this->hasDcaPerRequest()) {
            $this->switchDca();
        }
    }

    private function switchDca(): void
    {
        // Called by name through the adapter: the method does not exist in Contao 5.3
        $this->framework->getAdapter(DcaLoader::class)->{$this->dcaSwitchMethod}();
    }

    /**
     * Contao 5.3 has one global DCA, newer versions one per request.
     */
    private function hasDcaPerRequest(): bool
    {
        return \in_array($this->dcaSwitchMethod, get_class_methods(DcaLoader::class), true);
    }
}
