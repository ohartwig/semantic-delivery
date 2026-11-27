<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model\Digest;

/**
 * What happened to one language of a digest run.
 */
final readonly class DigestOutcome
{
    public const string CREATED = 'created';
    public const string EXISTS = 'exists';
    public const string EMPTY = 'empty';
    public const string DRY_RUN = 'dry-run';

    public function __construct(
        public string $languageCode,
        public string $campaignName,
        public string $status,
        public int $itemCount = 0,
        public string $subject = '',
        public ?int $campaignId = null,
        public ?RenderedDigest $rendered = null,
    ) {}
}
