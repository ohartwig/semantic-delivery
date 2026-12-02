<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Infrastructure\DistributionFeed;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Koh\SemanticDelivery\Domain\Model\DistributionFeedPage;
use Koh\SemanticDelivery\Domain\Repository\DistributionFeedPageRepositoryInterface;
use Koh\StructuredContent\Domain\Contract\PageTreeRepositoryInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The ticked pages of a site as an anonymous visitor sees them.
 *
 * The visibility check is done here, explicitly for an anonymous visitor,
 * rather than through the FrontendRestrictionContainer: the feed is public,
 * and the container would apply the groups of whoever happens to be logged in
 * when the feed is requested. Ancestors that restrict their subpages
 * (`extendToSubpages`) are checked by koh/structured-content's
 * isPubliclyReachable(), the check the llms.txt relies on.
 */
final readonly class DistributionFeedPageRepository implements DistributionFeedPageRepositoryInterface
{
    /** Link, shortcut, backend section, mount point, spacer, folder, recycler. */
    private const array EXCLUDED_DOKTYPES = [3, 4, 6, 7, 199, 254, 255];

    /** Teaser image: the page's media first, then its social-media image. */
    private const array IMAGE_FIELDS = ['media', 'og_image'];

    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
        private PageTreeRepositoryInterface $pageTree,
        private Context $context,
        private ResourceFactory $resourceFactory,
        private LoggerInterface $logger,
    ) {}

    public function findTargetedPages(string $siteIdentifier, array $textFields): array
    {
        $site = $this->siteFinder->getSiteByIdentifier($siteIdentifier);
        $now = (int) $this->context->getPropertyFromAspect('date', 'timestamp', time());

        $rows = $this->loadTickedRows($textFields);
        if ([] === $rows) {
            return [];
        }

        $languages = $site->getLanguages();
        $defaultRows = $this->loadDefaultRows($rows);

        $pages = [];
        $reachable = [];
        foreach ($rows as $row) {
            $languageId = (int) $row['sys_language_uid'];
            $language = $languages[$languageId] ?? null;
            if (!$language instanceof SiteLanguage) {
                continue;
            }

            $defaultUid = 0 === $languageId ? (int) $row['uid'] : (int) $row['l10n_parent'];
            $defaultRow = 0 === $languageId ? $row : ($defaultRows[$defaultUid] ?? null);
            if (null === $defaultRow
                || !self::isVisibleToAnonymous($row, $now)
                || !self::isVisibleToAnonymous($defaultRow, $now)
                || \in_array((int) $defaultRow['doktype'], self::EXCLUDED_DOKTYPES, true)
            ) {
                continue;
            }

            $reachable[$defaultUid] ??= $this->pageTree->isPubliclyReachable($defaultUid, $site->getRootPageId());
            if (!$reachable[$defaultUid]) {
                continue;
            }

            $page = $this->toPage($site, $language, $row, $defaultRow, $textFields);
            if (null !== $page) {
                $pages[] = $page;
            }
        }

        return $pages;
    }

    /**
     * A record an anonymous visitor may see: not hidden, released, not
     * expired, and no frontend group other than "everyone" (0) or "hide at
     * login" (-1).
     *
     * @param array<string, mixed> $row
     */
    public static function isVisibleToAnonymous(array $row, int $now): bool
    {
        if (0 !== (int) ($row['hidden'] ?? 0)) {
            return false;
        }

        $starttime = (int) ($row['starttime'] ?? 0);
        if ($starttime > 0 && $starttime > $now) {
            return false;
        }

        $endtime = (int) ($row['endtime'] ?? 0);
        if ($endtime > 0 && $endtime <= $now) {
            return false;
        }

        $groups = array_filter(
            array_map('trim', explode(',', (string) ($row['fe_group'] ?? ''))),
            static fn(string $group): bool => '' !== $group,
        );

        return [] === $groups || [] !== array_intersect($groups, ['0', '-1']);
    }

    /**
     * Rows in any language with at least one target ticked. Visibility is
     * decided in PHP, see isVisibleToAnonymous().
     *
     * @param list<string> $textFields
     *
     * @return list<array<string, mixed>>
     */
    private function loadTickedRows(array $textFields): array
    {
        $qb = $this->connectionPool->getQueryBuilderForTable('pages');
        $qb->getRestrictions()->removeAll()->add(new DeletedRestriction())->add(new WorkspaceRestriction(0));

        return $qb
            ->select(
                'uid',
                'pid',
                'sys_language_uid',
                'l10n_parent',
                'doktype',
                'title',
                'slug',
                'abstract',
                'description',
                'hidden',
                'starttime',
                'endtime',
                'fe_group',
                'tstamp',
                'SYS_LASTCHANGED',
                'tx_semanticdelivery_targets',
                ...$textFields,
            )
            ->from('pages')
            ->where(
                $qb->expr()->neq('tx_semanticdelivery_targets', $qb->createNamedParameter('')),
                $qb->expr()->notIn('doktype', $qb->createNamedParameter(self::EXCLUDED_DOKTYPES, ArrayParameterType::INTEGER)),
            )
            ->orderBy('uid', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * The default-language records of translated rows: a translation is only
     * visible when its default-language page is.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function loadDefaultRows(array $rows): array
    {
        $parents = [];
        foreach ($rows as $row) {
            if ((int) $row['sys_language_uid'] > 0) {
                $parents[] = (int) $row['l10n_parent'];
            }
        }
        if ([] === $parents) {
            return [];
        }

        $qb = $this->connectionPool->getQueryBuilderForTable('pages');
        $qb->getRestrictions()->removeAll()->add(new DeletedRestriction())->add(new WorkspaceRestriction(0));
        $result = $qb
            ->select('uid', 'doktype', 'hidden', 'starttime', 'endtime', 'fe_group', 'tstamp', 'SYS_LASTCHANGED')
            ->from('pages')
            ->where($qb->expr()->in('uid', $qb->createNamedParameter(array_values(array_unique($parents)), ArrayParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAllAssociative();

        $byUid = [];
        foreach ($result as $row) {
            $byUid[(int) $row['uid']] = $row;
        }

        return $byUid;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $defaultRow
     * @param list<string>         $textFields
     */
    private function toPage(Site $site, SiteLanguage $language, array $row, array $defaultRow, array $textFields): ?DistributionFeedPage
    {
        $defaultUid = (int) $defaultRow['uid'];
        $languageId = $language->getLanguageId();

        try {
            $url = (string) $site->getRouter()->generateUri($defaultUid, ['_language' => $languageId], '', RouterInterface::ABSOLUTE_URL);
        } catch (\Throwable $e) {
            $this->logger->warning('Distribution feed: no URL for page, left out', ['page' => $defaultUid, 'language' => $languageId, 'exception' => $e]);

            return null;
        }

        $ownTexts = [];
        foreach ($textFields as $field) {
            $ownTexts[$field] = (string) ($row[$field] ?? '');
        }

        return new DistributionFeedPage(
            pageUid: $defaultUid,
            languageId: $languageId,
            languageCode: $language->getLocale()->getLanguageCode(),
            url: $url,
            slug: (string) ($row['slug'] ?? ''),
            title: trim((string) ($row['title'] ?? '')),
            abstract: (string) ($row['abstract'] ?? ''),
            description: (string) ($row['description'] ?? ''),
            targets: self::targetList((string) ($row['tx_semanticdelivery_targets'] ?? '')),
            ownTexts: $ownTexts,
            imageUrl: $this->imageUrl($site, (int) $row['uid'], $defaultUid),
            modified: max(
                (int) ($row['tstamp'] ?? 0),
                (int) ($row['SYS_LASTCHANGED'] ?? 0),
                (int) ($defaultRow['tstamp'] ?? 0),
                (int) ($defaultRow['SYS_LASTCHANGED'] ?? 0),
            ),
        );
    }

    /**
     * @return list<string>
     */
    private static function targetList(string $value): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', $value)),
            static fn(string $key): bool => '' !== $key,
        ));
    }

    /**
     * The absolute public URL of the page's teaser image: the record's own
     * references first (a translation may have its own), then the
     * default-language page's.
     */
    private function imageUrl(Site $site, int $recordUid, int $defaultUid): ?string
    {
        foreach (array_unique([$recordUid, $defaultUid]) as $uid) {
            foreach (self::IMAGE_FIELDS as $field) {
                $referenceUid = $this->firstReference($uid, $field);
                if (null === $referenceUid) {
                    continue;
                }

                try {
                    $publicUrl = (string) $this->resourceFactory->getFileReferenceObject($referenceUid)->getPublicUrl();
                } catch (\Throwable $e) {
                    $this->logger->warning('Distribution feed: teaser image not resolvable', ['reference' => $referenceUid, 'exception' => $e]);
                    continue;
                }

                if ('' !== $publicUrl) {
                    return self::absolute($publicUrl, $site);
                }
            }
        }

        return null;
    }

    private function firstReference(int $pageUid, string $field): ?int
    {
        $qb = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $qb->getRestrictions()->removeAll()
            ->add(new DeletedRestriction())
            ->add(new HiddenRestriction())
            ->add(new WorkspaceRestriction(0));
        $uid = $qb
            ->select('uid')
            ->from('sys_file_reference')
            ->where(
                $qb->expr()->eq('uid_foreign', $qb->createNamedParameter($pageUid, ParameterType::INTEGER)),
                $qb->expr()->eq('tablenames', $qb->createNamedParameter('pages')),
                $qb->expr()->eq('fieldname', $qb->createNamedParameter($field)),
            )
            ->orderBy('sorting_foreign', 'ASC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return false === $uid || null === $uid ? null : (int) $uid;
    }

    private static function absolute(string $url, Site $site): string
    {
        if (1 === preg_match('#^https?://#i', $url)) {
            return $url;
        }
        if (str_starts_with($url, '//')) {
            return 'https:' . $url;
        }

        $base = $site->getBase();
        $origin = ('' !== $base->getScheme() ? $base->getScheme() : 'https') . '://' . $base->getHost() . (null !== $base->getPort() ? ':' . $base->getPort() : '');

        return $origin . '/' . ltrim($url, '/');
    }
}
