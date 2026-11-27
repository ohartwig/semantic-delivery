<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Infrastructure\Digest;

use Doctrine\DBAL\ArrayParameterType;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestItem;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestWindow;
use Koh\SemanticDelivery\Domain\Repository\DigestItemRepositoryInterface;
use Koh\StructuredContent\Domain\Contract\PageTreeRepositoryInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The pages a digest lists.
 *
 * What counts as published is what koh/structured-content publishes in the
 * llms.txt: PageTreeRepositoryInterface::loadVisiblePages() — frontend
 * restrictions on the page, every ancestor checked for inherited access
 * restrictions, standard doktypes, not hidden from the menu. Of those, a
 * digest takes the posts: leaf pages (a page with visible pages below it is
 * an index, as in the llms.txt post lists), no shortcuts, not the root.
 * Another language only lists pages translated into it.
 *
 * The date of a page is the one the site shows for a post: `lastUpdated`
 * when set, otherwise `crdate`, and never earlier than `starttime` — a post
 * written ahead and released by starttime counts in the week it appeared.
 *
 * The categories of a page are the ones of its default-language record
 * (`pages.categories`, in sys_category_record_mm): a topic is the same in
 * every language, and a translation whose own relations drifted must not
 * move a post into another edition.
 */
final readonly class PublishedPagesDigestRepository implements DigestItemRepositoryInterface
{
    private const array POST_DOKTYPES = [1, 2];

    public function __construct(
        private PageTreeRepositoryInterface $pageTree,
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
        private LoggerInterface $logger,
    ) {}

    public function findPublished(string $siteIdentifier, int $languageId, DigestWindow $window, array $parentPageIds, int $limit, array $categoryUids = []): array
    {
        $site = $this->siteFinder->getSiteByIdentifier($siteIdentifier);
        $rootPageId = $site->getRootPageId();

        $pages = $this->pageTree->loadVisiblePages($rootPageId, $languageId);
        $pidMap = $this->pageTree->loadPidMap();

        $hasVisibleChild = [];
        foreach ($pages as $page) {
            $hasVisibleChild[(int) $page['pid']] = true;
        }

        $candidates = [];
        foreach ($pages as $page) {
            $uid = (int) $page['uid'];
            if ($uid === $rootPageId
                || isset($hasVisibleChild[$uid])
                || !\in_array((int) ($page['doktype'] ?? 0), self::POST_DOKTYPES, true)
                || ($languageId > 0 && !isset($page['_translatedUid']))
                || ([] !== $parentPageIds && !self::isBelowAny($uid, $parentPageIds, $pidMap))
            ) {
                continue;
            }
            $candidates[$uid] = $page;
        }
        if ([] === $candidates) {
            return [];
        }

        // The dates of the record the reader sees: the translation's own
        // for another language.
        $recordUids = [];
        foreach ($candidates as $uid => $page) {
            $recordUids[$uid] = $languageId > 0 ? (int) $page['_translatedUid'] : $uid;
        }
        $dates = $this->loadDates(array_values($recordUids));

        $published = [];
        foreach (array_keys($candidates) as $uid) {
            $publishedAt = $dates[$recordUids[$uid]] ?? 0;
            if ($window->contains($publishedAt)) {
                $published[$uid] = $publishedAt;
            }
        }
        if ([] !== $categoryUids) {
            $published = array_intersect_key($published, $this->loadCategorised(array_keys($published), $categoryUids));
        }

        $items = [];
        $router = $site->getRouter();
        foreach ($published as $uid => $publishedAt) {
            $page = $candidates[$uid];
            try {
                $url = (string) $router->generateUri($uid, ['_language' => $languageId], '', RouterInterface::ABSOLUTE_URL);
            } catch (\Throwable $e) {
                $this->logger->warning('Digest: no URL for page, left out', ['page' => $uid, 'language' => $languageId, 'exception' => $e]);
                continue;
            }
            $description = trim((string) ($page['description'] ?? ''));
            $items[] = new DigestItem(
                pageUid: $uid,
                title: trim((string) ($page['title'] ?? '')),
                teaser: '' !== $description ? $description : trim((string) ($page['abstract'] ?? '')),
                url: $url,
                publishedAt: $publishedAt,
            );
        }

        // Newest first; usort is stable, so equal dates keep the tree order.
        usort($items, static fn(DigestItem $a, DigestItem $b): int => $b->publishedAt <=> $a->publishedAt);

        return \array_slice($items, 0, max(1, $limit));
    }

    /**
     * @param list<int> $uids
     *
     * @return array<int, int> uid => publication timestamp
     */
    private function loadDates(array $uids): array
    {
        $qb = $this->connectionPool->getQueryBuilderForTable('pages');
        // Visibility is decided already; this only reads the dates.
        $qb->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $rows = $qb
            ->select('uid', 'crdate', 'lastUpdated', 'starttime')
            ->from('pages')
            ->where($qb->expr()->in('uid', $qb->createNamedParameter($uids, ArrayParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAllAssociative();

        $dates = [];
        foreach ($rows as $row) {
            $lastUpdated = (int) ($row['lastUpdated'] ?? 0);
            $shown = $lastUpdated > 0 ? $lastUpdated : (int) ($row['crdate'] ?? 0);
            $dates[(int) $row['uid']] = max($shown, (int) ($row['starttime'] ?? 0));
        }

        return $dates;
    }

    /**
     * Which of the pages carry at least one of the categories.
     *
     * @param list<int> $pageUids     default-language uids
     * @param list<int> $categoryUids
     *
     * @return array<int, true> page uid => true
     */
    private function loadCategorised(array $pageUids, array $categoryUids): array
    {
        $categorised = [];
        // In chunks: the placeholders of one statement are limited, and
        // SQLite's limit is far lower than MariaDB's.
        foreach (array_chunk($pageUids, 500) as $chunk) {
            $qb = $this->connectionPool->getQueryBuilderForTable('sys_category_record_mm');
            $rows = $qb
                ->select('uid_foreign')
                ->from('sys_category_record_mm')
                ->where(
                    $qb->expr()->in('uid_local', $qb->createNamedParameter($categoryUids, ArrayParameterType::INTEGER)),
                    $qb->expr()->in('uid_foreign', $qb->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                    $qb->expr()->eq('tablenames', $qb->createNamedParameter('pages')),
                    $qb->expr()->eq('fieldname', $qb->createNamedParameter('categories')),
                )
                ->executeQuery()
                ->fetchFirstColumn();
            foreach ($rows as $pageUid) {
                $categorised[(int) $pageUid] = true;
            }
        }

        return $categorised;
    }

    /**
     * @param list<int>       $parents
     * @param array<int, int> $pidMap
     */
    private static function isBelowAny(int $uid, array $parents, array $pidMap): bool
    {
        $current = $pidMap[$uid] ?? 0;
        $depth = 20;
        while ($depth-- > 0 && $current > 0) {
            if (\in_array($current, $parents, true)) {
                return true;
            }
            $current = $pidMap[$current] ?? 0;
        }

        return false;
    }
}
