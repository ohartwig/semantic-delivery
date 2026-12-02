<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Application\Configuration;

use Koh\SemanticDelivery\Domain\Model\DistributionTarget;

/**
 * The targets an editor can tick on a page (`pages.tx_semanticdelivery_targets`)
 * and that the distribution feed lists.
 *
 * A static list on purpose: adding a target is a code change, reviewed like
 * one, because it widens what the feed hands to the system that posts. To add
 * one, add an entry here, a text column for it (ext_tables.sql, TCA, labels),
 * and its UTM settings in the site set.
 */
final class DistributionTargets
{
    public const GOOGLE_BUSINESS_PROFILE = 'google_business_profile';

    /**
     * @return array<string, DistributionTarget> key => target, in display order
     */
    public static function all(): array
    {
        return [
            self::GOOGLE_BUSINESS_PROFILE => new DistributionTarget(
                key: self::GOOGLE_BUSINESS_PROFILE,
                label: 'Google Business Profile',
                textField: 'tx_semanticdelivery_gbp_summary',
                maxTextLength: 1500,
                utmSource: 'google',
                utmMedium: 'organic',
                utmCampaign: 'gbp-post',
            ),
        ];
    }

    public static function get(string $key): ?DistributionTarget
    {
        return self::all()[$key] ?? null;
    }

    /**
     * Items for the TCA checkbox list.
     *
     * @return list<array{label: string, value: string}>
     */
    public static function tcaItems(): array
    {
        $items = [];
        foreach (self::all() as $target) {
            $items[] = [
                'label' => 'LLL:EXT:semantic_delivery/Resources/Private/Language/locallang.xlf:pages.targets.' . $target->key,
                'value' => $target->key,
            ];
        }

        return $items;
    }

    /**
     * @return list<string> the page columns holding a target's own text
     */
    public static function textFields(): array
    {
        return array_values(array_unique(array_map(
            static fn(DistributionTarget $target): string => $target->textField,
            array_values(self::all()),
        )));
    }
}
