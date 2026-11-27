<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Digest;

use Koh\SemanticDelivery\Infrastructure\Listmonk\ListmonkApiTokenResolver;
use Moselwal\SecretResolver\Application\Service\SecretResolverService;
use Moselwal\SecretResolver\Domain\Contract\SecretProviderInterface;
use Moselwal\SecretResolver\Domain\ValueObject\SecretKey;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ListmonkApiTokenResolverTest extends TestCase
{
    #[Test]
    public function theSecretResolverIsAskedForListmonkApiToken(): void
    {
        $asked = [];
        $provider = $this->createStub(SecretProviderInterface::class);
        $provider->method('supports')->willReturn(true);
        $provider->method('resolve')->willReturnCallback(static function (SecretKey $key) use (&$asked): string {
            $asked[] = $key->lowerCase;

            return "  from-the-store\n";
        });
        $resolver = new ListmonkApiTokenResolver(new SecretResolverService([$provider]), static fn(): string => 'from-env');

        self::assertSame('from-the-store', $resolver->resolve());
        self::assertSame(['listmonk_api_token'], $asked);
        self::assertStringContainsString('listmonk_api_token', $resolver->source());
    }

    #[Test]
    public function aMissingSecretIsNullAndDoesNotFallBackToTheEnvironment(): void
    {
        $resolver = new ListmonkApiTokenResolver(new SecretResolverService([]), static fn(): string => 'from-env');

        self::assertNull($resolver->resolve());
    }

    #[Test]
    public function withoutTheSecretResolverTheEnvironmentIsRead(): void
    {
        $read = [];
        $resolver = new ListmonkApiTokenResolver(null, static function (string $name) use (&$read): string {
            $read[] = $name;

            return 'from-env';
        });

        self::assertSame('from-env', $resolver->resolve());
        self::assertSame(['LISTMONK_API_TOKEN'], $read);
        self::assertNull((new ListmonkApiTokenResolver(null, static fn(): bool => false))->resolve());
    }
}
