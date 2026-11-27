<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Contract;

use Koh\SemanticDelivery\Domain\Model\Digest\DigestCampaign;

/**
 * The newsletter system, reduced to what the digest may do there: look a
 * campaign up and create a draft. Sending is deliberately not part of it.
 *
 * Implementations throw \RuntimeException when the system cannot be asked.
 */
interface CampaignGatewayInterface
{
    public function campaignExists(string $name): bool;

    /**
     * @return int the id of the created draft
     */
    public function createDraft(DigestCampaign $campaign): int;
}
