<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Presentation\Middleware;

use Koh\StructuredContent\Presentation\Event\MarkdownFrontMatterEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * Supports Accept: text/markdown content negotiation.
 * Returns page content as Markdown instead of HTML when requested.
 *
 * An HTML page that has a Markdown rendition says so with
 * `Link: <url>; rel="alternate"; type="text/markdown"` (RFC 8288, the
 * discovery hint llms.txt asks for), and a Markdown answer carries the site's
 * `Content-Signal` policy when one is configured.
 *
 * The rendition starts with the front matter other extensions add through
 * koh/structured-content's MarkdownFrontMatterEvent, the same event its own
 * Markdown answer dispatches, so a listener reaches both renditions.
 */
final class MarkdownNegotiationMiddleware implements MiddlewareInterface
{
    private const string MARKDOWN = 'text/markdown';

    /**
     * Content-Signal keys (https://contentsignals.org). Unknown keys and
     * values other than yes/no are dropped rather than passed on.
     */
    private const array CONTENT_SIGNAL_KEYS = ['search', 'ai-input', 'ai-train'];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly Context $context,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!self::prefersMarkdown($request->getHeaderLine('Accept'))) {
            $response = $handler->handle($request)->withAddedHeader('Vary', 'Accept');

            return $this->withMarkdownAlternate($request, $response);
        }

        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return $handler->handle($request);
        }

        $settings = $site->getSettings();
        if (!(bool) $settings->get('semanticDelivery.enabled')) {
            return $handler->handle($request);
        }

        // Let the regular pipeline run to resolve routing and page info
        $response = $handler->handle($request);

        // Only a regular HTML page has a Markdown rendition. Everything else
        // that runs through the page pipeline (XML sitemap, feeds, JSON page
        // types) carries the page record of the page it is attached to —
        // for the sitemap that is the root page — so rendering Markdown from
        // it would answer /sitemap.xml with the homepage. Redirects and error
        // pages keep their status and body as well. The decision is taken on
        // the response, because that is the only place that knows for sure
        // what the pipeline produced.
        if (!$this->isHtmlPageResponse($response)) {
            return $this->withVaryAccept($response);
        }

        $pageInformation = $request->getAttribute('frontend.page.information');
        if (!$pageInformation instanceof PageInformation) {
            return $response;
        }

        $pageData = $pageInformation->getPageRecord();
        $contentElements = $this->getContentElements($request);

        $markdown = $this->frontMatter($request, $site, $pageInformation->getId())
            . $this->renderMarkdown($pageData, $contentElements, $site);
        $tokenCount = (int) ceil(strlen($markdown) / 4);

        // Cache-Control depends on whether any FrontendGroupRestriction-
        // sensitive content was filtered: a logged-in FE user's response
        // must NOT be cached publicly because the next anonymous request
        // would receive their fe_group-only content from the proxy cache.
        // Use the same gate as TYPO3 Core: a non-empty frontend.user aspect
        // means we are in a private response.
        $isPrivate = $this->isAuthenticatedFrontendUser();
        $cacheControl = $isPrivate
            ? 'private, no-store, max-age=0'
            : 'public, max-age=3600';

        $headers = [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'X-Markdown-Tokens' => (string) $tokenCount,
            'Vary' => 'Accept, Cookie',
            'Cache-Control' => $cacheControl,
        ];

        $contentSignal = self::contentSignal($settings->get('semanticDelivery.contentSignal', ''));
        if ('' !== $contentSignal) {
            $headers['Content-Signal'] = $contentSignal;
        }

        return new HtmlResponse($markdown, 200, $headers);
    }

    /**
     * Whether the client prefers Markdown over HTML (RFC 9110 §12.5.1).
     *
     * Only an explicit `text/markdown` range selects it — `*\/*` or `text/*`
     * do not, since every browser sends those. A quality of 0 means "not
     * acceptable" and never selects it; a lower quality than the client gives
     * HTML (directly or through a wildcard) loses to HTML. A tie goes to
     * Markdown: a client that names it explicitly asked for it.
     */
    public static function prefersMarkdown(string $accept): bool
    {
        $markdown = null;
        $html = 0.0;
        $htmlSpecificity = -1;

        foreach (explode(',', $accept) as $range) {
            $parts = explode(';', $range);
            $mediaRange = strtolower(trim(array_shift($parts)));
            if ('' === $mediaRange) {
                continue;
            }

            $quality = 1.0;
            foreach ($parts as $parameter) {
                [$name, $value] = array_pad(explode('=', $parameter, 2), 2, '');
                if ('q' === strtolower(trim($name))) {
                    $value = trim($value);
                    $quality = 1 === preg_match('/^(?:0(?:\.\d{0,3})?|1(?:\.0{0,3})?)$/', $value) ? (float) $value : 0.0;
                }
            }

            if (self::MARKDOWN === $mediaRange) {
                $markdown = max($markdown ?? 0.0, $quality);

                continue;
            }

            // The most specific range that matches text/html decides its
            // quality (RFC 9110 §12.5.1).
            $specificity = match ($mediaRange) {
                'text/html' => 2,
                'text/*' => 1,
                '*/*' => 0,
                default => -1,
            };
            if ($specificity > $htmlSpecificity) {
                $htmlSpecificity = $specificity;
                $html = $quality;
            } elseif ($specificity === $htmlSpecificity && $specificity >= 0) {
                $html = max($html, $quality);
            }
        }

        return null !== $markdown && $markdown > 0.0 && $markdown >= $html;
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

    /**
     * Points an HTML page at its Markdown rendition. The rendition lives at
     * the same URL and is chosen by Accept, so the link target is the
     * requested URL itself. Only pages this middleware would convert get it:
     * a 200 HTML page on a site with Semantic Delivery enabled.
     */
    private function withMarkdownAlternate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || !(bool) $site->getSettings()->get('semanticDelivery.enabled', false)) {
            return $response;
        }
        if (!$this->isHtmlPageResponse($response) || !$request->getAttribute('frontend.page.information') instanceof PageInformation) {
            return $response;
        }

        $target = (string) $request->getUri()->withFragment('')->withUserInfo('');

        return $response->withAddedHeader('Link', '<' . $target . '>; rel="alternate"; type="' . self::MARKDOWN . '"');
    }

    /**
     * The YAML front matter listeners add, or '' when there is none.
     */
    private function frontMatter(ServerRequestInterface $request, Site $site, int $pageId): string
    {
        if (null === $this->eventDispatcher) {
            return '';
        }

        $language = $request->getAttribute('language');
        $event = new MarkdownFrontMatterEvent($request, $site, $pageId, $language instanceof SiteLanguage ? $language->getLanguageId() : 0);
        $this->eventDispatcher->dispatch($event);

        return $event->render();
    }

    private function isHtmlPageResponse(ResponseInterface $response): bool
    {
        if (200 !== $response->getStatusCode()) {
            return false;
        }

        $mediaType = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]));

        return 'text/html' === $mediaType || 'application/xhtml+xml' === $mediaType;
    }

    /**
     * The same URL is answered with and without this middleware's rendition
     * depending on Accept, so caches must key on it even when the answer
     * turned out not to be Markdown — otherwise the header set of a URL
     * changes with the request, which is exactly what Vary exists to avoid.
     */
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
            if (is_int($userId) && $userId > 0) {
                return true;
            }
            if (is_array($groupIds)) {
                foreach ($groupIds as $groupId) {
                    // -1 and -2 are the anonymous / login groups; any
                    // positive group id means a logged-in user.
                    if (is_int($groupId) && $groupId > 0) {
                        return true;
                    }
                }
            }
        } catch (\Throwable) {
            // No frontend.user aspect available — treat as anonymous.
        }

        return false;
    }

    /**
     * @param array<string, mixed>             $pageData
     * @param array<int, array<string, mixed>> $contentElements
     */
    private function renderMarkdown(array $pageData, array $contentElements, Site $site): string
    {
        $title = (string) ($pageData['title'] ?? '');
        $description = (string) ($pageData['description'] ?? '');
        $websiteTitle = (string) ($site->getConfiguration()['websiteTitle'] ?? $site->getIdentifier());

        $lines = [];
        $lines[] = '# ' . $title;
        $lines[] = '';

        if ('' !== $description) {
            $lines[] = '> ' . $description;
            $lines[] = '';
        }

        $lines[] = '**Website:** ' . $websiteTitle;
        $lines[] = '**URL:** ' . rtrim((string) $site->getBase(), '/') . ($pageData['slug'] ?? '/');
        $lines[] = '';

        foreach ($contentElements as $element) {
            $header = trim((string) ($element['header'] ?? ''));
            $bodytext = trim((string) ($element['bodytext'] ?? ''));

            if ('' === $header && '' === $bodytext) {
                continue;
            }

            if ('' !== $header) {
                $lines[] = '## ' . $this->htmlToPlainText($header);
                $lines[] = '';
            }

            if ('' !== $bodytext) {
                $plainText = $this->htmlToPlainText($bodytext);

                if ('' !== $plainText) {
                    $lines[] = $plainText;
                    $lines[] = '';
                }
            }
        }

        return implode("\n", $lines);
    }

    private function htmlToPlainText(string $html): string
    {
        // Convert block elements to newlines before stripping
        $text = (string) preg_replace('/<br\s*\/?>/i', "\n", $html);
        $text = (string) preg_replace('/<\/(?:p|div|li|h[1-6])>/i', "\n", $text);
        $text = (string) preg_replace('/<(?:p|div|li|h[1-6])[^>]*>/i', '', $text);

        // Convert links to markdown format
        $text = (string) preg_replace('/<a[^>]+href=["\']([^"\']+)["\'][^>]*>([^<]+)<\/a>/i', '[$2]($1)', $text);

        // Strip remaining tags
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Clean up whitespace
        $text = (string) preg_replace('/[ \t]+/', ' ', $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getContentElements(ServerRequestInterface $request): array
    {
        $pageArguments = $request->getAttribute('routing');
        if (!$pageArguments instanceof PageArguments) {
            return [];
        }

        $pageUid = $pageArguments->getPageId();
        if (0 === $pageUid) {
            return [];
        }

        // FrontendRestrictionContainer applies the full public-facing
        // restriction stack: deleted, hidden, starttime/endtime, fe_group
        // (FrontendGroupRestriction), workspace and sys_language. Without
        // these, the Markdown dump would surface access-protected, scheduled
        // and workspace-draft content as a cacheable public response — the
        // exact failure mode the original code hit and that the sibling
        // MarkdownContentNegotiationMiddleware in structured-content already
        // gets right.
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->setRestrictions(
            new FrontendRestrictionContainer($this->context)
        );

        $result = $queryBuilder
            ->select('*')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageUid, \Doctrine\DBAL\ParameterType::INTEGER))
            )
            ->orderBy('sorting', 'ASC')
            ->executeQuery();

        return $result->fetchAllAssociative();
    }
}
