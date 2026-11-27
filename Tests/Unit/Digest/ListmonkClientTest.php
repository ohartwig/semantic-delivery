<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Digest;

use Koh\SemanticDelivery\Domain\Model\Digest\DigestCampaign;
use Koh\SemanticDelivery\Infrastructure\Listmonk\ListmonkApiException;
use Koh\SemanticDelivery\Infrastructure\Listmonk\ListmonkClient;
use Koh\SemanticDelivery\Infrastructure\Listmonk\ListmonkClientFactory;
use Koh\SemanticDelivery\Tests\Unit\Infrastructure\Distribution\RequestFactoryDouble;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ListmonkClientTest extends TestCase
{
    use RequestFactoryDouble;

    private const TOKEN = 's3cr3t-token';

    /**
     * @param list<\GuzzleHttp\Psr7\Response|\Throwable> $queue
     */
    private function client(array $queue): ListmonkClient
    {
        return (new ListmonkClientFactory($this->factoryReplaying($queue)))->create('http://listmonk.svc:9000/', 'digest', self::TOKEN);
    }

    private function campaign(): DigestCampaign
    {
        return new DigestCampaign('digest-2026-kw48-de', 'Woche 48: Neu', 1, 100, '<html>{{ UnsubscribeURL }}</html>', 'text {{ UnsubscribeURL }}');
    }

    #[Test]
    public function aDraftIsCreatedWithTheDocumentedPayload(): void
    {
        $client = $this->client([$this->reply(200, ['data' => ['id' => 7, 'status' => 'draft']])]);

        self::assertSame(7, $client->createDraft($this->campaign()));
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('http://listmonk.svc:9000/api/campaigns', $this->requests[0]['uri']);
        self::assertSame('token digest:' . self::TOKEN, $this->requests[0]['options']['headers']['Authorization']);
        self::assertSame([
            'name' => 'digest-2026-kw48-de',
            'subject' => 'Woche 48: Neu',
            'lists' => [1],
            'type' => 'regular',
            'content_type' => 'html',
            'body' => '<html>{{ UnsubscribeURL }}</html>',
            'altbody' => 'text {{ UnsubscribeURL }}',
            'template_id' => 100,
            'messenger' => 'email',
            'tags' => ['digest'],
        ], $this->sentJson());
    }

    #[Test]
    public function theClientNeverTouchesStatusTestOrSchedule(): void
    {
        $client = $this->client([
            $this->reply(200, ['data' => ['results' => [], 'total' => 0]]),
            $this->reply(200, ['data' => ['id' => 7]]),
        ]);
        $client->campaignExists('x');
        $client->createDraft($this->campaign());

        foreach ($this->requests as $request) {
            self::assertDoesNotMatchRegularExpression('#/(status|test|schedule)\b#', $request['uri']);
            self::assertContains($request['method'], ['GET', 'POST']);
        }
        self::assertArrayNotHasKey('send_at', $this->sentJson(1));
        self::assertArrayNotHasKey('status', $this->sentJson(1));
    }

    #[Test]
    public function anExistingNameIsFoundOnALaterPageAndInAnyStatus(): void
    {
        $page = static fn(int $from, int $count): array => array_map(
            static fn(int $i): array => ['id' => $i, 'name' => 'other-' . $i, 'status' => 'finished'],
            range($from, $from + $count - 1),
        );
        $client = $this->client([
            $this->reply(200, ['data' => ['results' => $page(1, 100), 'total' => 150]]),
            $this->reply(200, ['data' => ['results' => [...$page(101, 49), ['id' => 150, 'name' => 'digest-2026-kw48-de', 'status' => 'cancelled']], 'total' => 150]]),
        ]);

        self::assertTrue($client->campaignExists('digest-2026-kw48-de'));
        self::assertCount(2, $this->requests);
        self::assertStringContainsString('page=2', $this->requests[1]['uri']);
        self::assertStringContainsString('no_body=true', $this->requests[1]['uri']);
    }

    #[Test]
    public function aSimilarNameIsNotTheSameCampaign(): void
    {
        $client = $this->client([$this->reply(200, ['data' => ['results' => [['name' => 'digest-2026-kw48-de-copy'], ['name' => 'DIGEST-2026-KW48-DE']], 'total' => 2]])]);

        self::assertFalse($client->campaignExists('digest-2026-kw48-de'));
        self::assertCount(1, $this->requests);
    }

    #[Test]
    public function anHttpErrorThrowsWithoutTheToken(): void
    {
        $client = $this->client([$this->reply(403, ['message' => 'Permission denied: campaigns:manage'])]);

        try {
            $client->createDraft($this->campaign());
            self::fail('no exception');
        } catch (ListmonkApiException $e) {
            self::assertSame('Listmonk API POST /api/campaigns returned HTTP 403: Permission denied: campaigns:manage', $e->getMessage());
            self::assertStringNotContainsString(self::TOKEN, $e->getMessage());
        }
    }

    #[Test]
    public function aTransportErrorThrowsWithoutDetails(): void
    {
        $client = $this->client([new \RuntimeException('cURL error 7 token digest:' . self::TOKEN)]);

        try {
            $client->campaignExists('x');
            self::fail('no exception');
        } catch (ListmonkApiException $e) {
            self::assertStringNotContainsString(self::TOKEN, $e->getMessage());
            self::assertStringStartsWith('Listmonk API GET /api/campaigns failed', $e->getMessage());
        }
    }

    #[Test]
    public function anAnswerWithoutDataIsAnError(): void
    {
        $this->expectException(ListmonkApiException::class);
        $this->client([$this->reply(200, 'not json')])->campaignExists('x');
    }

    #[Test]
    public function aCreateWithoutIdIsAnError(): void
    {
        $this->expectException(ListmonkApiException::class);
        $this->client([$this->reply(200, ['data' => []])])->createDraft($this->campaign());
    }
}
