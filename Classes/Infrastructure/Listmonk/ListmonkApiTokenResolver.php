<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Infrastructure\Listmonk;

/**
 * The Listmonk API token, from the secret store — never from site settings.
 *
 * With moselwal/secret-resolver installed, the secret `listmonk_api_token`
 * goes through its cascade: the pod's secret broker, a file named by
 * LISTMONK_API_TOKEN_FILE, /run/secrets/listmonk_api_token. Without it, the
 * environment variable LISTMONK_API_TOKEN is read.
 *
 * The secret resolver is a suggestion, not a requirement: it needs a newer
 * PHP than this package does. So it is referenced by name only — Services.yaml
 * passes its service as an optional reference, null when it is not installed.
 */
final readonly class ListmonkApiTokenResolver
{
    public const string SECRET_NAME = 'listmonk_api_token';
    public const string ENVIRONMENT_VARIABLE = 'LISTMONK_API_TOKEN';
    public const string SECRET_KEY_CLASS = 'Moselwal\\SecretResolver\\Domain\\ValueObject\\SecretKey';

    /**
     * @param object|null                           $secretResolver Moselwal\SecretResolver\Application\Service\SecretResolverService
     * @param \Closure(string): (object|null)|null  $secretKey      builds its key object; the SecretKey value object by default
     * @param \Closure(string): (string|false)|null $environment    reads an environment variable; getenv() by default
     */
    public function __construct(
        private ?object $secretResolver = null,
        private ?\Closure $secretKey = null,
        private ?\Closure $environment = null,
    ) {}

    public function resolve(): ?string
    {
        if (null !== $this->secretResolver) {
            $value = $this->fromSecretResolver($this->secretResolver);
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

    private function fromSecretResolver(object $resolver): mixed
    {
        $key = null !== $this->secretKey ? ($this->secretKey)(self::SECRET_NAME) : self::secretKey(self::SECRET_NAME);
        if (null === $key || !method_exists($resolver, 'resolve')) {
            return null;
        }

        return $resolver->resolve($key);
    }

    private static function secretKey(string $name): ?object
    {
        $class = self::SECRET_KEY_CLASS;

        return class_exists($class) ? new $class($name) : null;
    }
}
