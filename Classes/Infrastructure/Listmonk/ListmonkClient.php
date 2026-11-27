<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Infrastructure\Listmonk;

use Koh\SemanticDelivery\Domain\Contract\CampaignGatewayInterface;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestCampaign;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * The two Listmonk API calls the digest makes: list campaigns, create one.
 *
 * Listmonk creates every campaign as a draft. This client has no call that
 * changes a status, schedules, tests or sends, and the API user it runs as
 * is not meant to hold `campaigns:send` either.
 *
 * Errors throw ListmonkApiException with the method, path and HTTP status —
 * never the Authorization header, which carries the token.
 */
final readonly class ListmonkClient implements CampaignGatewayInterface
{
    private const int PER_PAGE = 100;
    private const int MAX_PAGES = 100;
    private const int TIMEOUT = 20;

    public function __construct(
        private RequestFactory $requestFactory,
        private string $baseUrl,
        private string $apiUser,
        #[\SensitiveParameter]
        private string $token,
    ) {}

    /**
     * Pages through every campaign, whatever its status, and compares the
     * names exactly. The API's `query` parameter is a full-text match and
     * not a reliable equality test, and a digest that ran twice must find
     * its first draft.
     */
    public function campaignExists(string $name): bool
    {
        for ($page = 1; $page <= self::MAX_PAGES; ++$page) {
            $data = $this->call('GET', '/api/campaigns?' . http_build_query([
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'no_body' => 'true',
                'order_by' => 'created_at',
                'order' => 'desc',
            ]));
            $results = \is_array($data['results'] ?? null) ? $data['results'] : [];
            foreach ($results as $campaign) {
                if (\is_array($campaign) && ($campaign['name'] ?? null) === $name) {
                    return true;
                }
            }
            $total = \is_numeric($data['total'] ?? null) ? (int) $data['total'] : 0;
            if (\count($results) < self::PER_PAGE || $page * self::PER_PAGE >= $total) {
                return false;
            }
        }

        throw new ListmonkApiException('Listmonk lists more campaigns than the digest pages through', 1764230301);
    }

    public function createDraft(DigestCampaign $campaign): int
    {
        $data = $this->call('POST', '/api/campaigns', [
            'name' => $campaign->name,
            'subject' => $campaign->subject,
            'lists' => [$campaign->listId],
            'type' => 'regular',
            'content_type' => 'html',
            'body' => $campaign->htmlBody,
            'altbody' => $campaign->textBody,
            'template_id' => $campaign->templateId,
            'messenger' => 'email',
            'tags' => $campaign->tags,
        ]);
        $id = $data['id'] ?? null;
        if (!\is_int($id) || $id < 1) {
            throw new ListmonkApiException('Listmonk created the campaign but returned no id', 1764230302);
        }

        return $id;
    }

    /**
     * @param array<string, mixed>|null $json
     *
     * @return array<array-key, mixed> the `data` member of the response
     */
    private function call(string $method, string $pathAndQuery, ?array $json = null): array
    {
        $path = (string) strtok($pathAndQuery, '?');
        $options = [
            'headers' => [
                'Authorization' => 'token ' . $this->apiUser . ':' . $this->token,
                'Accept' => 'application/json',
            ],
            'http_errors' => false,
            'timeout' => self::TIMEOUT,
            'allow_redirects' => false,
        ];
        if (null !== $json) {
            $options['headers']['Content-Type'] = 'application/json';
            $options['body'] = json_encode($json, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        try {
            $response = $this->requestFactory->request($this->baseUrl . $pathAndQuery, $method, $options);
        } catch (\Throwable $e) {
            // The exception message of the HTTP client names the URL, not the
            // headers; still, only its class is passed on.
            throw new ListmonkApiException(\sprintf('Listmonk API %s %s failed: %s', $method, $path, $e::class), 1764230303, $e);
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new ListmonkApiException(\sprintf('Listmonk API %s %s returned HTTP %d%s', $method, $path, $status, self::errorMessage($response)), 1764230304);
        }

        $decoded = json_decode((string) $response->getBody(), true);
        if (!\is_array($decoded) || !\is_array($decoded['data'] ?? null)) {
            throw new ListmonkApiException(\sprintf('Listmonk API %s %s returned no data object', $method, $path), 1764230305);
        }

        return $decoded['data'];
    }

    /**
     * Listmonk answers errors with {"message": "..."}; the message is passed
     * on, shortened and on one line.
     */
    private static function errorMessage(ResponseInterface $response): string
    {
        $decoded = json_decode((string) $response->getBody(), true);
        $message = \is_array($decoded) && \is_string($decoded['message'] ?? null) ? $decoded['message'] : '';
        $message = trim((string) preg_replace('/\s+/', ' ', $message));

        return '' === $message ? '' : ': ' . mb_substr($message, 0, 200);
    }
}
