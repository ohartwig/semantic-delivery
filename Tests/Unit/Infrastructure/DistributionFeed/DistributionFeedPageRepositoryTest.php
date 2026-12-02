<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Infrastructure\DistributionFeed;

use Doctrine\DBAL\Result;
use GuzzleHttp\Psr7\Uri;
use Koh\SemanticDelivery\Domain\Model\DistributionFeedPage;
use Koh\SemanticDelivery\Infrastructure\DistributionFeed\DistributionFeedPageRepository;
use Koh\SemanticDelivery\Tests\Unit\Support\InertTcaSchemaFactory;
use Koh\StructuredContent\Domain\Contract\PageTreeRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\QueryRestrictionContainerInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The feed is public, so "visible" means visible to an anonymous visitor —
 * whoever happens to be logged in when it is requested must not widen it.
 * A page an editor ticked but that a visitor cannot see is not listed: the
 * consumer would post a link to a page that answers 404 or a login form.
 */
final class DistributionFeedPageRepositoryTest extends TestCase
{
    private const NOW = 1764684000;

    protected function setUp(): void
    {
        GeneralUtility::setSingletonInstance(TcaSchemaFactory::class, new InertTcaSchemaFactory());
    }

    protected function tearDown(): void
    {
        GeneralUtility::resetSingletonInstances([]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function visibility(): iterable
    {
        yield 'plain page' => [[], true];
        yield 'hidden' => [['hidden' => 1], false];
        yield 'released in the past' => [['starttime' => self::NOW - 10], true];
        yield 'not released yet' => [['starttime' => self::NOW + 10], false];
        yield 'expires later' => [['endtime' => self::NOW + 10], true];
        yield 'expired' => [['endtime' => self::NOW], false];
        yield 'for everyone' => [['fe_group' => '0'], true];
        yield 'hide at login' => [['fe_group' => '-1'], true];
        yield 'show at any login' => [['fe_group' => '-2'], false];
        yield 'one frontend group' => [['fe_group' => '3'], false];
        yield 'a group or hide at login' => [['fe_group' => '3,-1'], true];
    }

    /**
     * @param array<string, mixed> $row
     */
    #[Test]
    #[DataProvider('visibility')]
    public function visibilityIsJudgedForAnAnonymousVisitor(array $row, bool $visible): void
    {
        self::assertSame($visible, DistributionFeedPageRepository::isVisibleToAnonymous(
            array_replace(['hidden' => 0, 'starttime' => 0, 'endtime' => 0, 'fe_group' => ''], $row),
            self::NOW,
        ));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function row(int $uid, array $overrides = []): array
    {
        return array_replace([
            'uid' => $uid,
            'pid' => 1,
            'sys_language_uid' => 0,
            'l10n_parent' => 0,
            'doktype' => 1,
            'title' => 'Page ' . $uid,
            'slug' => '/page-' . $uid,
            'abstract' => 'Abstract ' . $uid,
            'description' => '',
            'hidden' => 0,
            'starttime' => 0,
            'endtime' => 0,
            'fe_group' => '',
            'tstamp' => 1000 + $uid,
            'SYS_LASTCHANGED' => 0,
            'tx_semanticdelivery_targets' => 'google_business_profile',
            'tx_semanticdelivery_gbp_summary' => 'Own text ' . $uid,
        ], $overrides);
    }

    /**
     * @param list<array<string, mixed>> $tickedRows
     * @param list<array<string, mixed>> $defaultRows
     * @param list<int>                  $unreachable
     *
     * @return list<DistributionFeedPage>
     */
    private function find(array $tickedRows, array $defaultRows = [], array $unreachable = [], int|false $imageReference = false): array
    {
        $pageQueries = [$tickedRows, $defaultRows];
        $pool = $this->createStub(ConnectionPool::class);
        $pool->method('getQueryBuilderForTable')->willReturnCallback(
            function (string $table) use (&$pageQueries, $imageReference): QueryBuilder {
                if ('pages' === $table) {
                    return $this->queryBuilder(array_shift($pageQueries) ?? [], false);
                }

                return $this->queryBuilder([], $imageReference);
            },
        );

        $router = $this->createStub(RouterInterface::class);
        $router->method('generateUri')->willReturnCallback(
            static fn(int $uid, array $parameters): Uri => new Uri('https://example.org' . (1 === $parameters['_language'] ? '/en' : '') . '/page-' . $uid),
        );

        $site = $this->createStub(Site::class);
        $site->method('getLanguages')->willReturn([
            0 => new SiteLanguage(0, 'de_DE.UTF-8', new Uri('https://example.org/'), []),
            1 => new SiteLanguage(1, 'en_GB.UTF-8', new Uri('https://example.org/en/'), []),
        ]);
        $site->method('getRootPageId')->willReturn(1);
        $site->method('getRouter')->willReturn($router);
        $site->method('getBase')->willReturn(new Uri('https://example.org/'));

        $siteFinder = $this->createStub(SiteFinder::class);
        $siteFinder->method('getSiteByIdentifier')->willReturn($site);

        $pageTree = $this->createStub(PageTreeRepositoryInterface::class);
        $pageTree->method('isPubliclyReachable')->willReturnCallback(static fn(int $uid): bool => !\in_array($uid, $unreachable, true));

        $context = $this->createStub(Context::class);
        $context->method('getPropertyFromAspect')->willReturn(self::NOW);

        $reference = $this->createStub(FileReference::class);
        $reference->method('getPublicUrl')->willReturn('/fileadmin/teaser.jpg');
        $resources = $this->createStub(ResourceFactory::class);
        $resources->method('getFileReferenceObject')->willReturn($reference);

        return (new DistributionFeedPageRepository($pool, $siteFinder, $pageTree, $context, $resources, new NullLogger()))
            ->findTargetedPages('blog', ['tx_semanticdelivery_gbp_summary']);
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function queryBuilder(array $rows, int|false $one): QueryBuilder
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchAllAssociative')->willReturn($rows);
        $result->method('fetchOne')->willReturn($one);

        $restrictions = $this->createStub(QueryRestrictionContainerInterface::class);
        $restrictions->method('removeAll')->willReturnSelf();
        $restrictions->method('add')->willReturnSelf();

        $qb = $this->createStub(QueryBuilder::class);
        foreach (['select', 'from', 'where', 'orderBy', 'setMaxResults'] as $method) {
            $qb->method($method)->willReturnSelf();
        }
        $qb->method('expr')->willReturn($this->createStub(ExpressionBuilder::class));
        $qb->method('createNamedParameter')->willReturn(':param');
        $qb->method('getRestrictions')->willReturn($restrictions);
        $qb->method('executeQuery')->willReturn($result);

        return $qb;
    }

    #[Test]
    public function aTickedVisiblePageIsFoundWithEverythingTheFeedNeeds(): void
    {
        $pages = $this->find([self::row(12)], imageReference: 7);

        self::assertCount(1, $pages);
        $page = $pages[0];
        self::assertSame(12, $page->pageUid);
        self::assertSame(0, $page->languageId);
        self::assertSame('de', $page->languageCode);
        self::assertSame('https://example.org/page-12', $page->url);
        self::assertSame('/page-12', $page->slug);
        self::assertSame(['google_business_profile'], $page->targets);
        self::assertSame(['tx_semanticdelivery_gbp_summary' => 'Own text 12'], $page->ownTexts);
        self::assertSame('https://example.org/fileadmin/teaser.jpg', $page->imageUrl);
        self::assertSame(1012, $page->modified);
    }

    #[Test]
    public function withoutAnImageTheImageUrlIsNull(): void
    {
        self::assertNull($this->find([self::row(12)])[0]->imageUrl);
    }

    #[Test]
    public function hiddenAndGroupRestrictedPagesAreLeftOut(): void
    {
        $pages = $this->find([
            self::row(10, ['hidden' => 1]),
            self::row(11, ['fe_group' => '4']),
            self::row(12),
            self::row(13, ['endtime' => self::NOW - 1]),
        ]);

        self::assertSame([12], array_map(static fn(DistributionFeedPage $p): int => $p->pageUid, $pages));
    }

    /**
     * A page that is fine itself but sits below an ancestor that hides its
     * subpages is not reachable either.
     */
    #[Test]
    public function pagesBelowARestrictingAncestorOrOutsideTheSiteAreLeftOut(): void
    {
        $pages = $this->find([self::row(12), self::row(13)], unreachable: [13]);

        self::assertSame([12], array_map(static fn(DistributionFeedPage $p): int => $p->pageUid, $pages));
    }

    #[Test]
    public function excludedDoktypesAreLeftOut(): void
    {
        self::assertSame([], $this->find([self::row(12, ['doktype' => 254]), self::row(13, ['doktype' => 4])]));
    }

    /**
     * A translation is listed in its own language with its own ticks and
     * texts, under the default-language uid — but only while the
     * default-language page is visible too.
     */
    #[Test]
    public function aTranslationIsListedInItsLanguageWhileItsDefaultPageIsVisible(): void
    {
        $translation = self::row(112, [
            'sys_language_uid' => 1,
            'l10n_parent' => 12,
            'slug' => '/page-12-en',
            'tx_semanticdelivery_gbp_summary' => 'English text',
            'tstamp' => 5000,
        ]);

        $pages = $this->find([$translation], [self::row(12, ['tstamp' => 6000])]);

        self::assertCount(1, $pages);
        self::assertSame(12, $pages[0]->pageUid);
        self::assertSame(1, $pages[0]->languageId);
        self::assertSame('en', $pages[0]->languageCode);
        self::assertSame('https://example.org/en/page-12', $pages[0]->url);
        self::assertSame(['tx_semanticdelivery_gbp_summary' => 'English text'], $pages[0]->ownTexts);
        self::assertSame(6000, $pages[0]->modified, 'the default page changing changes the translation too');

        self::assertSame([], $this->find([$translation], [self::row(12, ['hidden' => 1])]));
        self::assertSame([], $this->find([$translation], []));
    }

    #[Test]
    public function aLanguageTheSiteDoesNotServeIsLeftOut(): void
    {
        self::assertSame([], $this->find([self::row(212, ['sys_language_uid' => 2, 'l10n_parent' => 12])], [self::row(12)]));
    }
}
