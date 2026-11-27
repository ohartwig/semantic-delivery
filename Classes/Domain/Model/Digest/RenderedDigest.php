<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model\Digest;

final readonly class RenderedDigest
{
    public function __construct(
        public string $html,
        public string $text,
    ) {}
}
