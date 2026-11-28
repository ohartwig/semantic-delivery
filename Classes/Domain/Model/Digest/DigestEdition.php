<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model\Digest;

/**
 * Everything about one language of a site that a digest needs besides its
 * items: the list it goes to, the copy, and the links of the footer.
 *
 * Link URLs are plain; an empty string means the link is not configured.
 * $listId is the list of the general digest; 0 when the language only has
 * topic editions, which bring their own lists.
 *
 * $tracking marks the post links for Listmonk's click count (@TrackLink) and
 * places its open pixel ({{ TrackView }}). Whether a count is kept, and
 * whether it is tied to a subscriber, is Listmonk's setting, not this one.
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
        public bool $tracking = false,
    ) {}
}
