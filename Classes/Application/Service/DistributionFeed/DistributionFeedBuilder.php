<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Application\Service\DistributionFeed;

use Koh\SemanticDelivery\Application\Configuration\DistributionTargets;
use Koh\SemanticDelivery\Domain\Model\DistributionFeed;
use Koh\SemanticDelivery\Domain\Model\DistributionFeedPage;
use Koh\SemanticDelivery\Domain\Model\DistributionTarget;

/**
 * Turns the ticked pages of a site into the distribution feed document.
 *
 * Contract (version 1) — the system that posts builds against exactly this:
 *
 *   {"version":1,"generated":"<ISO 8601>","site":"<site base URL>","posts":[
 *     {"id":"<site>:<pageUid>:<languageId>","pageUid":12,"language":"de",
 *      "url":"<canonical>","title":"…","imageUrl":"<absolute URL>|null",
 *      "modified":"<ISO 8601>",
 *      "targets":{"<target key>":{"summary":"…","linkUrl":"<canonical + UTM>"}}}]}
 *
 * A post is listed while at least one known target is ticked and has a text;
 * a target missing from a post, or a post missing from the feed, means the
 * consumer withdraws it there. Posts are sorted newest `modified` first.
 */
final readonly class DistributionFeedBuilder
{
    public const VERSION = 1;

    public function __construct(
        private TeaserSummary $summary = new TeaserSummary(),
        private UtmLinkBuilder $utmLinkBuilder = new UtmLinkBuilder(),
    ) {}

    /**
     * @param list<DistributionFeedPage>                $pages
     * @param array<string, array<string, mixed>|mixed> $utmOverrides target key => ['utmSource' => …, 'utmMedium' => …, 'utmCampaign' => …];
     *                                                                empty or missing values fall back to the target's default
     */
    public function build(string $siteIdentifier, string $siteBase, array $pages, int $now, array $utmOverrides = []): DistributionFeed
    {
        $posts = [];
        $lastModified = 0;

        foreach ($pages as $page) {
            $targets = $this->targetsOf($page, $utmOverrides);
            if ([] === $targets) {
                continue;
            }

            $posts[] = [
                'id' => $siteIdentifier . ':' . $page->pageUid . ':' . $page->languageId,
                'pageUid' => $page->pageUid,
                'language' => $page->languageCode,
                'url' => $page->url,
                'title' => $page->title,
                'imageUrl' => $page->imageUrl,
                'modified' => self::isoDate($page->modified),
                'targets' => $targets,
                '_modified' => $page->modified,
            ];
            $lastModified = max($lastModified, $page->modified);
        }

        usort($posts, static fn(array $a, array $b): int => [$b['_modified'], $a['id']] <=> [$a['_modified'], $b['id']]);

        $posts = array_map(static function (array $post): array {
            unset($post['_modified']);

            return $post;
        }, $posts);

        return new DistributionFeed(
            document: [
                'version' => self::VERSION,
                'generated' => self::isoDate($now),
                'site' => $siteBase,
                'posts' => $posts,
            ],
            lastModified: $lastModified,
        );
    }

    /**
     * @param array<string, array<string, mixed>|mixed> $utmOverrides
     *
     * @return array<string, array{summary: string, linkUrl: string}>
     */
    private function targetsOf(DistributionFeedPage $page, array $utmOverrides): array
    {
        if (1 !== preg_match('#^https?://[^/?\#]+#i', $page->url)) {
            return [];
        }

        $targets = [];
        foreach (DistributionTargets::all() as $key => $target) {
            if (!\in_array($key, $page->targets, true)) {
                continue;
            }

            $summary = $this->summary->resolve(
                $page->ownTexts[$target->textField] ?? '',
                $page->abstract,
                $page->description,
                $target->maxTextLength,
            );
            if ('' === $summary) {
                continue;
            }

            $override = \is_array($utmOverrides[$key] ?? null) ? $utmOverrides[$key] : [];
            $targets[$key] = [
                'summary' => $summary,
                'linkUrl' => $this->linkUrl($page, $target, $override),
            ];
        }

        return $targets;
    }

    /**
     * @param array<mixed> $override
     */
    private function linkUrl(DistributionFeedPage $page, DistributionTarget $target, array $override): string
    {
        $slug = '' !== $page->slug ? $page->slug : (string) parse_url($page->url, PHP_URL_PATH);

        return $this->utmLinkBuilder->tag(
            $page->url,
            self::orDefault($override['utmSource'] ?? null, $target->utmSource),
            self::orDefault($override['utmMedium'] ?? null, $target->utmMedium),
            self::orDefault($override['utmCampaign'] ?? null, $target->utmCampaign),
            $this->utmLinkBuilder->contentFromSlug($slug),
        );
    }

    private static function orDefault(mixed $value, string $default): string
    {
        $value = \is_string($value) ? trim($value) : '';

        return '' === $value ? $default : $value;
    }

    private static function isoDate(int $timestamp): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $timestamp);
    }
}
