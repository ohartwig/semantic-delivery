<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Infrastructure\Digest;

use Koh\SemanticDelivery\Domain\Model\Digest\DigestLabels;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Localization\Locale;

/**
 * The fixed digest copy in the language of a site language, from
 * locallang_digest.xlf. An installation changes it the TYPO3 way, through
 * `locallangXMLOverride`.
 */
final readonly class DigestLabelProvider
{
    private const string FILE = 'LLL:EXT:semantic_delivery/Resources/Private/Language/locallang_digest.xlf:';

    public function __construct(
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function forLocale(Locale $locale): DigestLabels
    {
        $language = $this->languageServiceFactory->create($locale);
        $label = static fn(string $key): string => trim($language->sL(self::FILE . $key));

        return new DigestLabels(
            subject: $label('subject'),
            kicker: $label('kicker'),
            headline: $label('headline'),
            intro: $label('intro'),
            readMore: $label('readMore'),
            reason: $label('reason'),
            unsubscribe: $label('unsubscribe'),
            viewInBrowser: $label('viewInBrowser'),
            imprint: $label('imprint'),
            privacy: $label('privacy'),
            topicSubject: $label('topicSubject'),
            topicKicker: $label('topicKicker'),
            topicIntro: $label('topicIntro'),
            topicReason: $label('topicReason'),
        );
    }
}
