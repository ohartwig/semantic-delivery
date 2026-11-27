<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model\Digest;

/**
 * Everything about one language of a site that a digest needs besides its
 * items: the list it goes to, the copy, and the links of the footer.
 *
 * Link URLs are plain; an empty string means the link is not configured.
 */
final readonly class DigestEdition
{
    public function __construct(
        public int $languageId,
        public string $languageCode,
        public int $listId,
        public DigestLabels $labels,
        public string $siteTitle,
        public string $siteHost,
        public string $homeUrl,
        public string $senderIdentity = '',
        public string $imprintUrl = '',
        public string $privacyUrl = '',
    ) {}
}
