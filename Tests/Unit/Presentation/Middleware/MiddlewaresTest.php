<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Presentation\Middleware;

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Koh\SemanticDelivery\Presentation\Middleware\MarkdownHeadersMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\Page\PageInformation;

final class MiddlewaresTest extends TestCase
{
    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $routeArguments
     */
    private static function request(array $settings = [], string $pageType = '0', array $routeArguments = [], int $doktype = 1): ServerRequestInterface
    {
        $page = new PageInformation();
        $page->setId(42);
        $page->setPageRecord(['title' => 'Hello', 'slug' => '/hello', 'doktype' => $doktype]);

        return (new ServerRequest('GET', 'https://user:pass@blog.example/hello?a=1#part'))
            ->withAttribute('site', new Site('blog', 1, [
                'base' => 'https://blog.example/',
                'settings' => ['semanticDelivery' => $settings + ['enabled' => true]],
            ]))
            ->withAttribute('routing', new PageArguments(42, $pageType, $routeArguments))
            ->withAttribute('frontend.page.information', $page);
    }

    /**
     * @param list<int> $groupIds
     */
    private static function answer(ServerRequestInterface $request, ResponseInterface $response, array $groupIds = [], int $userId = 0): ResponseInterface
    {
        $user = new FrontendUserAuthentication();
        $user->user = ['uid' => $userId];
        $context = new Context();
        $context->setAspect('frontend.user', new UserAspect($user, $groupIds));

        return (new MarkdownHeadersMiddleware($context))->process($request, new readonly class ($response) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        });
    }

    private static function html(int $status = 200): ResponseInterface
    {
        return new Response($status, ['Content-Type' => 'text/html; charset=utf-8'], '<p>Hi</p>');
    }

    private static function markdown(): ResponseInterface
    {
        return new Response(200, ['Content-Type' => 'text/markdown; charset=utf-8', 'Cache-Control' => 'public, max-age=3600', 'Vary' => 'Accept'], '# Hi');
    }

    #[Test]
    public function htmlPagesLinkToTheirMarkdownRendition(): void
    {
        $response = self::answer(self::request(), self::html());

        self::assertSame('<https://blog.example/hello?a=1>; rel="alternate"; type="text/markdown"', $response->getHeaderLine('Link'));
        self::assertSame('Accept', $response->getHeaderLine('Vary'));
        self::assertSame('<p>Hi</p>', (string) $response->getBody());
    }

    /**
     * @return iterable<string, array{ServerRequestInterface, ResponseInterface}>
     */
    public static function answersWithoutRendition(): iterable
    {
        yield 'page type' => [self::request(pageType: '1533906435'), self::html()];
        yield 'plugin detail' => [self::request(routeArguments: ['episode' => 'x']), self::html()];
        yield 'shortcut' => [self::request(doktype: 4), self::html()];
        yield 'error page' => [self::request(), self::html(404)];
        yield 'sitemap' => [self::request(), new Response(200, ['Content-Type' => 'application/xml'])];
        yield 'no page' => [self::request()->withoutAttribute('frontend.page.information'), self::html()];
    }

    #[Test]
    #[DataProvider('answersWithoutRendition')]
    public function noLinkWhereThereIsNoRendition(ServerRequestInterface $request, ResponseInterface $response): void
    {
        $answer = self::answer($request, $response);

        self::assertFalse($answer->hasHeader('Link'));
        self::assertSame('Accept', $answer->getHeaderLine('Vary'));
    }

    #[Test]
    public function nothingChangesWithoutSiteOrWhenDisabled(): void
    {
        $html = self::html();

        self::assertSame($html, self::answer(self::request()->withoutAttribute('site'), $html));
        self::assertSame($html, self::answer(self::request(['enabled' => false]), $html));
    }

    #[Test]
    public function markdownCarriesTheConfiguredContentSignal(): void
    {
        $response = self::answer(self::request(['contentSignal' => 'search=yes, ai-train=no']), self::markdown());

        self::assertSame('search=yes, ai-train=no', $response->getHeaderLine('Content-Signal'));
        self::assertSame('public, max-age=3600', $response->getHeaderLine('Cache-Control'));
        self::assertSame('Accept', $response->getHeaderLine('Vary'));
        self::assertFalse($response->hasHeader('Link'));
    }

    #[Test]
    public function noContentSignalWithoutPolicy(): void
    {
        self::assertFalse(self::answer(self::request(), self::markdown())->hasHeader('Content-Signal'));
    }

    #[Test]
    public function markdownForASignedInUserIsNeverCachedPublicly(): void
    {
        $response = self::answer(self::request(), self::markdown(), [0, -2, 5]);

        self::assertSame('private, no-store, max-age=0', $response->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function aSignedInUserWithoutGroupsCountsAsSignedIn(): void
    {
        $response = self::answer(self::request(), self::markdown(), [], 7);

        self::assertSame('private, no-store, max-age=0', $response->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function thePseudoGroupsOfAnonymousVisitorsKeepMarkdownCacheable(): void
    {
        $response = self::answer(self::request(), self::markdown(), [0, -1]);

        self::assertSame('public, max-age=3600', $response->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function theMediaTypeIsReadWhateverItsCaseAndSpacing(): void
    {
        $response = self::answer(self::request(), new Response(200, ['Content-Type' => 'Text/HTML ; charset=utf-8']));

        self::assertTrue($response->hasHeader('Link'));
    }

    #[Test]
    public function aSiteThatNeverSwitchedItOnStaysUnchanged(): void
    {
        $html = self::html();
        $site = new Site('blog', 1, ['base' => 'https://blog.example/']);

        self::assertSame($html, self::answer(self::request()->withAttribute('site', $site), $html));
    }

    #[Test]
    public function contentSignalPolicyIsNormalised(): void
    {
        self::assertSame('search=yes, ai-input=no', MarkdownHeadersMiddleware::contentSignal(' Search = YES ,ai-input=no, ai-train=maybe, foo=yes'));
        self::assertSame('', MarkdownHeadersMiddleware::contentSignal(null));
    }

    #[Test]
    public function existingVaryAcceptOrWildcardIsNotDuplicated(): void
    {
        self::assertSame('*', self::answer(self::request(), self::html()->withHeader('Vary', '*'))->getHeaderLine('Vary'));
        self::assertSame('Cookie, accept', self::answer(self::request(), self::html()->withHeader('Vary', 'Cookie, accept'))->getHeaderLine('Vary'));
    }
}
