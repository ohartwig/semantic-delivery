<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Infrastructure\Command;

use Koh\SemanticDelivery\Application\Configuration\DigestConfiguration;
use Koh\SemanticDelivery\Application\Service\Digest\DigestService;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestEdition;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestOutcome;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestWindow;
use Koh\SemanticDelivery\Infrastructure\Digest\DigestLabelProvider;
use Koh\SemanticDelivery\Infrastructure\Listmonk\ListmonkApiTokenResolver;
use Koh\SemanticDelivery\Infrastructure\Listmonk\ListmonkClientFactory;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Creates the weekly newsletter digest of one site as draft campaigns in
 * Listmonk: one per language that has a list, and one per topic and language
 * the topic has a list for.
 *
 * Exit codes: 0 when there was nothing to do (disabled, another weekday,
 * nothing published, the campaign exists) or the drafts were created; 1 on
 * incomplete configuration and on every API error.
 */
final class NewsletterDigestCommand extends Command
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly Context $context,
        private readonly DigestService $digestService,
        private readonly DigestLabelProvider $labelProvider,
        private readonly ListmonkClientFactory $clientFactory,
        private readonly ListmonkApiTokenResolver $tokenResolver,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('site', null, InputOption::VALUE_REQUIRED, 'Identifier of the site the digest is for');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Collect and render, call no API; -v also prints the plain-text part');
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Run on any weekday, not only the configured one');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $siteIdentifier = trim((string) $input->getOption('site'));
        $dryRun = (bool) $input->getOption('dry-run');

        if ('' === $siteIdentifier) {
            $io->error('--site is required.');

            return Command::FAILURE;
        }
        try {
            $site = $this->siteFinder->getSiteByIdentifier($siteIdentifier);
        } catch (\Throwable) {
            $io->error(\sprintf('No site "%s".', $siteIdentifier));

            return Command::FAILURE;
        }

        $settings = $site->getSettings()->getAll();
        $semanticDelivery = \is_array($settings['semanticDelivery'] ?? null) ? $settings['semanticDelivery'] : [];
        $configuration = DigestConfiguration::fromSettings(\is_array($semanticDelivery['digest'] ?? null) ? $semanticDelivery['digest'] : []);

        if (!$configuration->enabled || false === ($semanticDelivery['enabled'] ?? true)) {
            $io->note(\sprintf('The digest is disabled for site "%s" (semanticDelivery.digest.enabled).', $siteIdentifier));

            return Command::SUCCESS;
        }

        $now = $this->now();
        if (!(bool) $input->getOption('force') && (int) $now->format('N') !== $configuration->weekday) {
            $io->note(\sprintf('Today is weekday %s; the digest runs on weekday %d. Use --force to run anyway.', $now->format('N'), $configuration->weekday));

            return Command::SUCCESS;
        }

        if (!$dryRun && [] !== $problems = $configuration->problems()) {
            $this->logger->error('Newsletter digest: configuration incomplete', ['site' => $siteIdentifier, 'problems' => $problems]);
            $io->error(array_merge(['The digest configuration is incomplete:'], $problems));

            return Command::FAILURE;
        }

        // A dry run goes on with the topics that parsed, and says what a
        // real run would refuse.
        if ($dryRun && [] !== $configuration->topicProblems) {
            $io->warning(array_merge(['Topic entries a real run fails on:'], $configuration->topicProblems));
        }

        $editions = $this->editions($site, $configuration);
        if ([] === $editions) {
            $io->error('No enabled site language has a list in semanticDelivery.digest.lists or semanticDelivery.digest.topics.');

            return Command::FAILURE;
        }
        foreach ($this->topicLanguagesWithoutSiteLanguage($site, $configuration) as $line) {
            $this->logger->warning('Newsletter digest: ' . $line, ['site' => $siteIdentifier]);
            $io->warning($line);
        }

        $gateway = null;
        if (!$dryRun) {
            $token = $this->tokenResolver->resolve();
            if (null === $token) {
                $this->logger->error('Newsletter digest: no Listmonk API token', ['site' => $siteIdentifier, 'source' => $this->tokenResolver->source()]);
                $io->error('No Listmonk API token in ' . $this->tokenResolver->source() . '.');

                return Command::FAILURE;
            }
            $gateway = $this->clientFactory->create($configuration->baseUrl, $configuration->apiUser, $token);
        }

        $window = DigestWindow::endingAt($now, $configuration->lookbackDays);
        try {
            $outcomes = $this->digestService->run($configuration, $siteIdentifier, $editions, $window, $gateway, $dryRun);
        } catch (\Throwable $e) {
            $this->logger->error('Newsletter digest failed', ['site' => $siteIdentifier, 'issue' => $window->issueKey(), 'exception' => $e]);
            $io->error('Newsletter digest failed: ' . $e->getMessage());

            return Command::FAILURE;
        }

        $this->report($io, $outcomes, $window, $dryRun);

        return Command::SUCCESS;
    }

    /**
     * The languages that get a campaign: those with a list of their own
     * (the general digest) or with a list of at least one topic.
     *
     * @return list<DigestEdition>
     */
    private function editions(Site $site, DigestConfiguration $configuration): array
    {
        $editions = [];
        foreach ($site->getLanguages() as $language) {
            $listId = $configuration->listIds[$language->getLanguageId()] ?? 0;
            if (0 === $listId && !$configuration->hasTopicFor($language->getLanguageId())) {
                continue;
            }
            $base = $language->getBase();
            $editions[] = new DigestEdition(
                languageId: $language->getLanguageId(),
                languageCode: $language->getLocale()->getLanguageCode(),
                listId: $listId,
                labels: $this->labelProvider->forLocale($language->getLocale()),
                siteTitle: $this->siteTitle($site, $language),
                siteHost: (string) preg_replace('/^www\./', '', $base->getHost()),
                homeUrl: '' !== $base->getHost() ? (string) $base : '',
                senderIdentity: $configuration->senderIdentity,
                imprintUrl: $this->pageUrl($site, $language, $configuration->imprintPageUid),
                privacyUrl: $this->pageUrl($site, $language, $configuration->privacyPageUid),
                tracking: $configuration->tracking,
            );
        }

        return $editions;
    }

    /**
     * A topic list for a language the site does not have (or has disabled)
     * is most likely a wrong language id: said, not passed over.
     *
     * @return list<string>
     */
    private function topicLanguagesWithoutSiteLanguage(Site $site, DigestConfiguration $configuration): array
    {
        $languageIds = [];
        foreach ($site->getLanguages() as $language) {
            $languageIds[$language->getLanguageId()] = true;
        }
        $lines = [];
        foreach ($configuration->topics as $topic) {
            foreach (array_keys($topic->listIds) as $languageId) {
                if (!isset($languageIds[$languageId])) {
                    $lines[] = \sprintf('Topic "%s" names language %d, which is not an enabled language of the site; no campaign for it.', $topic->key, $languageId);
                }
            }
        }

        return $lines;
    }

    private function siteTitle(Site $site, SiteLanguage $language): string
    {
        $title = trim($language->getWebsiteTitle());
        if ('' === $title) {
            $configured = $site->getConfiguration()['websiteTitle'] ?? '';
            $title = \is_string($configured) ? trim($configured) : '';
        }

        return '' !== $title ? $title : $site->getIdentifier();
    }

    private function pageUrl(Site $site, SiteLanguage $language, int $pageUid): string
    {
        if ($pageUid < 1) {
            return '';
        }
        try {
            return (string) $site->getRouter()->generateUri($pageUid, ['_language' => $language->getLanguageId()], '', RouterInterface::ABSOLUTE_URL);
        } catch (\Throwable $e) {
            $this->logger->warning('Newsletter digest: no URL for page', ['page' => $pageUid, 'language' => $language->getLanguageId(), 'exception' => $e]);

            return '';
        }
    }

    private function now(): \DateTimeImmutable
    {
        $timestamp = (int) $this->context->getPropertyFromAspect('date', 'timestamp', time());

        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    /**
     * @param list<DigestOutcome> $outcomes
     */
    private function report(SymfonyStyle $io, array $outcomes, DigestWindow $window, bool $dryRun): void
    {
        $io->text(\sprintf(
            'Digest %s, published %s – %s%s',
            $window->issueKey(),
            $window->start->format('Y-m-d H:i'),
            $window->end->format('Y-m-d H:i'),
            $dryRun ? ' (dry run: no API call)' : '',
        ));
        $rows = [];
        foreach ($outcomes as $outcome) {
            $rows[] = [
                $outcome->languageCode,
                '' !== $outcome->topicKey ? $outcome->topicKey : '–',
                $outcome->campaignName,
                match ($outcome->status) {
                    DigestOutcome::CREATED => 'draft created (id ' . $outcome->campaignId . ')',
                    DigestOutcome::EXISTS => 'exists, skipped',
                    DigestOutcome::EMPTY => 'nothing published, skipped',
                    default => 'would be created',
                },
                (string) $outcome->itemCount,
                $outcome->subject,
            ];
            $this->logger->info('Newsletter digest', ['campaign' => $outcome->campaignName, 'topic' => $outcome->topicKey, 'status' => $outcome->status, 'items' => $outcome->itemCount]);
        }
        $io->table(['Language', 'Topic', 'Campaign', 'Result', 'Items', 'Subject'], $rows);

        if ($dryRun && $io->isVerbose()) {
            foreach ($outcomes as $outcome) {
                if (null !== $outcome->rendered) {
                    $io->section($outcome->campaignName . ' (text part)');
                    $io->writeln($outcome->rendered->text, OutputInterface::OUTPUT_RAW);
                }
            }
        }
    }
}
