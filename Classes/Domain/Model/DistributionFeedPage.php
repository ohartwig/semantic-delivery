<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model;

/**
 * One page in one language that an editor handed to at least one target,
 * as visible to an anonymous visitor.
 */
final readonly class DistributionFeedPage
{
    /**
     * @param list<string>          $targets  target keys ticked on the page (unknown keys included)
     * @param array<string, string> $ownTexts page column => the editor's own text in it (one column per target)
     */
    public function __construct(
        public int $pageUid,
        public int $languageId,
        public string $languageCode,
        public string $url,
        public string $slug,
        public string $title,
        public string $abstract,
        public string $description,
        public array $targets,
        public array $ownTexts,
        public ?string $imageUrl,
        public int $modified,
    ) {}
}
