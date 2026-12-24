<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Presentation\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * The headers around a page's Markdown rendition.
 *
 * The rendition itself is koh/structured-content's: it answers
 * `Accept: text/markdown`. This middleware runs outside of it and adds what a
 * client and a cache need to know:
 *
 * - an HTML page that has a rendition links to it with
 *   `Link: <url>; rel="alternate"; type="text/markdown"` (RFC 8288, the
 *   discovery hint llms.txt asks for);
 * - the Markdown answer carries the site's `Content-Signal` policy;
 * - the Markdown answer for a signed-in frontend user is private: it may hold
 *   content of the user's groups, which no shared cache may keep.
 */
final class MarkdownHeadersMiddleware implements MiddlewareInterface
{
    private const string MARKDOWN = 'text/markdown';

    /**
     * Content-Signal keys (https://contentsignals.org). Unknown keys and
     * values other than yes/no are dropped rather than passed on.
     */
    private const array CONTENT_SIGNAL_KEYS = ['search', 'ai-input', 'ai-train'];

    public function __construct(
        private readonly Context $context,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        $site = $request->getAttribute('site');
        if (!$site instanceof Site || !(bool) $site->getSettings()->get('semanticDelivery.enabled', false)) {
            return $response;
        }

        $mediaType = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]));

        if (self::MARKDOWN === $mediaType) {
            return $this->completeMarkdown($response, $site);
        }

        // The same URL is answered as HTML or Markdown depending on Accept, so
        // a cache has to key on it for every answer.
        $response = $this->withVaryAccept($response);

        if (200 !== $response->getStatusCode() || !in_array($mediaType, ['text/html', 'application/xhtml+xml'], true) || !$this->hasRendition($request)) {
            return $response;
        }

        $target = (string) $request->getUri()->withFragment('')->withUserInfo('');

        return $response->withAddedHeader('Link', '<' . $target . '>; rel="alternate"; type="' . self::MARKDOWN . '"');
    }

    /**
     * Normalises a configured Content-Signal policy, e.g.
     * `search=yes, ai-input=yes, ai-train=no`. Returns '' when nothing valid
     * is configured, in which case no header is sent.
     */
    public static function contentSignal(mixed $configured): string
    {
        if (!is_string($configured)) {
            return '';
        }

        $signals = [];
        foreach (explode(',', $configured) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $key = strtolower(trim($key));
            $value = strtolower(trim($value));
            if (in_array($key, self::CONTENT_SIGNAL_KEYS, true) && in_array($value, ['yes', 'no'], true)) {
                $signals[$key] = $key . '=' . $value;
            }
        }

        return implode(', ', $signals);
    }

    private function completeMarkdown(ResponseInterface $response, Site $site): ResponseInterface
    {
        $contentSignal = self::contentSignal($site->getSettings()->get('semanticDelivery.contentSignal', ''));
        if ('' !== $contentSignal) {
            $response = $response->withHeader('Content-Signal', $contentSignal);
        }

        if ($this->isAuthenticatedFrontendUser()) {
            $response = $response->withHeader('Cache-Control', 'private, no-store, max-age=0');
        }

        return $this->withVaryAccept($response);
    }

    /**
     * Whether koh/structured-content answers this URL as Markdown: the page
     * itself, not a page type, a plugin's detail URL or a shortcut.
     */
    private function hasRendition(ServerRequestInterface $request): bool
    {
        $page = $request->getAttribute('frontend.page.information');
        $routing = $request->getAttribute('routing');

        return $page instanceof PageInformation
            && $routing instanceof PageArguments
            && in_array($routing->getPageType(), ['', '0'], true)
            && [] === $routing->getRouteArguments()
            && PageRepository::DOKTYPE_SHORTCUT !== (int) ($page->getPageRecord()['doktype'] ?? 0);
    }

    private function withVaryAccept(ResponseInterface $response): ResponseInterface
    {
        foreach ($response->getHeader('Vary') as $line) {
            foreach (explode(',', $line) as $token) {
                $token = trim($token);
                if ('*' === $token || 0 === strcasecmp($token, 'Accept')) {
                    return $response;
                }
            }
        }

        return $response->withAddedHeader('Vary', 'Accept');
    }

    private function isAuthenticatedFrontendUser(): bool
    {
        try {
            $userId = $this->context->getPropertyFromAspect('frontend.user', 'id');
            $groupIds = $this->context->getPropertyFromAspect('frontend.user', 'groupIds');
        } catch (\Throwable) {
            // No frontend.user aspect available — treat as anonymous.
            return false;
        }

        if (is_int($userId) && $userId > 0) {
            return true;
        }

        // -1 and -2 are the anonymous / login groups; any positive group id
        // means a logged-in user.
        return is_array($groupIds) && [] !== array_filter($groupIds, static fn(mixed $id): bool => is_int($id) && $id > 0);
    }
}
