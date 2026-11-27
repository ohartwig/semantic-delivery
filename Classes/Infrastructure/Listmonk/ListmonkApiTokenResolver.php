<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Infrastructure\Listmonk;

use Moselwal\SecretResolver\Application\Service\SecretResolverService;
use Moselwal\SecretResolver\Domain\ValueObject\SecretKey;

/**
 * The Listmonk API token, from the secret store — never from site settings.
 *
 * With moselwal/secret-resolver installed, the secret `listmonk_api_token`
 * goes through its cascade: the pod's secret broker, a file named by
 * LISTMONK_API_TOKEN_FILE, /run/secrets/listmonk_api_token. Without it, the
 * environment variable LISTMONK_API_TOKEN is read.
 */
final readonly class ListmonkApiTokenResolver
{
    public const string SECRET_NAME = 'listmonk_api_token';
    public const string ENVIRONMENT_VARIABLE = 'LISTMONK_API_TOKEN';

    /**
     * @param \Closure(string): (string|false)|null $environment reads an environment variable; getenv() by default
     */
    public function __construct(
        private ?SecretResolverService $secretResolver = null,
        private ?\Closure $environment = null,
    ) {}

    public function resolve(): ?string
    {
        if (null !== $this->secretResolver) {
            $value = $this->secretResolver->resolve(new SecretKey(self::SECRET_NAME));
        } else {
            $value = null !== $this->environment ? ($this->environment)(self::ENVIRONMENT_VARIABLE) : getenv(self::ENVIRONMENT_VARIABLE);
        }
        $value = \is_string($value) ? trim($value) : '';

        return '' === $value ? null : $value;
    }

    public function source(): string
    {
        return null !== $this->secretResolver
            ? 'secret "' . self::SECRET_NAME . '" (moselwal/secret-resolver)'
            : 'environment variable ' . self::ENVIRONMENT_VARIABLE;
    }
}
