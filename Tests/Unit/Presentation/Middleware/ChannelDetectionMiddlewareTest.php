<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Presentation\Middleware;

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Koh\SemanticDelivery\Presentation\Middleware\ChannelDetectionMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

final class ChannelDetectionMiddlewareTest extends TestCase
{
    private ?ServerRequestInterface $handled = null;

    private function site(bool $enabled = true): Site
    {
        return new Site('blog', 1, ['base' => 'https://blog.example/', 'settings' => ['semanticDelivery' => ['enabled' => $enabled]]]);
    }

    private function handler(ResponseInterface $response): RequestHandlerInterface
    {
        $this->handled = null;
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturnCallback(function (ServerRequestInterface $request) use ($response): ResponseInterface {
            $this->handled = $request;

            return $response;
        });

        return $handler;
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>, string|null}>
     */
    public static function channelRequests(): iterable
    {
        yield 'header wins' => [['X-Semantic-Channel' => 'voice', 'Accept' => 'application/json'], ['_channel' => 'website'], 'voice'];
        yield 'invalid header falls through to query' => [['X-Semantic-Channel' => 'bogus'], ['_channel' => 'social-media'], 'social-media'];
        yield 'query parameter' => [[], ['_channel' => 'ai-agent'], 'ai-agent'];
        yield 'invalid query falls through to accept' => [['Accept' => 'application/ld+json'], ['_channel' => 'nope'], 'ai-agent'];
        yield 'array query is ignored' => [[], ['_channel' => ['voice']], 'website'];
        yield 'accept json' => [['Accept' => 'text/html, application/json'], [], 'ai-agent'];
        yield 'accept ssml' => [['Accept' => 'application/ssml+xml'], [], 'voice'];
        yield 'default' => [['Accept' => 'text/html'], [], 'website'];
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $query
     */
    #[Test]
    #[DataProvider('channelRequests')]
    public function detectsChannel(array $headers, array $query, ?string $expected): void
    {
        $request = (new ServerRequest('GET', 'https://blog.example/'))
            ->withQueryParams($query)
            ->withAttribute('site', $this->site());
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        (new ChannelDetectionMiddleware())->process($request, $this->handler(new Response()));

        self::assertSame($expected, $this->handled?->getAttribute('semantic-delivery.channel'));
    }

    #[Test]
    public function channelDetectionIsSkippedWithoutSiteOrWhenDisabled(): void
    {
        $middleware = new ChannelDetectionMiddleware();
        $base = (new ServerRequest('GET', 'https://blog.example/'))->withHeader('X-Semantic-Channel', 'voice');

        $middleware->process($base, $this->handler(new Response()));
        self::assertNull($this->handled?->getAttribute('semantic-delivery.channel'));

        $middleware->process($base->withAttribute('site', $this->site(false)), $this->handler(new Response()));
        self::assertNull($this->handled?->getAttribute('semantic-delivery.channel'));
    }
}
