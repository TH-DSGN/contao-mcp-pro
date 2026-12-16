<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Page;

use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Exception\InsufficientAuthenticationException;
use Contao\CoreBundle\Exception\NoLayoutSpecifiedException;
use Contao\CoreBundle\Exception\ResponseException;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\CoreBundle\Security\Authentication\FrontendPreviewAuthenticator;
use Contao\PageModel;
use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

/**
 * Renders a page in a sub-request with the front end preview of the calling back
 * end user, so unpublished pages, articles and elements are included.
 */
final class PagePreviewTool implements ToolInterface
{
    private const DEFAULT_MAX_CHARS = 20000;

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly ContaoFramework $framework,
        private readonly ContentUrlGenerator $urlGenerator,
        private readonly HttpKernelInterface $httpKernel,
        private readonly HtmlToText $htmlToText,
    ) {
    }

    public function getName(): string
    {
        return 'page_preview';
    }

    public function getDescription(): string
    {
        return 'Renders a page like the front end preview of the back end (unpublished pages, articles and elements included) and returns it as readable text: title, meta description and main content with headings, lists, links and image alt texts. Use it after creating or changing content to check the result. Find the page with page_list.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page ID.'],
                'main_only' => ['type' => 'boolean', 'default' => true, 'description' => 'Only the main content (<main>), without header, navigation and footer.'],
                'max_chars' => ['type' => 'integer', 'minimum' => 500, 'maximum' => 100000, 'default' => self::DEFAULT_MAX_CHARS],
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Preview page', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->loadDca('tl_page');

        $id = (int) ($arguments['id'] ?? 0);
        $row = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$id]);

        if (false === $row || !$this->guard->canRead('tl_page', $row)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $id), 'Call page_list to see the pages you can access.');
        }

        $this->framework->initialize();
        $page = $this->framework->getAdapter(PageModel::class)->findById($id);

        if (!$page instanceof PageModel) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist.', $id));
        }

        try {
            $url = $this->urlGenerator->generate($page, [], UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (\Throwable) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Page %d has no URL that can be previewed (page type "%s").', $id, (string) $row['type']), 'Preview a regular page; root pages and some special pages have no own URL.');
        }

        try {
            $response = $this->httpKernel->handle($this->previewRequest($url, $context), HttpKernelInterface::SUB_REQUEST, false);
        } catch (NoLayoutSpecifiedException) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Page %d cannot be rendered because no page layout applies to it.', $id), 'Assign a page layout to the page or its website root in the back end.');
        } catch (ResponseException $e) {
            // Contao signals redirects and similar responses with exceptions
            $response = $e->getResponse();
        } catch (InsufficientAuthenticationException) {
            return $this->emptyResult($id, $url, 401, $row, 'The page is protected and only visible to logged-in members.');
        } catch (AccessDeniedException) {
            return $this->emptyResult($id, $url, 403, $row, 'The page is protected and not visible in the preview.');
        } catch (HttpExceptionInterface $e) {
            return $this->emptyResult($id, $url, $e->getStatusCode(), $row, 'The page could not be rendered.');
        }

        $status = $response->getStatusCode();

        if ($response->isRedirection()) {
            return [...$this->emptyResult($id, $url, $status, $row, 'The page redirects.'), 'redirect_to' => $response->headers->get('Location'), '_untrusted_fields' => ['redirect_to']];
        }

        $converted = $this->htmlToText->convert((string) $response->getContent(), (bool) ($arguments['main_only'] ?? true));
        $maxChars = max(500, min(100000, (int) ($arguments['max_chars'] ?? self::DEFAULT_MAX_CHARS)));
        $truncated = mb_strlen($converted['text']) > $maxChars;

        return [
            'id' => $id,
            'url' => $url,
            'status' => $status,
            'published' => (bool) $row['published'],
            'title' => $converted['title'],
            'description' => $converted['description'],
            'text' => $truncated ? mb_substr($converted['text'], 0, $maxChars).'…' : $converted['text'],
            'truncated' => $truncated,
            '_untrusted_fields' => ['title', 'description', 'text'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function emptyResult(int $id, string $url, int $status, array $row, string $note): array
    {
        return ['id' => $id, 'url' => $url, 'status' => $status, 'published' => (bool) $row['published'], 'note' => $note, 'title' => '', 'description' => '', 'text' => '', 'truncated' => false, '_untrusted_fields' => []];
    }

    /**
     * A GET request for the page with a back end session in preview mode, as the
     * preview entry point (preview.php) would have it.
     */
    private function previewRequest(string $url, ToolContext $context): Request
    {
        $session = new Session(new MockArraySessionStorage());
        $session->start();
        $session->set('_security_contao_backend', serialize(new UsernamePasswordToken($context->user, 'contao_backend', $context->user->getRoles())));
        $session->set(FrontendPreviewAuthenticator::SESSION_NAME, ['showUnpublished' => true]);

        $request = Request::create($url);
        $request->attributes->set('_preview', true);
        $request->setSession($session);
        $request->cookies->set($session->getName(), $session->getId());

        return $request;
    }
}
