<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model;

/**
 * The distribution feed of a site, ready to be encoded.
 *
 * $lastModified is the newest `modified` of the listed posts (0 without any).
 */
final readonly class DistributionFeed
{
    /**
     * @param array{version: int, generated: string, site: string, posts: list<array<string, mixed>>} $document
     */
    public function __construct(
        public array $document,
        public int $lastModified,
    ) {}
}
