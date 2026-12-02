<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Presentation\Middleware;

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Koh\SemanticDelivery\Application\Service\DistributionFeed\DistributionFeedBuilder;
use Koh\SemanticDelivery\Domain\Model\DistributionFeedPage;
use Koh\SemanticDelivery\Domain\Repository\DistributionFeedPageRepositoryInterface;
use Koh\SemanticDelivery\Presentation\Middleware\DistributionFeedMiddleware;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * `<site base>/distribution-feed.json` — the public list the system that
 * posts reads. It must stay off until a site switches it on, answer only on
 * its own path, and be cacheable: the consumer polls it.
 */
final class DistributionFeedMiddlewareTest extends TestCase
{
    private bool $handled = false;

    /** @var list<string> */
    private array $askedTextFields = [];

    /**
     * @param array<string, mixed> $feedSettings
     */
    private function site(bool $feedEnabled = true, array $feedSettings = [], string $base = 'https://example.org/'): Site
    {
        return new Site('blog', 1, [
            'base' => $base,
            'languages' => [['languageId' => 0, 'locale' => 'de_DE.UTF-8', 'base' => '/']],
            'settings' => ['semanticDelivery' => [
                'enabled' => true,
                'distributionFeed' => array_replace(['enabled' => $feedEnabled], $feedSettings),
            ]],
        ]);
    }

    /**
     * @param list<DistributionFeedPage> $pages
     */
    private function middleware(array $pages = [], bool $failing = false): DistributionFeedMiddleware
    {
        $repository = $this->createStub(DistributionFeedPageRepositoryInterface::class);
        $repository->method('findTargetedPages')->willReturnCallback(function (string $site, array $fields) use ($pages, $failing): array {
            $this->askedTextFields = $fields;
            if ($failing) {
                throw new \RuntimeException('database gone');
            }

            return $pages;
        });

        $context = $this->createStub(Context::class);
        $context->method('getPropertyFromAspect')->willReturn(1764684000);

        return new DistributionFeedMiddleware($repository, new DistributionFeedBuilder(), $context, new NullLogger());
    }

    private function handler(): RequestHandlerInterface
    {
        $this->handled = false;

        return new class ($this) implements RequestHandlerInterface {
            public function __construct(private readonly DistributionFeedMiddlewareTest $test) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->test->markHandled();

                return new Response(404);
            }
        };
    }

    public function markHandled(): void
    {
        $this->handled = true;
    }

    private function request(Site $site, string $path = '/distribution-feed.json', string $method = 'GET'): ServerRequestInterface
    {
        return (new ServerRequest($method, 'https://example.org' . $path))->withAttribute('site', $site);
    }

    private function page(int $uid, int $modified = 1764000000): DistributionFeedPage
    {
        return new DistributionFeedPage(
            pageUid: $uid,
            languageId: 0,
            languageCode: 'de',
            url: 'https://example.org/blog/post-' . $uid,
            slug: '/blog/post-' . $uid,
            title: 'Post ' . $uid,
            abstract: 'Abstract of post ' . $uid . '.',
            description: '',
            targets: ['google_business_profile'],
            ownTexts: ['tx_semanticdelivery_gbp_summary' => ''],
            imageUrl: null,
            modified: $modified,
        );
    }

    #[Test]
    public function theFeedIsServedAsCacheableJson(): void
    {
        $response = $this->middleware([$this->page(1)])->process($this->request($this->site()), $this->handler());

        self::assertFalse($this->handled);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('public, max-age=300', $response->getHeaderLine('Cache-Control'));
        self::assertSame('Mon, 24 Nov 2025 16:00:00 GMT', $response->getHeaderLine('Last-Modified'));
        self::assertMatchesRegularExpression('/^"[0-9a-f]{40}"$/', $response->getHeaderLine('ETag'));

        $document = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $document['version']);
        self::assertSame('https://example.org/', $document['site']);
        self::assertSame('blog:1:0', $document['posts'][0]['id']);
        self::assertSame('Abstract of post 1.', $document['posts'][0]['targets']['google_business_profile']['summary']);
        self::assertStringContainsString(
            'utm_source=google&utm_medium=organic&utm_campaign=gbp-post&utm_content=blog-post-1',
            $document['posts'][0]['targets']['google_business_profile']['linkUrl'],
        );
        self::assertSame(['tx_semanticdelivery_gbp_summary'], $this->askedTextFields);
    }

    /**
     * Off is the default. A site that never switched it on must not expose
     * which pages its editors handed to which platform.
     */
    #[Test]
    public function aDisabledFeedIsLeftToTheRegularPipeline(): void
    {
        $response = $this->middleware([$this->page(1)])->process($this->request($this->site(feedEnabled: false)), $this->handler());

        self::assertTrue($this->handled);
        self::assertSame(404, $response->getStatusCode());
    }

    #[Test]
    public function otherPathsAreLeftAlone(): void
    {
        foreach (['/', '/en/distribution-feed.json', '/distribution-feed.json/x', '/blog/distribution-feed.json'] as $path) {
            $this->middleware()->process($this->request($this->site(), $path), $this->handler());
            self::assertTrue($this->handled, $path);
        }
    }

    #[Test]
    public function theFeedLivesAtTheSiteBaseEvenBelowARootPath(): void
    {
        $site = $this->site(base: 'https://example.org/shop/');

        $this->middleware()->process($this->request($site, '/distribution-feed.json'), $this->handler());
        self::assertTrue($this->handled, 'not at the host root');

        $response = $this->middleware()->process($this->request($site, '/shop/distribution-feed.json'), $this->handler());
        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function aRequestWithoutSiteIsLeftAlone(): void
    {
        $this->middleware()->process(new ServerRequest('GET', 'https://example.org/distribution-feed.json'), $this->handler());

        self::assertTrue($this->handled);
    }

    #[Test]
    public function anUnchangedFeedAnswers304(): void
    {
        $first = $this->middleware([$this->page(1)])->process($this->request($this->site()), $this->handler());

        $second = $this->middleware([$this->page(1)])->process(
            $this->request($this->site())->withHeader('If-None-Match', $first->getHeaderLine('ETag')),
            $this->handler(),
        );

        self::assertSame(304, $second->getStatusCode());
        self::assertSame('', (string) $second->getBody());
    }

    #[Test]
    public function theEtagFollowsThePostsNotTheGenerationTime(): void
    {
        $a = $this->middleware([$this->page(1)])->process($this->request($this->site()), $this->handler());
        $b = $this->middleware([$this->page(1, 1764000500)])->process($this->request($this->site()), $this->handler());

        self::assertNotSame($a->getHeaderLine('ETag'), $b->getHeaderLine('ETag'));
    }

    #[Test]
    public function onlyReadingMethodsAreAnswered(): void
    {
        $response = $this->middleware()->process($this->request($this->site(), method: 'POST'), $this->handler());

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET, HEAD', $response->getHeaderLine('Allow'));
    }

    #[Test]
    public function aBrokenDatabaseIsAnUnavailableFeedNotAnEmptyOne(): void
    {
        // An empty list would read as "withdraw everything" to the consumer.
        $response = $this->middleware(failing: true)->process($this->request($this->site()), $this->handler());

        self::assertSame(503, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
    }

    #[Test]
    public function siteSettingsChangeTheCampaignValues(): void
    {
        $site = $this->site(feedSettings: ['targets' => ['google_business_profile' => ['utmSource' => 'gbp', 'utmMedium' => '', 'utmCampaign' => 'teasers']]]);

        $response = $this->middleware([$this->page(1)])->process($this->request($site), $this->handler());
        $document = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        self::assertStringContainsString(
            'utm_source=gbp&utm_medium=organic&utm_campaign=teasers',
            $document['posts'][0]['targets']['google_business_profile']['linkUrl'],
        );
    }
}
