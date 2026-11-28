<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Application\Service\Digest;

use Koh\SemanticDelivery\Domain\Model\Digest\DigestEdition;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestItem;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestIssue;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestTopic;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestWindow;

/**
 * Turns collected items into a digest issue: campaign parameters on every
 * link, the subject, and template syntax escaped.
 *
 * Listmonk compiles the subject and both bodies as Go templates. Everything
 * that comes from content or configuration is escaped here, so a title that
 * contains `{{` can neither break the campaign nor run template code. The
 * fixed copy (DigestLabels, subject patterns) is trusted: an operator may use
 * template functions there on purpose.
 *
 * Placeholders in subject patterns: {week} (48), {week2} (zero-padded),
 * {year} (ISO year), {title} (the first item), {count}. In the intro:
 * {days}, {count}. In the kicker: {week}, {year}. In the reason line: {site}.
 *
 * A topic edition takes the topic* copy of DigestLabels where it is set, and
 * {topic} — the name of the topic in the language of the edition — is
 * available in all four. In the general digest {topic} is empty.
 */
final readonly class DigestComposer
{
    public const int TEASER_LENGTH = 280;

    /**
     * @param list<DigestItem> $items newest first; must not be empty
     */
    public function compose(DigestWindow $window, DigestEdition $edition, array $items, string $subjectPattern, int $lookbackDays, ?DigestTopic $topic = null): DigestIssue
    {
        if ([] === $items) {
            throw new \InvalidArgumentException('A digest needs at least one item', 1764230101);
        }
        $campaign = $this->campaignKey($window, $topic);
        $labels = $edition->labels;
        // The label is configuration, like the sender: escaped once here.
        $topicLabel = null === $topic ? '' : self::escapeTemplate(self::singleLine($topic->labelFor($edition->languageId)));
        $copy = static fn(string $general, string $forTopic): string => null !== $topic && '' !== $forTopic ? $forTopic : $general;

        $composed = [];
        foreach ($items as $item) {
            $composed[] = new DigestItem(
                pageUid: $item->pageUid,
                title: self::escapeTemplate($item->title),
                teaser: self::escapeTemplate(self::teaser($item->teaser)),
                url: self::escapeTemplate(self::withCampaignParameters($item->url, $campaign)),
                publishedAt: $item->publishedAt,
            );
        }

        $siteLink = static fn(string $url): string => '' === $url ? '' : self::escapeTemplate(self::withCampaignParameters($url, $campaign));
        $escapedEdition = new DigestEdition(
            languageId: $edition->languageId,
            languageCode: $edition->languageCode,
            listId: $edition->listId,
            labels: $edition->labels,
            siteTitle: self::escapeTemplate($edition->siteTitle),
            siteHost: self::escapeTemplate($edition->siteHost),
            homeUrl: $siteLink($edition->homeUrl),
            senderIdentity: self::escapeTemplate($edition->senderIdentity),
            imprintUrl: $siteLink($edition->imprintUrl),
            privacyUrl: $siteLink($edition->privacyUrl),
            tracking: $edition->tracking,
        );

        $pattern = '' !== $subjectPattern ? $subjectPattern : $copy($labels->subject, $labels->topicSubject);
        $count = (string) \count($composed);

        return new DigestIssue(
            window: $window,
            edition: $escapedEdition,
            items: $composed,
            subject: self::subject($pattern, $window, $items[0]->title, \count($items), $topicLabel),
            kicker: strtr($copy($labels->kicker, $labels->topicKicker), ['{week}' => (string) $window->isoWeek(), '{year}' => (string) $window->isoYear(), '{topic}' => $topicLabel]),
            intro: strtr($copy($labels->intro, $labels->topicIntro), ['{days}' => (string) $lookbackDays, '{count}' => $count, '{topic}' => $topicLabel]),
            reason: strtr($copy($labels->reason, $labels->topicReason), ['{site}' => '' !== $escapedEdition->siteHost ? $escapedEdition->siteHost : $escapedEdition->siteTitle, '{topic}' => $topicLabel]),
            topic: $topicLabel,
        );
    }

    /**
     * `digest-2026-kw48-de` for the general digest, `digest-2026-kw48-ai-de`
     * for the topic `ai`. A language code has no hyphen and a topic name has
     * one segment more than a general one, so no two campaigns of a week
     * share a name.
     */
    public function campaignName(DigestWindow $window, string $languageCode, ?DigestTopic $topic = null): string
    {
        return $this->campaignKey($window, $topic) . '-' . strtolower($languageCode);
    }

    /**
     * The utm_campaign value: the issue key, with the topic key appended in
     * a topic edition (`digest-2026-kw48-ai`).
     */
    public function campaignKey(DigestWindow $window, ?DigestTopic $topic = null): string
    {
        return $window->issueKey() . (null === $topic ? '' : '-' . $topic->key);
    }

    /**
     * Single pass: a title containing "{week}" stays as it is.
     *
     * @param string $topicLabel escaped already; '' in the general digest
     */
    public static function subject(string $pattern, DigestWindow $window, string $firstTitle, int $count, string $topicLabel = ''): string
    {
        $subject = strtr($pattern, [
            '{week}' => (string) $window->isoWeek(),
            '{week2}' => \sprintf('%02d', $window->isoWeek()),
            '{year}' => (string) $window->isoYear(),
            '{title}' => self::escapeTemplate(self::singleLine($firstTitle)),
            '{count}' => (string) $count,
            '{topic}' => $topicLabel,
        ]);

        return self::singleLine($subject);
    }

    /**
     * Makes a string inert for Go's text/template: every `{{` becomes an
     * action that prints `{{` from a raw string literal. Backticks rather
     * than quotes, because the HTML renderer escapes quotes into entities
     * and would break the action; it leaves backticks alone.
     *
     * A lone `}}` needs nothing: outside an action it is plain text.
     */
    public static function escapeTemplate(string $value): string
    {
        return str_replace('{{', '{{`{{`}}', $value);
    }

    /**
     * Adds utm_source/utm_medium/utm_campaign, replacing values of the same
     * name already on the URL and keeping every other parameter and the
     * fragment.
     */
    public static function withCampaignParameters(string $url, string $campaign): string
    {
        if ('' === $url) {
            return '';
        }
        $fragment = '';
        $hashPosition = strpos($url, '#');
        if (false !== $hashPosition) {
            $fragment = substr($url, $hashPosition);
            $url = substr($url, 0, $hashPosition);
        }
        $query = '';
        $questionPosition = strpos($url, '?');
        if (false !== $questionPosition) {
            $query = substr($url, $questionPosition + 1);
            $url = substr($url, 0, $questionPosition);
        }

        $kept = [];
        foreach ('' === $query ? [] : explode('&', $query) as $pair) {
            $name = strtolower(rawurldecode(explode('=', $pair, 2)[0]));
            if (!\in_array($name, ['utm_source', 'utm_medium', 'utm_campaign'], true) && '' !== $pair) {
                $kept[] = $pair;
            }
        }
        $kept[] = 'utm_source=newsletter';
        $kept[] = 'utm_medium=email';
        $kept[] = 'utm_campaign=' . rawurlencode($campaign);

        return $url . '?' . implode('&', $kept) . $fragment;
    }

    /**
     * Plain text, one line, cut at a word boundary.
     */
    public static function teaser(string $text, int $length = self::TEASER_LENGTH): string
    {
        $text = self::singleLine(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        $cut = mb_substr($text, 0, $length);
        $space = mb_strrpos($cut, ' ');
        if (false !== $space && $space > (int) ($length / 2)) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut, " \t,.;:–-") . '…';
    }

    private static function singleLine(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
