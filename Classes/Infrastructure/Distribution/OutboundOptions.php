<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Infrastructure\Distribution;

/**
 * The options every request to a platform carries.
 *
 * No redirects: the target was fixed or checked before the request, and a
 * redirect would take the credentials and the content to a host nobody
 * checked. TYPO3's client follows up to five by default.
 */
final class OutboundOptions
{
    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public static function with(array $options): array
    {
        return [
            'allow_redirects' => false,
            'connect_timeout' => 5,
            'timeout' => 15,
        ] + $options;
    }
}
