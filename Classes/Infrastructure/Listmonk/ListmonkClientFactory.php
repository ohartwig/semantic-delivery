<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Infrastructure\Listmonk;

use TYPO3\CMS\Core\Http\RequestFactory;

final readonly class ListmonkClientFactory
{
    public function __construct(
        private RequestFactory $requestFactory,
    ) {}

    public function create(string $baseUrl, string $apiUser, #[\SensitiveParameter] string $token): ListmonkClient
    {
        return new ListmonkClient($this->requestFactory, rtrim($baseUrl, '/'), $apiUser, $token);
    }
}
