<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model;

final readonly class DistributionResult
{
    public function __construct(
        public bool $success,
        public string $externalId = '',
        public string $externalUrl = '',
        public string $error = '',
    ) {}

    /**
     * The URL comes out of the platform's answer and is rendered as a link in
     * the backend, so anything but https (javascript:, data:, …) is dropped.
     */
    public static function success(string $externalId = '', string $externalUrl = ''): self
    {
        $isHttps = 1 === preg_match('#^https://[^\s/]#i', $externalUrl) && false !== parse_url($externalUrl);

        return new self(true, $externalId, $isHttps ? $externalUrl : '');
    }

    public static function failure(string $error): self
    {
        return new self(false, error: $error);
    }
}
