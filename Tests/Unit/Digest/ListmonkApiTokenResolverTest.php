<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Digest;

use Koh\SemanticDelivery\Infrastructure\Listmonk\ListmonkApiTokenResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ListmonkApiTokenResolverTest extends TestCase
{
    /**
     * Stands in for SecretResolverService::resolve(SecretKey): ?string.
     */
    private function secretResolver(?string $value): object
    {
        return new class ($value) {
            /** @var list<object> */
            public array $asked = [];

            public function __construct(private readonly ?string $value) {}

            public function resolve(object $key): ?string
            {
                $this->asked[] = $key;

                return $this->value;
            }
        };
    }

    private static function key(): \Closure
    {
        return static fn(string $name): object => (object) ['name' => $name];
    }

    #[Test]
    public function theSecretResolverIsAskedForListmonkApiToken(): void
    {
        $store = $this->secretResolver("  from-the-store\n");
        $resolver = new ListmonkApiTokenResolver($store, self::key(), static fn(): string => 'from-env');

        self::assertSame('from-the-store', $resolver->resolve());
        self::assertEquals([(object) ['name' => 'listmonk_api_token']], $store->asked);
        self::assertStringContainsString('listmonk_api_token', $resolver->source());
    }

    #[Test]
    public function aMissingSecretIsNullAndDoesNotFallBackToTheEnvironment(): void
    {
        $resolver = new ListmonkApiTokenResolver($this->secretResolver(null), self::key(), static fn(): string => 'from-env');

        self::assertNull($resolver->resolve());
    }

    #[Test]
    public function withoutTheKeyClassNothingIsAsked(): void
    {
        $store = $this->secretResolver('x');
        $resolver = new ListmonkApiTokenResolver($store, static fn(): ?object => null);

        self::assertNull($resolver->resolve());
        self::assertSame([], $store->asked);
    }

    #[Test]
    public function withoutTheSecretResolverTheEnvironmentIsRead(): void
    {
        $read = [];
        $resolver = new ListmonkApiTokenResolver(null, null, static function (string $name) use (&$read): string {
            $read[] = $name;

            return 'from-env';
        });

        self::assertSame('from-env', $resolver->resolve());
        self::assertSame(['LISTMONK_API_TOKEN'], $read);
        self::assertStringContainsString('LISTMONK_API_TOKEN', $resolver->source());
        self::assertNull((new ListmonkApiTokenResolver(null, null, static fn(): bool => false))->resolve());
    }
}
