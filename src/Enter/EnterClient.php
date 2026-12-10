<?php

declare(strict_types=1);

namespace App\Enter;

use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads the data sets and their entities from Enter.
 *
 * The broker of Enter returns at most 1000 entities for each request, so
 * getFeatures() reads the entities page by page, as the broker links them.
 */
final readonly class EnterClient
{
    public const int PAGE_SIZE = 1000;

    private const string ENTITIES_PATH = '/ngsi-ld/v1/entities';

    /**
     * The form of the path of a metadata file. Enter Maps requests only paths
     * of this form, on the base URI of Enter.
     */
    public const string METADATA_PATH_PATTERN = '#^/models/v\d+/[A-Za-z][A-Za-z0-9]*\.json$#';

    /**
     * Stops a broker that always links a next page. 100 pages is 100 000 entities.
     */
    public const int MAX_PAGES = 100;

    /**
     * The broker adds these properties. "location" repeats the geometry, and
     * "source" is the internal URL of the harvest. A map does not use them.
     */
    private const array REMOVED_PROPERTIES = ['location', 'source'];

    public function __construct(
        #[Target('enter.client')]
        private HttpClientInterface $client,
    ) {
    }

    /**
     * Gets the data sets that Enter lists in /sources.json. Items without an
     * ID or a title are left out.
     *
     * @return array<string, DataSet> the data sets, with the ID as key
     *
     * @throws EnterUnavailableException
     */
    public function getDataSets(): array
    {
        [$items] = $this->get('/sources.json', []);
        if (!array_is_list($items)) {
            throw new EnterUnavailableException('Enter returned a /sources.json that is not a list.');
        }

        $dataSets = [];
        foreach ($items as $item) {
            if (!\is_array($item) || !\is_string($item['id'] ?? null) || !\is_string($item['title'] ?? null)) {
                continue;
            }

            $dataSets[$item['id']] = new DataSet(
                id: $item['id'],
                title: $item['title'],
                model: \is_string($item['model'] ?? null) ? $item['model'] : null,
                contextUrl: \is_string($item['context_url'] ?? null) ? $item['context_url'] : null,
                modelVersion: \is_string($item['model_version'] ?? null) ? $item['model_version'] : null,
                metadataPath: $this->metadataPath($item['metadata_url'] ?? null),
            );
        }

        return $dataSets;
    }

    /**
     * Gets the metadata of a data model: its attributes as JSON Schema.
     *
     * @param string $path the path of the metadata, from DataSet::$metadataPath
     *
     * @return array<mixed> the decoded metadata
     *
     * @throws \InvalidArgumentException if the path does not have the form of METADATA_PATH_PATTERN
     * @throws EnterUnavailableException
     */
    public function getModelMetadata(string $path): array
    {
        if (1 !== preg_match(self::METADATA_PATH_PATTERN, $path)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not the path of a metadata file.', $path));
        }

        return $this->get($path, [])[0];
    }

    /**
     * Gets the path from the "metadata_url" of a data set. getModelMetadata()
     * then requests this path on ENTER_BASE_URI. Enter Maps does not request
     * the URL itself, for these reasons:
     *
     * - The URL has the public host of Enter. Enter Maps talks to Enter on
     *   ENTER_BASE_URI, for example the internal host enter-nginx-1.
     * - The client "enter.client" adds ENTER_BASIC_AUTH only to requests on
     *   ENTER_BASE_URI. On staging, a request to the public host gets 401.
     * - The URL comes from the data of Enter. Enter Maps does not request a
     *   URL from data. Only a path of the form of METADATA_PATH_PATTERN is
     *   accepted, so a bad /sources.json cannot make the server request
     *   another address.
     *
     * @return string|null the path, or null if there is no URL or the path does not have the form of METADATA_PATH_PATTERN
     */
    private function metadataPath(mixed $url): ?string
    {
        if (!\is_string($url)) {
            return null;
        }

        $path = parse_url($url, \PHP_URL_PATH);

        return \is_string($path) && 1 === preg_match(self::METADATA_PATH_PATTERN, $path) ? $path : null;
    }

    /**
     * Gets all the entities of a data set as GeoJSON features.
     *
     * The method reads the pages that the broker links with rel="next" in the
     * Link header, until a page has no next page.
     *
     * @param Cql2Filter|null $filter a filter that the entities must also match
     *
     * @return list<array<mixed>>
     *
     * @throws EnterUnavailableException
     */
    public function getFeatures(DataSet $dataSet, ?Cql2Filter $filter): array
    {
        [$query, $headers] = $this->entitiesRequest($dataSet, $filter, self::PAGE_SIZE);

        $features = [];
        for ($page = 0; $page < self::MAX_PAGES; ++$page) {
            [$pageFeatures, $responseHeaders] = $this->getPage($dataSet, $query, $headers);
            array_push($features, ...$pageFeatures);

            $query = $this->nextPage($responseHeaders['link'] ?? []);
            if (null === $query) {
                return $features;
            }
        }

        throw new EnterUnavailableException(\sprintf('Enter returned more than %d pages of entities of "%s".', self::MAX_PAGES, $dataSet->id));
    }

    /**
     * Gets the first entities of a data set, in one request. The builder uses
     * them to suggest the paths of the properties.
     *
     * @return list<array<mixed>> GeoJSON features, $limit or fewer
     *
     * @throws EnterUnavailableException
     */
    public function getSample(DataSet $dataSet, int $limit): array
    {
        [$query, $headers] = $this->entitiesRequest($dataSet, null, $limit);

        return $this->getPage($dataSet, $query, $headers)[0];
    }

    /**
     * Counts the entities of each data set. The broker gives the number in the
     * NGSILD-Results-Count header. The requests run at the same time.
     *
     * Each request gets one entity, not zero. Scorpio can give a count of 0
     * for a request with limit=0, also if the data set has entities. If the
     * count is 0 but the response has an entity, the count is not correct,
     * and the method gives null.
     *
     * @param list<DataSet> $dataSets
     *
     * @return array<string, int|null> the number for each data set ID, or null if Enter did not give a correct number
     */
    public function countEntities(array $dataSets): array
    {
        $responses = [];
        foreach ($dataSets as $dataSet) {
            [$query, $headers] = $this->entitiesRequest($dataSet, null, 1);
            $responses[$dataSet->id] = $this->client->request('GET', self::ENTITIES_PATH, [
                'query' => [...$query, 'count' => 'true'],
                'headers' => $headers,
            ]);
        }

        $counts = [];
        foreach ($responses as $id => $response) {
            try {
                $header = $response->getHeaders()['ngsild-results-count'][0] ?? null;
                $count = null !== $header && ctype_digit($header) ? (int) $header : null;
                if (0 === $count && [] !== ($response->toArray()['features'] ?? [])) {
                    $count = null;
                }
                $counts[$id] = $count;
            } catch (ExceptionInterface) {
                $counts[$id] = null;
            }
        }

        return $counts;
    }

    /**
     * @return array{array<string, mixed>, array<string, string>} the query and the headers of the first request
     */
    private function entitiesRequest(DataSet $dataSet, ?Cql2Filter $filter, int $limit): array
    {
        $query = [
            'q' => \sprintf('sourceId=="%s"', $dataSet->id).($filter instanceof Cql2Filter ? ';'.$filter->query : ''),
            'format' => 'simplified',
            'limit' => $limit,
        ];
        if (null !== $dataSet->model) {
            $query['type'] = $dataSet->model;
        }

        $headers = ['Accept' => 'application/geo+json'];
        if (null !== $dataSet->contextUrl) {
            $headers['Link'] = \sprintf('<%s>; rel="http://www.w3.org/ns/json-ld#context"; type="application/ld+json"', $dataSet->contextUrl);
        }

        return [$query, $headers];
    }

    /**
     * @param array<string, mixed>  $query
     * @param array<string, string> $headers
     *
     * @return array{list<array<mixed>>, array<string, list<string>>} the features of the page and the response headers
     *
     * @throws EnterUnavailableException
     */
    private function getPage(DataSet $dataSet, array $query, array $headers): array
    {
        [$collection, $responseHeaders] = $this->get(self::ENTITIES_PATH, ['query' => $query, 'headers' => $headers]);

        $pageFeatures = $collection['features'] ?? null;
        if (!\is_array($pageFeatures) || !array_is_list($pageFeatures)) {
            throw new EnterUnavailableException(\sprintf('Enter returned entities of "%s" that are not a GeoJSON feature collection.', $dataSet->id));
        }

        $features = [];
        foreach ($pageFeatures as $feature) {
            if (\is_array($feature)) {
                $features[] = $this->removeProperties($feature);
            }
        }

        return [$features, $responseHeaders];
    }

    /**
     * Gets the query of the next page from the Link headers of a response.
     *
     * @param list<string> $links
     *
     * @return array<mixed>|null the query, or null if there is no next page
     */
    private function nextPage(array $links): ?array
    {
        foreach ($links as $link) {
            if (1 === preg_match('/<([^>]*)>[^,]*rel="next"/', $link, $match)) {
                parse_str((string) parse_url($match[1], \PHP_URL_QUERY), $query);

                return $query;
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $feature
     *
     * @return array<mixed>
     */
    private function removeProperties(array $feature): array
    {
        if (\is_array($feature['properties'] ?? null)) {
            foreach (self::REMOVED_PROPERTIES as $property) {
                unset($feature['properties'][$property]);
            }
        }

        return $feature;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{array<mixed>, array<string, list<string>>} the decoded JSON and the headers of the response
     *
     * @throws EnterUnavailableException
     */
    private function get(string $url, array $options): array
    {
        try {
            $response = $this->client->request('GET', $url, $options);

            return [$response->toArray(), $response->getHeaders()];
        } catch (ExceptionInterface $exception) {
            throw new EnterUnavailableException(\sprintf('Enter did not return %s: %s', $url, $exception->getMessage()), $exception->getCode(), previous: $exception);
        }
    }
}
