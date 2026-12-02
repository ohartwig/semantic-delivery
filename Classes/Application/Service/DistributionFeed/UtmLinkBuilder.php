<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Application\Service\DistributionFeed;

/**
 * Appends UTM campaign parameters to a link.
 *
 * Any `utm_*` parameter already on the link is replaced, every other query
 * parameter keeps its position and its exact encoding, and a fragment stays at
 * the end where browsers expect it. All four parameters are mandatory: a
 * link handed to a distribution target is always tagged, there is no "off".
 */
final class UtmLinkBuilder
{
    /** Longest value that ends up in `utm_content`, after sanitising. */
    private const MAX_CONTENT_LENGTH = 100;

    /**
     * Fallback `utm_content` for a page whose slug sanitises to nothing — the
     * site root, typically.
     */
    public const ROOT_CONTENT = 'home';

    /**
     * @throws \InvalidArgumentException when the link is not absolute http(s) or a parameter is empty
     */
    public function tag(string $url, string $source, string $medium, string $campaign, string $content): string
    {
        $parameters = [
            'utm_source' => trim($source),
            'utm_medium' => trim($medium),
            'utm_campaign' => trim($campaign),
            'utm_content' => trim($content),
        ];

        foreach ($parameters as $name => $value) {
            if ('' === $value) {
                throw new \InvalidArgumentException(sprintf('UTM parameter "%s" must not be empty', $name), 1764684001);
            }
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);
        if (!\is_string($scheme) || !\in_array(strtolower($scheme), ['http', 'https'], true) || !\is_string($host) || '' === $host) {
            throw new \InvalidArgumentException('Only absolute http(s) links can be tagged', 1764684002);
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

        $pairs = [];
        foreach (explode('&', $query) as $pair) {
            if ('' === $pair) {
                continue;
            }
            $name = strtolower(rawurldecode(explode('=', $pair, 2)[0]));
            if (str_starts_with($name, 'utm_')) {
                continue;
            }
            $pairs[] = $pair;
        }

        foreach ($parameters as $name => $value) {
            $pairs[] = $name . '=' . rawurlencode($value);
        }

        return $url . '?' . implode('&', $pairs) . $fragment;
    }

    /**
     * Turns a page slug (`/blog/Über uns`) into a value fit for `utm_content`
     * (`blog-ueber-uns`): lower case ASCII letters, digits and hyphens.
     */
    public function contentFromSlug(string $slug): string
    {
        $value = strtr(mb_strtolower(trim(rawurldecode($slug))), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($value, \Normalizer::FORM_D);
            if (\is_string($decomposed)) {
                $value = (string) preg_replace('/\p{Mn}+/u', '', $decomposed);
            }
        }

        $value = (string) preg_replace('/[^a-z0-9]+/', '-', $value);
        $value = trim($value, '-');

        if (\strlen($value) > self::MAX_CONTENT_LENGTH) {
            $value = rtrim(substr($value, 0, self::MAX_CONTENT_LENGTH), '-');
        }

        return '' === $value ? self::ROOT_CONTENT : $value;
    }
}
