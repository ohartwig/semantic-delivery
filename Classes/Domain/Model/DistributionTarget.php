<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model;

/**
 * A platform a page can be handed to through the distribution feed.
 *
 * TYPO3 only says which pages go to which target and with which text; the
 * posting itself — and every credential it needs — lives outside TYPO3.
 *
 * $key is the value stored in `pages.tx_semanticdelivery_targets` and the key
 * under `targets` in the feed. Renaming it withdraws every post of that target.
 */
final readonly class DistributionTarget
{
    public function __construct(
        public string $key,
        public string $label,
        public string $textField,
        public int $maxTextLength,
        public string $utmSource,
        public string $utmMedium,
        public string $utmCampaign,
    ) {}

    /**
     * A target with the generic campaign defaults: utm_source is the target
     * key, utm_medium "social", utm_campaign the key with dashes.
     */
    public static function withDefaultCampaign(string $key, string $label, string $textField, int $maxTextLength): self
    {
        return new self(
            key: $key,
            label: $label,
            textField: $textField,
            maxTextLength: $maxTextLength,
            utmSource: $key,
            utmMedium: 'social',
            utmCampaign: str_replace('_', '-', $key),
        );
    }
}
