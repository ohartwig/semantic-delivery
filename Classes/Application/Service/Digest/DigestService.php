<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Application\Service\Digest;

use Koh\SemanticDelivery\Application\Configuration\DigestConfiguration;
use Koh\SemanticDelivery\Domain\Contract\CampaignGatewayInterface;
use Koh\SemanticDelivery\Domain\Contract\DigestRendererInterface;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestCampaign;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestEdition;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestOutcome;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestWindow;
use Koh\SemanticDelivery\Domain\Repository\DigestItemRepositoryInterface;

/**
 * One digest run for one site: per language, collect, render and create a
 * draft campaign unless one of that name exists already.
 *
 * Drafts only. Nothing here schedules, tests or sends a campaign; a person
 * does that in the newsletter system.
 */
final readonly class DigestService
{
    public function __construct(
        private DigestItemRepositoryInterface $items,
        private DigestRendererInterface $renderer,
        private DigestComposer $composer,
    ) {}

    /**
     * @param list<DigestEdition>           $editions the languages that have a list
     * @param CampaignGatewayInterface|null $gateway  null only on a dry run, which calls nothing
     *
     * @return list<DigestOutcome>
     */
    public function run(
        DigestConfiguration $configuration,
        string $siteIdentifier,
        array $editions,
        DigestWindow $window,
        ?CampaignGatewayInterface $gateway,
        bool $dryRun = false,
    ): array {
        if (!$dryRun && null === $gateway) {
            throw new \InvalidArgumentException('Creating campaigns needs a gateway', 1764230201);
        }

        $outcomes = [];
        foreach ($editions as $edition) {
            $name = $this->composer->campaignName($window, $edition->languageCode);
            $items = $this->items->findPublished(
                $siteIdentifier,
                $edition->languageId,
                $window,
                $configuration->parentPageIds,
                $configuration->maxItems,
            );
            if ([] === $items) {
                $outcomes[] = new DigestOutcome($edition->languageCode, $name, DigestOutcome::EMPTY);
                continue;
            }

            $issue = $this->composer->compose(
                $window,
                $edition,
                $items,
                $configuration->subjectPatternFor($edition->languageCode, 0 === $edition->languageId),
                $configuration->lookbackDays,
            );
            $rendered = $this->renderer->render($issue, $configuration->templatePath);

            if ($dryRun) {
                $outcomes[] = new DigestOutcome($edition->languageCode, $name, DigestOutcome::DRY_RUN, \count($items), $issue->subject, rendered: $rendered);
                continue;
            }
            \assert(null !== $gateway);

            if ($gateway->campaignExists($name)) {
                $outcomes[] = new DigestOutcome($edition->languageCode, $name, DigestOutcome::EXISTS, \count($items), $issue->subject);
                continue;
            }

            $id = $gateway->createDraft(new DigestCampaign(
                name: $name,
                subject: $issue->subject,
                listId: $edition->listId,
                templateId: $configuration->templateId,
                htmlBody: $rendered->html,
                textBody: $rendered->text,
            ));
            $outcomes[] = new DigestOutcome($edition->languageCode, $name, DigestOutcome::CREATED, \count($items), $issue->subject, $id);
        }

        return $outcomes;
    }
}
