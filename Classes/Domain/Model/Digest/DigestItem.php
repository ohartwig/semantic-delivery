<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model\Digest;

/**
 * One published page listed in a digest.
 *
 * $url is the plain page URL; campaign parameters are added when the digest
 * is composed.
 */
final readonly class DigestItem
{
    public function __construct(
        public int $pageUid,
        public string $title,
        public string $teaser,
        public string $url,
        public int $publishedAt,
    ) {}

    public function withUrl(string $url): self
    {
        return new self($this->pageUid, $this->title, $this->teaser, $url, $this->publishedAt);
    }
}
