<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Presentation\Middleware;

use Koh\SemanticDelivery\Application\Configuration\DistributionTargets;
use Koh\SemanticDelivery\Application\Service\DistributionFeed\DistributionFeedBuilder;
use Koh\SemanticDelivery\Domain\Repository\DistributionFeedPageRepositoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Answers `GET <site base>/distribution-feed.json` with the pages editors
 * handed to a distribution target (see DistributionFeedBuilder for the
 * contract). The system that posts — and holds every platform credential —
 * reads it; TYPO3 posts nothing itself.
 *
 * Off unless the site sets `semanticDelivery.distributionFeed.enabled`.
 * Runs before the page resolver, like the llms.txt, so the path never has to
 * exist as a page.
 */
final readonly class DistributionFeedMiddleware implements MiddlewareInterface
{
    public const FILE = 'distribution-feed.json';

    public function __construct(
        private DistributionFeedPageRepositoryInterface $pageRepository,
        private DistributionFeedBuilder $feedBuilder,
        private Context $context,
        private LoggerInterface $logger,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || !self::isFeedPath($request->getUri()->getPath(), $site)) {
            return $handler->handle($request);
        }

        $settings = $site->getSettings();
        if (!(bool) $settings->get('semanticDelivery.enabled') || !(bool) $settings->get('semanticDelivery.distributionFeed.enabled')) {
            return $handler->handle($request);
        }

        if (!\in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return new Response(null, 405, ['Allow' => 'GET, HEAD']);
        }

        try {
            $pages = $this->pageRepository->findTargetedPages($site->getIdentifier(), DistributionTargets::textFields());
        } catch (\Throwable $e) {
            $this->logger->error('Distribution feed could not be built', ['site' => $site->getIdentifier(), 'exception' => $e]);

            return new Response(null, 503, ['Retry-After' => '300']);
        }

        $utmOverrides = [];
        foreach (array_keys(DistributionTargets::all()) as $key) {
            foreach (['utmSource', 'utmMedium', 'utmCampaign'] as $name) {
                $utmOverrides[$key][$name] = $settings->get('semanticDelivery.distributionFeed.targets.' . $key . '.' . $name);
            }
        }

        $feed = $this->feedBuilder->build(
            $site->getIdentifier(),
            (string) $site->getBase(),
            $pages,
            (int) $this->context->getPropertyFromAspect('date', 'timestamp', time()),
            $utmOverrides,
        );

        // The posts alone decide the ETag: `generated` changes on every
        // request and would make every copy look new.
        $etag = '"' . sha1(json_encode($feed->document['posts'], JSON_THROW_ON_ERROR)) . '"';
        $headers = [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'public, max-age=300',
            'ETag' => $etag,
            'X-Robots-Tag' => 'noindex',
        ];
        if ($feed->lastModified > 0) {
            $headers['Last-Modified'] = gmdate('D, d M Y H:i:s', $feed->lastModified) . ' GMT';
        }

        if (\in_array($etag, array_map('trim', explode(',', $request->getHeaderLine('If-None-Match'))), true)) {
            return new Response(null, 304, $headers);
        }

        $body = new Stream('php://temp', 'rw');
        if ('HEAD' !== $request->getMethod()) {
            $body->write(json_encode($feed->document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $body->rewind();
        }

        return new Response($body, 200, $headers);
    }

    /**
     * The feed lives at the site base, not under a language prefix: one feed
     * lists every language.
     */
    public static function isFeedPath(string $path, Site $site): bool
    {
        return $path === rtrim($site->getBase()->getPath(), '/') . '/' . self::FILE;
    }
}
