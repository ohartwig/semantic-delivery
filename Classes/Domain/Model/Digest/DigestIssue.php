<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model\Digest;

/**
 * A digest ready to render: every string is final, campaign parameters are
 * on every link and template syntax is escaped.
 *
 * $topic is the name of the topic in the language of the edition, '' in the
 * general digest.
 */
final readonly class DigestIssue
{
    /**
     * @param list<DigestItem> $items
     */
    public function __construct(
        public DigestWindow $window,
        public DigestEdition $edition,
        public array $items,
        public string $subject,
        public string $kicker,
        public string $intro,
        public string $reason,
        public string $topic = '',
    ) {}
}
