<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Application\Service\DistributionFeed;

use Koh\SemanticDelivery\Application\Service\DistributionFeed\UtmLinkBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * UTM tagging is what lets the analytics tell a visit from a post on a
 * distribution target apart from any other visit. A link that leaves without its parameters
 * is invisible there, and nobody notices until the numbers are wanted — so the
 * builder refuses to produce one.
 *
 * The other half is not breaking the link it tags: an existing query string
 * keeps its parameters and their encoding, a fragment stays at the end.
 */
final class UtmLinkBuilderTest extends TestCase
{
    private function tag(string $url, string $content = 'blog-post'): string
    {
        return (new UtmLinkBuilder())->tag($url, 'google', 'organic', 'gbp-post', $content);
    }

    #[Test]
    public function aPlainLinkGetsAllFourParameters(): void
    {
        self::assertSame(
            'https://example.org/blog/post?utm_source=google&utm_medium=organic&utm_campaign=gbp-post&utm_content=blog-post',
            $this->tag('https://example.org/blog/post'),
        );
    }

    #[Test]
    public function anExistingQueryStringIsKeptAsItWas(): void
    {
        self::assertSame(
            'https://example.org/search?q=a%20b&page=2&utm_source=google&utm_medium=organic&utm_campaign=gbp-post&utm_content=blog-post',
            $this->tag('https://example.org/search?q=a%20b&page=2'),
        );
    }

    /**
     * Browsers drop everything after `#` before sending the request — a
     * parameter appended after the fragment never reaches the server.
     */
    #[Test]
    public function theFragmentStaysAtTheEnd(): void
    {
        self::assertSame(
            'https://example.org/blog/post?x=1&utm_source=google&utm_medium=organic&utm_campaign=gbp-post&utm_content=blog-post#comments',
            $this->tag('https://example.org/blog/post?x=1#comments'),
        );
        self::assertSame(
            'https://example.org/blog/post?utm_source=google&utm_medium=organic&utm_campaign=gbp-post&utm_content=blog-post#top',
            $this->tag('https://example.org/blog/post#top'),
        );
    }

    /**
     * A link that already carries UTM parameters — copied from a newsletter,
     * say — must not end up with two `utm_source` values; analytics tools pick
     * one of them, not necessarily ours.
     */
    #[Test]
    public function existingUtmParametersAreReplaced(): void
    {
        self::assertSame(
            'https://example.org/p?ref=x&utm_source=google&utm_medium=organic&utm_campaign=gbp-post&utm_content=blog-post',
            $this->tag('https://example.org/p?utm_source=newsletter&ref=x&UTM_Medium=email'),
        );
    }

    #[Test]
    public function valuesAreEncoded(): void
    {
        $url = (new UtmLinkBuilder())->tag('https://example.org/', 'google', 'organic', 'spring sale&more', 'home');

        self::assertStringContainsString('utm_campaign=spring%20sale%26more', $url);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function emptyParameters(): iterable
    {
        yield 'source' => ['', 'organic', 'gbp-post', 'x'];
        yield 'medium' => ['google', ' ', 'gbp-post', 'x'];
        yield 'campaign' => ['google', 'organic', '', 'x'];
        yield 'content' => ['google', 'organic', 'gbp-post', ''];
    }

    /**
     * There is no switch to turn tagging off, and an empty value is not a
     * back door to one.
     */
    #[Test]
    #[DataProvider('emptyParameters')]
    public function anEmptyParameterIsRefused(string $source, string $medium, string $campaign, string $content): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new UtmLinkBuilder())->tag('https://example.org/', $source, $medium, $campaign, $content);
    }

    #[Test]
    public function onlyAbsoluteHttpLinksAreTagged(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->tag('/blog/post');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function slugs(): iterable
    {
        yield 'nested path' => ['/blog/my-first-post', 'blog-my-first-post'];
        yield 'umlauts' => ['/über-uns/Größe', 'ueber-uns-groesse'];
        yield 'accents' => ['/café-crème', 'cafe-creme'];
        yield 'percent-encoded' => ['/blog/%C3%BCber', 'blog-ueber'];
        yield 'punctuation and spaces' => ['/Blog/  Hello, World!/', 'blog-hello-world'];
        yield 'site root' => ['/', UtmLinkBuilder::ROOT_CONTENT];
        yield 'empty' => ['', UtmLinkBuilder::ROOT_CONTENT];
    }

    #[Test]
    #[DataProvider('slugs')]
    public function aSlugBecomesAPlainContentValue(string $slug, string $expected): void
    {
        self::assertSame($expected, (new UtmLinkBuilder())->contentFromSlug($slug));
    }

    #[Test]
    public function aVeryLongSlugIsCapped(): void
    {
        $value = (new UtmLinkBuilder())->contentFromSlug('/' . str_repeat('word-', 60));

        self::assertLessThanOrEqual(100, \strlen($value));
        self::assertStringEndsNotWith('-', $value);
    }
}
