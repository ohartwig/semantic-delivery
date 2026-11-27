<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model\Digest;

/**
 * A topic edition of the digest: the pages of a set of categories, sent to
 * the topic's own list.
 *
 * A language the topic has no list for gets no topic campaign.
 */
final readonly class DigestTopic
{
    /**
     * @param list<int>          $categoryUids sys_category uids; a page belongs to the topic when it carries one of them
     * @param array<int, int>    $listIds      site language id => list id
     * @param array<int, string> $labels       site language id => name of the topic in that language
     */
    public function __construct(
        public string $key,
        public array $categoryUids,
        public array $listIds,
        public array $labels,
    ) {}

    public function listIdFor(int $languageId): int
    {
        return $this->listIds[$languageId] ?? 0;
    }

    public function labelFor(int $languageId): string
    {
        return $this->labels[$languageId] ?? $this->key;
    }
}
