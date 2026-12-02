<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Application\Service\DistributionFeed;

use Koh\SemanticDelivery\Application\Service\DistributionFeed\DistributionFeedBuilder;
use Koh\SemanticDelivery\Domain\Model\DistributionFeedPage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The distribution feed is a contract with the system that posts: it builds
 * against exactly these field names, and it reads a post or a target that is
 * missing as "withdraw". So the shape is pinned down field by field, and so
 * is everything that decides whether a page or a target is listed at all.
 */
final class DistributionFeedBuilderTest extends TestCase
{
    private const NOW = 1764684000; // 2025-12-02T14:00:00Z

    /**
     * @param array<string, mixed> $overrides
     */
    private function page(array $overrides = []): DistributionFeedPage
    {
        $values = array_replace([
            'pageUid' => 12,
            'languageId' => 0,
            'languageCode' => 'de',
            'url' => 'https://example.org/blog/opening-hours',
            'slug' => '/blog/opening-hours',
            'title' => 'Opening hours',
            'abstract' => 'The abstract.',
            'description' => 'The description.',
            'targets' => ['google_business_profile'],
            'ownTexts' => ['tx_semanticdelivery_gbp_summary' => 'We now open on Sundays.'],
            'imageUrl' => 'https://example.org/fileadmin/teaser.jpg',
            'modified' => 1764000000,
        ], $overrides);

        return new DistributionFeedPage(...$values);
    }

    /**
     * @param list<DistributionFeedPage> $pages
     * @param array<string, mixed>       $utm
     *
     * @return array<string, mixed>
     */
    private function document(array $pages, array $utm = []): array
    {
        return (new DistributionFeedBuilder())->build('blog', 'https://example.org/', $pages, self::NOW, $utm)->document;
    }

    #[Test]
    public function theDocumentHasTheContractShape(): void
    {
        self::assertSame([
            'version' => 1,
            'generated' => '2025-12-02T14:00:00Z',
            'site' => 'https://example.org/',
            'posts' => [[
                'id' => 'blog:12:0',
                'pageUid' => 12,
                'language' => 'de',
                'url' => 'https://example.org/blog/opening-hours',
                'title' => 'Opening hours',
                'imageUrl' => 'https://example.org/fileadmin/teaser.jpg',
                'modified' => '2025-11-24T16:00:00Z',
                'targets' => [
                    'google_business_profile' => [
                        'summary' => 'We now open on Sundays.',
                        'linkUrl' => 'https://example.org/blog/opening-hours?utm_source=google&utm_medium=organic&utm_campaign=gbp-post&utm_content=blog-opening-hours',
                    ],
                ],
            ]],
        ], $this->document([$this->page()]));
    }

    #[Test]
    public function anEmptySiteHasAnEmptyPostList(): void
    {
        $feed = (new DistributionFeedBuilder())->build('blog', 'https://example.org/', [], self::NOW);

        self::assertSame([], $feed->document['posts']);
        self::assertSame(0, $feed->lastModified);
    }

    #[Test]
    public function withoutAnImageTheImageUrlIsNull(): void
    {
        self::assertNull($this->document([$this->page(['imageUrl' => null])])['posts'][0]['imageUrl']);
    }

    #[Test]
    public function withoutOwnTextTheAbstractIsTheSummary(): void
    {
        $posts = $this->document([$this->page(['ownTexts' => ['tx_semanticdelivery_gbp_summary' => '']])])['posts'];

        self::assertSame('The abstract.', $posts[0]['targets']['google_business_profile']['summary']);
    }

    #[Test]
    public function aLongTextIsCutToTheTargetsLimit(): void
    {
        $long = str_repeat('A sentence of some length goes here. ', 60);
        $posts = $this->document([$this->page(['ownTexts' => ['tx_semanticdelivery_gbp_summary' => $long]])])['posts'];

        self::assertLessThanOrEqual(1500, mb_strlen($posts[0]['targets']['google_business_profile']['summary']));
    }

    /**
     * A target the feed does not know — a key left over in the database, or
     * one added to a page by hand — is not handed on. A page with nothing
     * else ticked is not listed at all.
     */
    #[Test]
    public function unknownTargetsAreNotListed(): void
    {
        $posts = $this->document([
            $this->page(['pageUid' => 1, 'targets' => ['google_business_profile', 'myspace']]),
            $this->page(['pageUid' => 2, 'targets' => ['myspace']]),
        ])['posts'];

        self::assertCount(1, $posts);
        self::assertSame(['google_business_profile'], array_keys($posts[0]['targets']));
    }

    /**
     * Nothing to say means nothing to post: a target without any text is
     * left out rather than sent empty.
     */
    #[Test]
    public function aPageWithoutAnyTextIsNotListed(): void
    {
        $posts = $this->document([$this->page([
            'ownTexts' => ['tx_semanticdelivery_gbp_summary' => ''],
            'abstract' => '',
            'description' => ' ',
        ])])['posts'];

        self::assertSame([], $posts);
    }

    #[Test]
    public function aPageWithoutAnAbsoluteUrlIsNotListed(): void
    {
        self::assertSame([], $this->document([$this->page(['url' => '/blog/x'])])['posts']);
    }

    #[Test]
    public function theLinkKeepsItsQueryAndFragmentAndUsesTheSlug(): void
    {
        $posts = $this->document([$this->page([
            'url' => 'https://example.org/en/news/post?x=1#top',
            'slug' => '/news/Post',
            'languageId' => 1,
            'languageCode' => 'en',
        ])])['posts'];

        self::assertSame(
            'https://example.org/en/news/post?x=1&utm_source=google&utm_medium=organic&utm_campaign=gbp-post&utm_content=news-post#top',
            $posts[0]['targets']['google_business_profile']['linkUrl'],
        );
        self::assertSame('blog:12:1', $posts[0]['id']);
        self::assertSame('en', $posts[0]['language']);
    }

    /**
     * The site may change the campaign values; it may not remove them. An
     * empty value is the default, not "off".
     */
    #[Test]
    public function siteSettingsOverrideTheUtmValuesButCannotEmptyThem(): void
    {
        $posts = $this->document([$this->page()], [
            'google_business_profile' => ['utmSource' => 'gbp', 'utmMedium' => '', 'utmCampaign' => 'teasers'],
        ])['posts'];

        self::assertSame(
            'https://example.org/blog/opening-hours?utm_source=gbp&utm_medium=organic&utm_campaign=teasers&utm_content=blog-opening-hours',
            $posts[0]['targets']['google_business_profile']['linkUrl'],
        );
    }

    #[Test]
    public function postsAreSortedNewestFirstAndLastModifiedIsTheNewest(): void
    {
        $feed = (new DistributionFeedBuilder())->build('blog', 'https://example.org/', [
            $this->page(['pageUid' => 1, 'modified' => 100]),
            $this->page(['pageUid' => 2, 'modified' => 300]),
            $this->page(['pageUid' => 3, 'modified' => 200]),
        ], self::NOW);

        self::assertSame(['blog:2:0', 'blog:3:0', 'blog:1:0'], array_column($feed->document['posts'], 'id'));
        self::assertSame(300, $feed->lastModified);
    }
}
