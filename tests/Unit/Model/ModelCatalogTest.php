<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Enter\EnterClient;
use App\Model\ModelFieldsFactory;
use App\Model\ModelCatalog;
use App\Tests\Support\FakeEnter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\Translation\Translator;

final class ModelCatalogTest extends TestCase
{
    private FakeEnter $enter;

    private BufferingLogger $logger;

    private ArrayAdapter $cache;

    private ModelCatalog $catalog;

    protected function setUp(): void
    {
        $this->enter = new FakeEnter();
        $this->enter->dataSets = [
            ['id' => 'osm-bench', 'title' => 'Bænke', 'model' => 'Bench', 'model_version' => '0.0.1', 'metadata_url' => 'https://enter.example.org/models/v1/Bench.json'],
            ['id' => 'merged-benches', 'title' => 'Bænke, samlet', 'model' => 'Bench', 'model_version' => '0.0.1', 'metadata_url' => 'https://enter.example.org/models/v1/Bench.json'],
            ['id' => 'no-metadata', 'title' => 'Uden metadata', 'model' => 'Bench'],
            ['id' => 'wrong-link', 'title' => 'Forkert link', 'model' => 'PublicToilet', 'model_version' => '0.0.2', 'metadata_url' => 'https://enter.example.org/models/v1/Bench.json'],
            ['id' => 'missing-file', 'title' => 'Ingen fil', 'model' => 'Unknown', 'metadata_url' => 'https://enter.example.org/models/v1/Unknown.json'],
            ['id' => 'broken', 'title' => 'Ugyldig', 'model' => 'Broken', 'metadata_url' => 'https://enter.example.org/models/v1/Broken.json'],
        ];
        $this->enter->models['Broken'] = ['model' => 'Broken'];
        $this->logger = new BufferingLogger();
        $this->cache = new ArrayAdapter();
        $this->catalog = new ModelCatalog(new EnterClient($this->enter->client()), new ModelFieldsFactory(new Translator('da')), $this->cache, $this->logger);
    }

    public function testGivesTheFieldsOfTheModelOfTheDataSetAndKeepsTheMetadata(): void
    {
        $fields = $this->catalog->forDataSet('osm-bench', 'da');

        $this->assertNotNull($fields);
        $this->assertSame('Bench', $fields->model);
        $this->assertNotNull($fields->get('material'));
        $requests = \count($this->enter->requests);

        $this->assertNotNull($this->catalog->forDataSet('osm-bench', 'en'));
        $this->assertCount($requests, $this->enter->requests, 'The second call uses the cache.');
        $this->assertSame([], $this->logger->cleanLogs());
    }

    public function testRequestsTheMetadataOfAPathOnce(): void
    {
        $this->assertSame('Bench', $this->catalog->forDataSet('osm-bench', 'da')?->model);
        $this->assertSame('Bench', $this->catalog->forDataSet('merged-benches', 'da')?->model);

        // The two data sets have the same metadata, and a version of the metadata never changes.
        $this->assertCount(1, array_filter($this->enter->requests, static fn (string $url): bool => str_ends_with($url, '/models/v1/Bench.json')));
    }

    public function testGetsTheMetadataAgainIfTheCacheHasOnlyTheLink(): void
    {
        $this->assertNotNull($this->catalog->forDataSet('osm-bench', 'da'));
        $this->cache->deleteItem(ModelCatalog::metadataKey('/models/v1/Bench.json'));
        $requests = \count($this->enter->requests);

        $this->assertNotNull($this->catalog->forDataSet('osm-bench', 'da'));
        $this->assertSame(['http://enter.example/models/v1/Bench.json'], \array_slice($this->enter->requests, $requests), 'The link comes from the cache, so /sources.json is not read.');

        $this->cache->deleteItem(ModelCatalog::metadataKey('/models/v1/Bench.json'));
        $this->enter->down = true;
        $this->assertNull($this->catalog->forDataSet('osm-bench', 'da'));
        $this->assertCount(1, $this->logger->cleanLogs());
    }

    public function testGivesNullForADataSetWithoutMetadataAndKeepsThat(): void
    {
        $this->assertNull($this->catalog->forDataSet('no-metadata', 'da'));
        $this->assertNull($this->catalog->forDataSet('unknown', 'da'));
        $requests = \count($this->enter->requests);

        $this->assertNull($this->catalog->forDataSet('no-metadata', 'da'));
        $this->assertCount($requests, $this->enter->requests);
        $this->assertNotContains('http://enter.example/models/v1/Bench.json', $this->enter->requests, 'The catalog does not make a path from the model.');
    }

    public function testGivesNullAndKeepsNothingIfEnterDoesNotAnswer(): void
    {
        $this->enter->down = true;

        $this->assertNull($this->catalog->forDataSet('osm-bench', 'da'));
        $this->assertNull($this->catalog->forDataSet('missing-file', 'da'));

        $this->enter->down = false;
        $this->assertNotNull($this->catalog->forDataSet('osm-bench', 'da'));
        $this->assertNull($this->catalog->forDataSet('missing-file', 'da'));
        $logs = $this->logger->cleanLogs();
        $this->assertCount(3, $logs);
        $this->assertSame('warning', $logs[0][0]);
        $this->assertSame('missing-file', $logs[2][2]['dataSet']);
    }

    public function testWritesAWarningIfTheMetadataIsForAnotherModelAndUsesIt(): void
    {
        $fields = $this->catalog->forDataSet('wrong-link', 'da');

        $this->assertSame('Bench', $fields?->model);
        $logs = $this->logger->cleanLogs();
        $this->assertCount(1, $logs);
        $this->assertSame(['dataSet' => 'wrong-link', 'model' => 'PublicToilet', 'version' => '0.0.2', 'metadataModel' => 'Bench', 'metadataVersion' => '0.0.1'], $logs[0][2]);
    }

    public function testGivesNullAndWritesAWarningIfTheMetadataIsNotValid(): void
    {
        $this->assertNull($this->catalog->forDataSet('broken', 'da'));

        $logs = $this->logger->cleanLogs();
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('is not valid', $logs[0][1]);
    }
}
