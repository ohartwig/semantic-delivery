<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Application\Configuration;

use Koh\SemanticDelivery\Domain\Model\Digest\DigestTopic;

/**
 * The `semanticDelivery.digest` settings of one site, parsed and checked.
 *
 * The API token is deliberately not part of it: it comes from the secret
 * store, never from site settings.
 */
final readonly class DigestConfiguration
{
    public const int DEFAULT_WEEKDAY = 5;
    public const int DEFAULT_LOOKBACK_DAYS = 7;
    public const int DEFAULT_MAX_ITEMS = 10;

    /**
     * @param array<int, int>       $listIds              site language id => list id
     * @param list<int>             $parentPageIds
     * @param array<string, string> $subjectPatterns      '' (default language) or ISO code => pattern
     * @param list<DigestTopic>     $topics               the well-formed entries of `topics`
     * @param list<string>          $topicProblems        one line per malformed entry of `topics`
     * @param array<string, string> $topicSubjectPatterns as $subjectPatterns, for the topic editions
     */
    public function __construct(
        public bool $enabled = false,
        public int $weekday = self::DEFAULT_WEEKDAY,
        public int $lookbackDays = self::DEFAULT_LOOKBACK_DAYS,
        public int $maxItems = self::DEFAULT_MAX_ITEMS,
        public array $listIds = [],
        public array $parentPageIds = [],
        public array $subjectPatterns = [],
        public string $senderIdentity = '',
        public int $imprintPageUid = 0,
        public int $privacyPageUid = 0,
        public string $templatePath = '',
        public string $baseUrl = '',
        public string $apiUser = '',
        public int $templateId = 0,
        public array $topics = [],
        public array $topicProblems = [],
        public array $topicSubjectPatterns = [],
        public bool $tracking = false,
    ) {}

    /**
     * @param array<array-key, mixed> $settings the `semanticDelivery.digest` subtree
     */
    public static function fromSettings(array $settings): self
    {
        $listmonk = \is_array($settings['listmonk'] ?? null) ? $settings['listmonk'] : [];

        [$topics, $topicProblems] = self::parseTopics($settings['topics'] ?? []);

        return new self(
            enabled: (bool) ($settings['enabled'] ?? false),
            weekday: self::intBetween($settings['weekday'] ?? null, 1, 7, self::DEFAULT_WEEKDAY),
            lookbackDays: self::intBetween($settings['lookbackDays'] ?? null, 1, 366, self::DEFAULT_LOOKBACK_DAYS),
            maxItems: self::intBetween($settings['maxItems'] ?? null, 1, 100, self::DEFAULT_MAX_ITEMS),
            listIds: self::parseListIds(self::string($settings['lists'] ?? '')),
            parentPageIds: self::parseUids(self::string($settings['parentPageIds'] ?? '')),
            subjectPatterns: self::parsePatterns($settings, 'subject'),
            senderIdentity: self::string($settings['senderIdentity'] ?? ''),
            imprintPageUid: self::intBetween($settings['imprintPageUid'] ?? null, 0, PHP_INT_MAX, 0),
            privacyPageUid: self::intBetween($settings['privacyPageUid'] ?? null, 0, PHP_INT_MAX, 0),
            templatePath: self::string($settings['templatePath'] ?? ''),
            baseUrl: rtrim(self::string($listmonk['baseUrl'] ?? ''), '/'),
            apiUser: self::string($listmonk['apiUser'] ?? ''),
            templateId: self::intBetween($listmonk['templateId'] ?? null, 0, PHP_INT_MAX, 0),
            topics: $topics,
            topicProblems: $topicProblems,
            topicSubjectPatterns: self::parsePatterns($settings, 'topicSubject'),
            tracking: (bool) ($settings['tracking'] ?? false),
        );
    }

    /**
     * The subject pattern for a language: its own (`subjectEn`), else the
     * default one (`subject`), else ''.
     */
    public function subjectPatternFor(string $languageCode, bool $isDefaultLanguage): string
    {
        return self::patternFor($this->subjectPatterns, $languageCode, $isDefaultLanguage);
    }

    /**
     * The same for a topic edition: `topicSubjectEn`, else `topicSubject`.
     */
    public function topicSubjectPatternFor(string $languageCode, bool $isDefaultLanguage): string
    {
        return self::patternFor($this->topicSubjectPatterns, $languageCode, $isDefaultLanguage);
    }

    /**
     * What keeps a run from creating campaigns, one line each; empty when
     * the configuration is complete.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];
        if (1 !== preg_match('#^https?://[^/\s]+#i', $this->baseUrl)) {
            $problems[] = 'semanticDelivery.digest.listmonk.baseUrl must be an http(s) URL';
        }
        if ('' === $this->apiUser) {
            $problems[] = 'semanticDelivery.digest.listmonk.apiUser is empty';
        }
        if ($this->templateId < 1) {
            $problems[] = 'semanticDelivery.digest.listmonk.templateId is not set';
        }
        // A marketing mail in Germany has to name its sender and link the
        // imprint; the privacy policy belongs next to it.
        if ('' === $this->senderIdentity) {
            $problems[] = 'semanticDelivery.digest.senderIdentity is empty';
        }
        if ($this->imprintPageUid < 1) {
            $problems[] = 'semanticDelivery.digest.imprintPageUid is not set';
        }
        if ($this->privacyPageUid < 1) {
            $problems[] = 'semanticDelivery.digest.privacyPageUid is not set';
        }
        // A site may send topic editions only; without either there is
        // nothing to create.
        if ([] === $this->listIds && [] === $this->topics) {
            $problems[] = 'semanticDelivery.digest.lists names no list (expected "<languageId>:<listId>, ...")';
        }

        return [...$problems, ...$this->topicProblems];
    }

    /**
     * Whether any topic has a list for the language.
     */
    public function hasTopicFor(int $languageId): bool
    {
        foreach ($this->topics as $topic) {
            if ($topic->listIdFor($languageId) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * One topic per entry:
     * "<key> | <categoryUid>, ... | <languageId>:<listId>:<label> | ...".
     *
     * Unlike a malformed pair in `lists`, a malformed topic is reported: it
     * would otherwise be an edition that silently never appears. The whole
     * entry is left out, so half a topic creates nothing either.
     *
     * @return array{list<DigestTopic>, list<string>}
     */
    private static function parseTopics(mixed $value): array
    {
        // A list of strings from the site settings; one entry per line when
        // the value arrives as a single string.
        $entries = \is_array($value) ? $value : (\is_scalar($value) ? preg_split('/\R/u', (string) $value) : []);
        $topics = [];
        $problems = [];
        $number = 0;
        foreach (false === $entries ? [] : $entries as $entry) {
            if (\is_scalar($entry) && '' === trim((string) $entry)) {
                continue;
            }
            ++$number;
            $result = \is_scalar($entry) ? self::parseTopic((string) $entry, $topics) : 'is not a string';
            if ($result instanceof DigestTopic) {
                $topics[$result->key] = $result;
                continue;
            }
            $problems[] = \sprintf(
                'semanticDelivery.digest.topics entry %d%s %s (expected "<key> | <categoryUid>, ... | <languageId>:<listId>:<label> | ...")',
                $number,
                \is_scalar($entry) ? ' ("' . trim((string) $entry) . '")' : '',
                $result,
            );
        }

        return [array_values($topics), $problems];
    }

    /**
     * @param array<string, DigestTopic> $known the topics parsed so far, by key
     *
     * @return DigestTopic|string the topic, or what is wrong with the entry
     */
    private static function parseTopic(string $entry, array $known): DigestTopic|string
    {
        $segments = array_map(trim(...), explode('|', $entry));
        if (\count($segments) < 3) {
            return 'needs a key, categories and at least one language';
        }
        $key = $segments[0];
        if (1 !== preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $key)) {
            return 'has a key that is not lower-case letters, digits and single hyphens';
        }
        if (isset($known[$key])) {
            return 'repeats the key "' . $key . '"';
        }

        $categoryUids = [];
        foreach (explode(',', $segments[1]) as $part) {
            $part = trim($part);
            if (1 !== preg_match('/^\d+$/', $part) || (int) $part < 1) {
                return 'has a category that is not a positive uid';
            }
            $categoryUids[] = (int) $part;
        }

        $listIds = [];
        $labels = [];
        foreach (\array_slice($segments, 2) as $segment) {
            if (1 !== preg_match('/^(\d+)\s*:\s*(\d+)\s*:\s*(\S.*)$/su', $segment, $match) || (int) $match[2] < 1) {
                return 'has a language that is not "<languageId>:<listId>:<label>"';
            }
            $languageId = (int) $match[1];
            if (isset($listIds[$languageId])) {
                return 'names language ' . $languageId . ' twice';
            }
            $listIds[$languageId] = (int) $match[2];
            $labels[$languageId] = trim($match[3]);
        }

        return new DigestTopic($key, array_values(array_unique($categoryUids)), $listIds, $labels);
    }

    /**
     * `<name>` is the pattern of the default language, `<name>En` etc. the
     * one of another language; empty patterns are left out.
     *
     * @param array<array-key, mixed> $settings
     *
     * @return array<string, string> '' (default language) or ISO code => pattern
     */
    private static function parsePatterns(array $settings, string $name): array
    {
        $patterns = [];
        foreach ($settings as $key => $value) {
            if (!\is_string($key) || !\is_scalar($value)) {
                continue;
            }
            if ($name === $key) {
                $patterns[''] = trim((string) $value);
            } elseif (1 === preg_match('/^' . preg_quote($name, '/') . '([A-Z][a-z])$/', $key, $match)) {
                $patterns[strtolower($match[1])] = trim((string) $value);
            }
        }

        return array_filter($patterns, static fn(string $pattern): bool => '' !== $pattern);
    }

    /**
     * @param array<string, string> $patterns
     */
    private static function patternFor(array $patterns, string $languageCode, bool $isDefaultLanguage): string
    {
        if (!$isDefaultLanguage && isset($patterns[strtolower($languageCode)])) {
            return $patterns[strtolower($languageCode)];
        }

        return $isDefaultLanguage ? ($patterns[''] ?? '') : '';
    }

    /**
     * "0:1, 1:2" => [0 => 1, 1 => 2]. Malformed pairs are left out.
     *
     * @return array<int, int>
     */
    private static function parseListIds(string $value): array
    {
        $map = [];
        foreach (explode(',', $value) as $pair) {
            if (1 === preg_match('/^\s*(\d+)\s*:\s*(\d+)\s*$/', $pair, $match) && (int) $match[2] > 0) {
                $map[(int) $match[1]] = (int) $match[2];
            }
        }

        return $map;
    }

    /**
     * @return list<int>
     */
    private static function parseUids(string $value): array
    {
        $uids = [];
        foreach (explode(',', $value) as $part) {
            $part = trim($part);
            if (1 === preg_match('/^\d+$/', $part) && (int) $part > 0) {
                $uids[] = (int) $part;
            }
        }

        return array_values(array_unique($uids));
    }

    private static function intBetween(mixed $value, int $min, int $max, int $default): int
    {
        if (!is_numeric($value)) {
            return $default;
        }
        $int = (int) $value;

        return $int < $min || $int > $max ? $default : $int;
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? trim((string) $value) : '';
    }
}
