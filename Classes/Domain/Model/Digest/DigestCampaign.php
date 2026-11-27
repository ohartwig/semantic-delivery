<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model\Digest;

/**
 * A draft campaign as it is handed to the newsletter system.
 */
final readonly class DigestCampaign
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        public string $name,
        public string $subject,
        public int $listId,
        public int $templateId,
        public string $htmlBody,
        public string $textBody,
        public array $tags = ['digest'],
    ) {}
}
