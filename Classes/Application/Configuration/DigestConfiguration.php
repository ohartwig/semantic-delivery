<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Application\Configuration;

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
     * @param array<int, int>       $listIds         site language id => list id
     * @param list<int>             $parentPageIds
     * @param array<string, string> $subjectPatterns '' (default language) or ISO code => pattern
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
    ) {}

    /**
     * @param array<array-key, mixed> $settings the `semanticDelivery.digest` subtree
     */
    public static function fromSettings(array $settings): self
    {
        $listmonk = \is_array($settings['listmonk'] ?? null) ? $settings['listmonk'] : [];

        $subjects = [];
        foreach ($settings as $key => $value) {
            if (!\is_string($key) || !\is_scalar($value)) {
                continue;
            }
            if ('subject' === $key) {
                $subjects[''] = trim((string) $value);
            } elseif (1 === preg_match('/^subject([A-Z][a-z])$/', $key, $match)) {
                $subjects[strtolower($match[1])] = trim((string) $value);
            }
        }

        return new self(
            enabled: (bool) ($settings['enabled'] ?? false),
            weekday: self::intBetween($settings['weekday'] ?? null, 1, 7, self::DEFAULT_WEEKDAY),
            lookbackDays: self::intBetween($settings['lookbackDays'] ?? null, 1, 366, self::DEFAULT_LOOKBACK_DAYS),
            maxItems: self::intBetween($settings['maxItems'] ?? null, 1, 100, self::DEFAULT_MAX_ITEMS),
            listIds: self::parseListIds(self::string($settings['lists'] ?? '')),
            parentPageIds: self::parseUids(self::string($settings['parentPageIds'] ?? '')),
            subjectPatterns: array_filter($subjects, static fn(string $pattern): bool => '' !== $pattern),
            senderIdentity: self::string($settings['senderIdentity'] ?? ''),
            imprintPageUid: self::intBetween($settings['imprintPageUid'] ?? null, 0, PHP_INT_MAX, 0),
            privacyPageUid: self::intBetween($settings['privacyPageUid'] ?? null, 0, PHP_INT_MAX, 0),
            templatePath: self::string($settings['templatePath'] ?? ''),
            baseUrl: rtrim(self::string($listmonk['baseUrl'] ?? ''), '/'),
            apiUser: self::string($listmonk['apiUser'] ?? ''),
            templateId: self::intBetween($listmonk['templateId'] ?? null, 0, PHP_INT_MAX, 0),
        );
    }

    /**
     * The subject pattern for a language: its own (`subjectEn`), else the
     * default one (`subject`), else ''.
     */
    public function subjectPatternFor(string $languageCode, bool $isDefaultLanguage): string
    {
        if (!$isDefaultLanguage && isset($this->subjectPatterns[strtolower($languageCode)])) {
            return $this->subjectPatterns[strtolower($languageCode)];
        }

        return $isDefaultLanguage ? ($this->subjectPatterns[''] ?? '') : '';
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
        if ([] === $this->listIds) {
            $problems[] = 'semanticDelivery.digest.lists names no list (expected "<languageId>:<listId>, ...")';
        }

        return $problems;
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
