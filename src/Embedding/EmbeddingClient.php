<?php

declare(strict_types=1);

namespace WickedByte\App\Embedding;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\RequestOptions;

final readonly class EmbeddingClient implements EmbeddingClientInterface
{
    public function __construct(
        private string $baseUrl,
        #[\SensitiveParameter]
        private string $apiKey,
        private string $model,
        private ClientInterface $client = new Client(),
    ) {}

    /**
     * @return list<float>
     */
    public function fetch(string $input): array
    {
        $response = $this->client->request('POST', \rtrim($this->baseUrl, '/') . '/embeddings', [
            RequestOptions::HEADERS => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Accept' => 'application/json',
            ],
            RequestOptions::JSON => [
                'model' => $this->model,
                'input' => $input,
            ],
        ]);

        $payload = \json_decode((string) $response->getBody(), true, flags: \JSON_THROW_ON_ERROR);

        if (!\is_array($payload) || !isset($payload['data']) || !\is_array($payload['data']) || !isset($payload['data'][0]) || !\is_array($payload['data'][0])) {
            throw new \RuntimeException('Embeddings response missing data list.');
        }

        $embedding = $payload['data'][0]['embedding'] ?? null;
        if (!\is_array($embedding)) {
            throw new \RuntimeException('Embeddings response missing data[0].embedding.');
        }

        $result = [];
        foreach ($embedding as $value) {
            if (!\is_int($value) && !\is_float($value)) {
                throw new \RuntimeException('Embeddings response contains non-numeric value.');
            }
            $result[] = (float) $value;
        }

        return $result;
    }
}
