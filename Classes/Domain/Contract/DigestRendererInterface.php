<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Contract;

use Koh\SemanticDelivery\Domain\Model\Digest\DigestIssue;
use Koh\SemanticDelivery\Domain\Model\Digest\RenderedDigest;

interface DigestRendererInterface
{
    /**
     * @param string $templatePath an EXT: path to a Fluid template; empty = the built-in one
     */
    public function render(DigestIssue $issue, string $templatePath = ''): RenderedDigest;
}
