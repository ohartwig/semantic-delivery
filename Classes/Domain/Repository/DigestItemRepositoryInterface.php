<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Repository;

use Koh\SemanticDelivery\Domain\Model\Digest\DigestItem;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestWindow;

interface DigestItemRepositoryInterface
{
    /**
     * Pages of the site published in the given language within the window,
     * newest first, at most $limit.
     *
     * @param list<int> $parentPageIds only pages below one of these; empty = the whole site
     * @param list<int> $categoryUids  only pages that carry one of these categories; empty = any page
     *
     * @return list<DigestItem>
     */
    public function findPublished(
        string $siteIdentifier,
        int $languageId,
        DigestWindow $window,
        array $parentPageIds,
        int $limit,
        array $categoryUids = [],
    ): array;
}
