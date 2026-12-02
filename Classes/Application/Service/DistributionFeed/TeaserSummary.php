<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Application\Service\DistributionFeed;

/**
 * Picks and trims the text a distribution target posts.
 *
 * The editor's own text for the target wins; if it is empty, the page
 * abstract, then the page description. Whatever is chosen is cut to the
 * target's limit: at the last sentence end that fits, or — when not even the
 * first sentence fits — at the last word boundary, followed by an ellipsis.
 */
final class TeaserSummary
{
    private const ELLIPSIS = '…';

    public function resolve(string $ownText, string $abstract, string $description, int $limit): string
    {
        foreach ([$ownText, $abstract, $description] as $candidate) {
            $text = $this->normalise($candidate);
            if ('' !== $text) {
                return $this->truncate($text, $limit);
            }
        }

        return '';
    }

    public function truncate(string $text, int $limit): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        $window = mb_substr($text, 0, $limit);

        // The next character decides whether the window itself ends a sentence.
        $next = mb_substr($text, $limit, 1);
        if (1 === preg_match('/[.!?…]["\'»«“”)]*$/u', $window) && 1 === preg_match('/^\s$/u', $next)) {
            return $window;
        }

        if (preg_match_all('/[.!?…]["\'»«“”)]*(?=\s)/u', $window, $matches, PREG_OFFSET_CAPTURE) > 0) {
            $last = $matches[0][\count($matches[0]) - 1];
            $end = $last[1] + \strlen($last[0]);

            return rtrim(substr($window, 0, $end));
        }

        $cut = mb_substr($text, 0, $limit - mb_strlen(self::ELLIPSIS));
        $space = mb_strrpos($cut, ' ');
        if (false !== $space && $space > 0) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut, " \t\n\r\0\x0B,;:-–—") . self::ELLIPSIS;
    }

    private function normalise(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Keep paragraph breaks, collapse everything else.
        $text = (string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
        $text = (string) preg_replace('/ *\R */u', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }
}
