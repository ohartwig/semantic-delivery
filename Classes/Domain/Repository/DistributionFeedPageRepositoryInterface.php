<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Repository;

use Koh\SemanticDelivery\Domain\Model\DistributionFeedPage;

interface DistributionFeedPageRepositoryInterface
{
    /**
     * Every page of the site, in every enabled language of the site, with at
     * least one target ticked and visible to an anonymous visitor: not
     * deleted or hidden, within starttime/endtime, no frontend-group
     * restriction, a regular page doktype, and no ancestor that restricts its
     * subpages. Another language only lists pages translated into it.
     *
     * @param list<string> $textFields page columns holding a target's own text
     *
     * @return list<DistributionFeedPage>
     */
    public function findTargetedPages(string $siteIdentifier, array $textFields): array;
}
