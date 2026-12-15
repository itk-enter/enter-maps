<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enter;

use App\Enter\Cql2Filter;
use App\Enter\DataSet;
use App\Enter\EnterClient;
use App\Enter\EnterUnavailableException;
use App\Tests\Support\FakeEnter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class EnterClientTest extends TestCase
{
    public function testGetDataSetsReadsSourcesJson(): void
    {
        $enter = new FakeEnter();
        $enter->dataSets = [
            ['id' => 'toilets', 'title' => 'Toilets', 'model' => 'PublicToilet', 'context_url' => 'https://example.com/context.jsonld'],
            ['id' => 'benches', 'title' => 'Benches'],
            ['id' => 'no-title'],
            'not an object',
        ];

        $dataSets = new EnterClient($enter->client())->getDataSets();

        $this->assertEquals([
            'toilets' => new DataSet('toilets', 'Toilets', 'PublicToilet', 'https://example.com/context.jsonld'),
            'benches' => new DataSet('benches', 'Benches', null, null),
        ], $dataSets);
    }

    public function testGetDataSetsReadsTheVersionAndThePathOfTheMetadata(): void
    {
        $enter = new FakeEnter();
        $enter->dataSets = [
            ['id' => 'benches', 'title' => 'Benches', 'model' => 'Bench', 'model_version' => '0.0.1', 'metadata_url' => 'https://enter.example.org/models/v1/Bench.json'],
            ['id' => 'other-form', 'title' => 'Other form', 'metadata_url' => 'https://enter.example.org/metadata/bench?version=2'],
            ['id' => 'other-host', 'title' => 'Other host', 'metadata_url' => 'https://evil.example/etc/passwd'],
            ['id' => 'host-in-path', 'title' => 'Host in the path', 'metadata_url' => 'https://enter.example.org//evil.example/x'],
            ['id' => 'no-path', 'title' => 'No path', 'metadata_url' => 'https://enter.example.org'],
            ['id' => 'not-text', 'title' => 'Not text', 'model_version' => 1, 'metadata_url' => ['/models/v1/Bench.json']],
        ];

        $dataSets = new EnterClient($enter->client())->getDataSets();

        $this->assertSame('0.0.1', $dataSets['benches']->modelVersion);
        $this->assertSame('/models/v1/Bench.json', $dataSets['benches']->metadataPath);
        // Enter decides the form of the path, and a query stays.
        $this->assertSame('/metadata/bench?version=2', $dataSets['other-form']->metadataPath);
        // Only the path goes on, so the client requests it on Enter, not on the other host.
        $this->assertSame('/etc/passwd', $dataSets['other-host']->metadataPath);
        $this->assertNull($dataSets['host-in-path']->metadataPath);
        $this->assertNull($dataSets['no-path']->metadataPath);
        $this->assertNull($dataSets['not-text']->modelVersion);
        $this->assertNull($dataSets['not-text']->metadataPath);
    }

    public function testGetModelMetadataReadsTheFileOnTheBaseUriOfEnter(): void
    {
        $enter = new FakeEnter();

        $metadata = new EnterClient($enter->client())->getModelMetadata('/models/v1/Bench.json');

        $this->assertSame('Bench', $metadata['model']);
        $this->assertSame(['http://enter.example/models/v1/Bench.json'], $enter->requests);
    }

    public function testGetModelMetadataRefusesAValueThatIsNotAPathOnEnter(): void
    {
        $enter = new FakeEnter();

        foreach (['//evil.example/models/v1/Bench.json', 'https://evil.example/models/v1/Bench.json', 'models/v1/Bench.json'] as $value) {
            try {
                new EnterClient($enter->client())->getModelMetadata($value);
                $this->fail('No exception for '.$value);
            } catch (\InvalidArgumentException) {
                $this->assertSame([], $enter->requests, $value);
            }
        }
    }

    public function testGetModelMetadataFailsIfEnterDoesNotHaveTheFile(): void
    {
        $this->expectException(EnterUnavailableException::class);

        new EnterClient(new FakeEnter()->client())->getModelMetadata('/models/v1/Unknown.json');
    }

    public function testGetDataSetsFailsIfSourcesJsonIsNotAList(): void
    {
        $client = new MockHttpClient(new MockResponse('{"id": "toilets"}'), 'http://enter.example');

        $this->expectException(EnterUnavailableException::class);
        $this->expectExceptionMessageIsOrContains('not a list');

        new EnterClient($client)->getDataSets();
    }

    public function testGetDataSetsFailsIfEnterIsDown(): void
    {
        $enter = new FakeEnter();
        $enter->down = true;

        $this->expectException(EnterUnavailableException::class);
        $this->expectExceptionMessageIsOrContains('Enter did not return /sources.json');

        new EnterClient($enter->client())->getDataSets();
    }

    public function testGetFeaturesSendsTheQueryOfTheDataSet(): void
    {
        $enter = new FakeEnter();
        $enter->features['toilets'] = [FakeEnter::feature('urn:1')];
        $dataSet = new DataSet('toilets', 'Toilets', 'PublicToilet', 'https://example.com/context.jsonld');

        new EnterClient($enter->client())->getFeatures($dataSet, null);

        $this->assertCount(1, $enter->requests);
        parse_str((string) parse_url($enter->requests[0], \PHP_URL_QUERY), $query);
        $this->assertSame([
            'q' => 'sourceId=="toilets"',
            'format' => 'simplified',
            'limit' => '1000',
            'type' => 'PublicToilet',
        ], $query);
        $this->assertContains('Accept: application/geo+json', $enter->options[0]['headers']);
        $this->assertContains('Link: <https://example.com/context.jsonld>; rel="http://www.w3.org/ns/json-ld#context"; type="application/ld+json"', $enter->options[0]['headers']);
    }

    public function testGetFeaturesWithoutModelOrContextSendsNoTypeOrLink(): void
    {
        $enter = new FakeEnter();

        new EnterClient($enter->client())->getFeatures(new DataSet('benches', 'Benches', null, null), null);

        parse_str((string) parse_url($enter->requests[0], \PHP_URL_QUERY), $query);
        $this->assertArrayNotHasKey('type', $query);
        $this->assertSame([], preg_grep('/^Link:/', $enter->options[0]['headers']));
    }

    public function testGetFeaturesAddsTheFilter(): void
    {
        $enter = new FakeEnter();
        $filter = new Cql2Filter('(a==1|b==2)');

        new EnterClient($enter->client())->getFeatures(new DataSet('toilets', 'Toilets', null, null), $filter);

        parse_str((string) parse_url($enter->requests[0], \PHP_URL_QUERY), $query);
        $this->assertSame('sourceId=="toilets";(a==1|b==2)', $query['q']);
    }

    public function testGetFeaturesFollowsTheNextLinkAndRemovesBrokerProperties(): void
    {
        $enter = new FakeEnter();
        $enter->features['toilets'] = array_map(
            static fn (int $i): array => FakeEnter::feature('urn:'.$i, ['name' => 'Toilet '.$i]),
            range(1, EnterClient::PAGE_SIZE + 1),
        );

        $features = new EnterClient($enter->client())->getFeatures(new DataSet('toilets', 'Toilets', 'PublicToilet', 'https://example.com/context.jsonld'), null);

        $this->assertCount(2, $enter->requests);
        parse_str((string) parse_url($enter->requests[1], \PHP_URL_QUERY), $query);
        $this->assertSame((string) EnterClient::PAGE_SIZE, $query['offset']);
        $this->assertSame('sourceId=="toilets"', $query['q']);
        $this->assertContains('Link: <https://example.com/context.jsonld>; rel="http://www.w3.org/ns/json-ld#context"; type="application/ld+json"', $enter->options[1]['headers']);
        $this->assertCount(EnterClient::PAGE_SIZE + 1, $features);
        $this->assertSame(['name' => 'Toilet 1'], $features[0]['properties']);
    }

    public function testGetFeaturesStopsWhenThereIsNoNextLink(): void
    {
        $fullPage = json_encode([
            'type' => 'FeatureCollection',
            'features' => array_fill(0, EnterClient::PAGE_SIZE, ['type' => 'Feature']),
        ], \JSON_THROW_ON_ERROR);
        $client = new MockHttpClient([new MockResponse($fullPage)], 'http://enter.example');

        $features = new EnterClient($client)->getFeatures(new DataSet('toilets', 'Toilets', null, null), null);

        $this->assertCount(EnterClient::PAGE_SIZE, $features);
    }

    public function testGetFeaturesFollowsTheNextLinkAfterAShortPage(): void
    {
        $page = json_encode(['type' => 'FeatureCollection', 'features' => [['type' => 'Feature']]], \JSON_THROW_ON_ERROR);
        $client = new MockHttpClient([
            new MockResponse($page, ['response_headers' => ['Link' => '</ngsi-ld/v1/entities?q=x&offset=1>;rel="next";type="application/ld+json"']]),
            new MockResponse($page),
        ], 'http://enter.example');

        $features = new EnterClient($client)->getFeatures(new DataSet('toilets', 'Toilets', null, null), null);

        $this->assertCount(2, $features);
    }

    public function testGetFeaturesKeepsFeaturesWithoutPropertiesAndSkipsItemsThatAreNotFeatures(): void
    {
        $client = new MockHttpClient(
            new MockResponse('{"type": "FeatureCollection", "features": [{"type": "Feature", "id": "urn:1"}, "not a feature"]}'),
            'http://enter.example',
        );

        $features = new EnterClient($client)->getFeatures(new DataSet('toilets', 'Toilets', null, null), null);

        $this->assertSame([['type' => 'Feature', 'id' => 'urn:1']], $features);
    }

    public function testGetFeaturesFailsIfTheResponseIsNotAFeatureCollection(): void
    {
        $client = new MockHttpClient(new MockResponse('{"error": "something"}'), 'http://enter.example');

        $this->expectException(EnterUnavailableException::class);
        $this->expectExceptionMessageIsOrContains('not a GeoJSON feature collection');

        new EnterClient($client)->getFeatures(new DataSet('toilets', 'Toilets', null, null), null);
    }

    public function testGetFeaturesStopsAfterMaxPages(): void
    {
        $page = json_encode(['type' => 'FeatureCollection', 'features' => []], \JSON_THROW_ON_ERROR);
        $client = new MockHttpClient(
            static fn (): MockResponse => new MockResponse($page, ['response_headers' => ['Link' => '</ngsi-ld/v1/entities?offset=1>; rel="next"']]),
            'http://enter.example',
        );

        $this->expectException(EnterUnavailableException::class);
        $this->expectExceptionMessageIsOrContains('more than '.EnterClient::MAX_PAGES.' pages');

        new EnterClient($client)->getFeatures(new DataSet('toilets', 'Toilets', null, null), null);
    }

    public function testGetSampleReadsOnePageWithTheLimit(): void
    {
        $enter = new FakeEnter();
        $enter->features['toilets'] = array_map(static fn (int $number): array => FakeEnter::feature('urn:'.$number, ['name' => 'Toilet '.$number]), range(1, 5));

        $features = new EnterClient($enter->client())->getSample(new DataSet('toilets', 'Toilets', 'PublicToilet', null), 3);

        $this->assertSame(['urn:1', 'urn:2', 'urn:3'], array_column($features, 'id'));
        // The same properties are removed as in getFeatures().
        $this->assertSame(['name' => 'Toilet 1'], $features[0]['properties']);
        $this->assertCount(1, $enter->requests);
        $this->assertStringContainsString('limit=3', $enter->requests[0]);
        $this->assertStringContainsString('type=PublicToilet', $enter->requests[0]);
    }

    public function testCountEntitiesGivesTheNumberOfEachDataSet(): void
    {
        $enter = new FakeEnter();
        $enter->features['toilets'] = [FakeEnter::feature('urn:1'), FakeEnter::feature('urn:2')];
        $enter->failingDataSets = ['broken'];

        $counts = new EnterClient($enter->client())->countEntities([
            new DataSet('toilets', 'Toilets', 'PublicToilet', 'https://example.com/context.jsonld'),
            new DataSet('benches', 'Benches', null, null),
            new DataSet('broken', 'Broken', null, null),
        ]);

        $this->assertSame(['toilets' => 2, 'benches' => 0, 'broken' => null], $counts);
        $this->assertStringContainsString('count=true', $enter->requests[0]);
        $this->assertStringContainsString('limit=1', $enter->requests[0]);
        // The count uses the context of the data set, as the other requests do.
        $this->assertStringContainsString('context.jsonld', implode("\n", $enter->options[0]['headers'] ?? []));
    }

    public function testCountEntitiesGivesNullWithoutTheHeader(): void
    {
        $client = new MockHttpClient(new MockResponse('', ['http_code' => 200]), 'http://enter.example');

        $this->assertSame(['toilets' => null], new EnterClient($client)->countEntities([new DataSet('toilets', 'Toilets', null, null)]));
    }

    public function testCountEntitiesGivesNullIfTheCountIsZeroButTheResponseHasAnEntity(): void
    {
        $body = json_encode(['type' => 'FeatureCollection', 'features' => [FakeEnter::feature('urn:1')]], \JSON_THROW_ON_ERROR);
        $client = new MockHttpClient(new MockResponse($body, ['response_headers' => ['NGSILD-Results-Count' => '0']]), 'http://enter.example');

        $this->assertSame(['toilets' => null], new EnterClient($client)->countEntities([new DataSet('toilets', 'Toilets', null, null)]));
    }
}
