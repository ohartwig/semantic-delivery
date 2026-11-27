<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Application\Service\Digest;

use Koh\SemanticDelivery\Application\Configuration\DigestConfiguration;
use Koh\SemanticDelivery\Domain\Contract\CampaignGatewayInterface;
use Koh\SemanticDelivery\Domain\Contract\DigestRendererInterface;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestCampaign;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestEdition;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestOutcome;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestTopic;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestWindow;
use Koh\SemanticDelivery\Domain\Repository\DigestItemRepositoryInterface;

/**
 * One digest run for one site: per language, collect, render and create a
 * draft campaign unless one of that name exists already — the general
 * digest for a language that has a list, and one edition per topic that has
 * a list for it, with only the pages of the topic's categories.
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
     * @param list<DigestEdition>           $editions the languages that have a list, of their own or of a topic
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
            if ($edition->listId > 0) {
                $outcomes[] = $this->campaign($configuration, $siteIdentifier, $edition, $window, $gateway, $dryRun, null);
            }
            foreach ($configuration->topics as $topic) {
                if ($topic->listIdFor($edition->languageId) > 0) {
                    $outcomes[] = $this->campaign($configuration, $siteIdentifier, $edition, $window, $gateway, $dryRun, $topic);
                }
            }
        }

        return $outcomes;
    }

    /**
     * The general digest of a language, or one topic edition of it.
     */
    private function campaign(
        DigestConfiguration $configuration,
        string $siteIdentifier,
        DigestEdition $edition,
        DigestWindow $window,
        ?CampaignGatewayInterface $gateway,
        bool $dryRun,
        ?DigestTopic $topic,
    ): DigestOutcome {
        $name = $this->composer->campaignName($window, $edition->languageCode, $topic);
        $topicKey = null === $topic ? '' : $topic->key;
        $items = $this->items->findPublished(
            $siteIdentifier,
            $edition->languageId,
            $window,
            $configuration->parentPageIds,
            $configuration->maxItems,
            null === $topic ? [] : $topic->categoryUids,
        );
        if ([] === $items) {
            return new DigestOutcome($edition->languageCode, $name, DigestOutcome::EMPTY, topicKey: $topicKey);
        }

        $isDefaultLanguage = 0 === $edition->languageId;
        $issue = $this->composer->compose(
            $window,
            $edition,
            $items,
            null === $topic
                ? $configuration->subjectPatternFor($edition->languageCode, $isDefaultLanguage)
                : $configuration->topicSubjectPatternFor($edition->languageCode, $isDefaultLanguage),
            $configuration->lookbackDays,
            $topic,
        );
        $rendered = $this->renderer->render($issue, $configuration->templatePath);

        if ($dryRun) {
            return new DigestOutcome($edition->languageCode, $name, DigestOutcome::DRY_RUN, \count($items), $issue->subject, rendered: $rendered, topicKey: $topicKey);
        }
        \assert(null !== $gateway);

        if ($gateway->campaignExists($name)) {
            return new DigestOutcome($edition->languageCode, $name, DigestOutcome::EXISTS, \count($items), $issue->subject, topicKey: $topicKey);
        }

        $id = $gateway->createDraft(new DigestCampaign(
            name: $name,
            subject: $issue->subject,
            listId: null === $topic ? $edition->listId : $topic->listIdFor($edition->languageId),
            templateId: $configuration->templateId,
            htmlBody: $rendered->html,
            textBody: $rendered->text,
            tags: null === $topic ? ['digest'] : ['digest', 'digest-' . $topic->key],
        ));

        return new DigestOutcome($edition->languageCode, $name, DigestOutcome::CREATED, \count($items), $issue->subject, $id, topicKey: $topicKey);
    }
}
