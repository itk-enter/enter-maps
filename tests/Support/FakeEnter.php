<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A fake Enter for tests. It answers /sources.json and the entities of each
 * data set from arrays, and the metadata of the models from the files in
 * tests/Fixtures/models/v1. It records the requests.
 *
 * Example:
 *
 *     $enter = new FakeEnter();
 *     $enter->dataSets = [['id' => 'toilets', 'title' => 'Toilets', 'model' => 'PublicToilet', 'context_url' => 'https://example.com/context.jsonld']];
 *     $enter->features['toilets'] = [FakeEnter::feature('urn:1')];
 *     $client = $enter->client();
 */
final class FakeEnter
{
    /**
     * The metadata files that /models/v1/{Model}.json gives.
     */
    public const string METADATA_DIR = __DIR__.'/../Fixtures/models/v1';

    /**
     * The items of /sources.json.
     *
     * @var array<mixed>
     */
    public array $dataSets = [];

    /**
     * Metadata that replaces the file of a model, with the name of the model as key.
     *
     * @var array<string, array<mixed>>
     */
    public array $models = [];

    /**
     * The features of each data set, with the data set ID as key.
     *
     * @var array<string, list<array<mixed>>>
     */
    public array $features = [];

    /**
     * If true, each request fails with HTTP 500.
     */
    public bool $down = false;

    /**
     * The IDs of the data sets whose entities fail with HTTP 500.
     *
     * @var list<string>
     */
    public array $failingDataSets = [];

    /**
     * The URLs of the requests, in the order that they came.
     *
     * @var list<string>
     */
    public array $requests = [];

    /**
     * The options of the requests, in the order that they came.
     *
     * @var list<array<mixed>>
     */
    public array $options = [];

    public function client(): MockHttpClient
    {
        return new MockHttpClient($this->respond(...), 'http://enter.example');
    }

    /**
     * Makes a GeoJSON feature with the properties that the broker adds.
     *
     * @param array<string, mixed> $properties
     *
     * @return array<mixed>
     */
    public static function feature(string $id, array $properties = []): array
    {
        return [
            'type' => 'Feature',
            'id' => $id,
            'geometry' => ['type' => 'Point', 'coordinates' => [10.2, 56.15]],
            'properties' => [...$properties, 'location' => ['type' => 'Point'], 'source' => 'https://harvest.example'],
        ];
    }

    /**
     * @param array<mixed> $options
     */
    private function respond(string $method, string $url, array $options): MockResponse
    {
        $this->requests[] = $url;
        $this->options[] = $options;

        if ($this->down) {
            return new MockResponse('', ['http_code' => 500]);
        }

        $path = parse_url($url, \PHP_URL_PATH);
        if ('/sources.json' === $path) {
            return new MockResponse(json_encode($this->dataSets, \JSON_THROW_ON_ERROR));
        }

        // The metadata of the models, from copies of the files on staging.
        if (\is_string($path) && 1 === preg_match('#^/models/v1/([A-Za-z]+)\.json$#', $path, $model)) {
            if (isset($this->models[$model[1]])) {
                return new MockResponse(json_encode($this->models[$model[1]], \JSON_THROW_ON_ERROR));
            }
            $file = self::METADATA_DIR.'/'.$model[1].'.json';

            return is_file($file) ? new MockResponse((string) file_get_contents($file)) : new MockResponse('', ['http_code' => 404]);
        }

        if ('/ngsi-ld/v1/entities' === $path) {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            $dataSetId = preg_match('/^sourceId=="([^"]+)"/', (string) ($query['q'] ?? ''), $matches) ? $matches[1] : '';
            if (\in_array($dataSetId, $this->failingDataSets, true)) {
                return new MockResponse('', ['http_code' => 500]);
            }
            $limit = (int) ($query['limit'] ?? 0);
            $offset = (int) ($query['offset'] ?? 0);
            $features = $this->features[$dataSetId] ?? [];
            $page = \array_slice($features, $offset, $limit);

            // With count=true, the broker gives the number of entities in a header.
            $headers = [];
            if ('true' === ($query['count'] ?? null)) {
                $headers['NGSILD-Results-Count'] = (string) \count($features);
            }

            // The broker links the next page in the Link header, as Scorpio does.
            if ($limit > 0 && $offset + $limit < \count($features)) {
                $next = '/ngsi-ld/v1/entities?'.http_build_query([...$query, 'offset' => $offset + $limit]);
                $headers['Link'] = \sprintf('<%s>;rel="next";type="application/ld+json"', $next);
            }

            return new MockResponse(
                json_encode(['type' => 'FeatureCollection', 'features' => $page], \JSON_THROW_ON_ERROR),
                ['response_headers' => $headers],
            );
        }

        return new MockResponse('', ['http_code' => 404]);
    }
}
