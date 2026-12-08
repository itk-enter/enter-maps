<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Enter\EnterClient;
use App\Model\MetadataInterpreter;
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

    private ModelCatalog $catalog;

    protected function setUp(): void
    {
        $this->enter = new FakeEnter();
        $this->enter->dataSets = [
            ['id' => 'osm-bench', 'title' => 'Bænke', 'model' => 'Bench', 'model_version' => '0.0.1', 'metadata_url' => 'https://enter.example.org/models/v1/Bench.json'],
            ['id' => 'no-metadata', 'title' => 'Uden metadata', 'model' => 'Bench'],
            ['id' => 'wrong-link', 'title' => 'Forkert link', 'model' => 'PublicToilet', 'model_version' => '0.0.2', 'metadata_url' => 'https://enter.example.org/models/v1/Bench.json'],
            ['id' => 'missing-file', 'title' => 'Ingen fil', 'model' => 'Unknown', 'metadata_url' => 'https://enter.example.org/models/v1/Unknown.json'],
            ['id' => 'broken', 'title' => 'Ugyldig', 'model' => 'Broken', 'metadata_url' => 'https://enter.example.org/models/v1/Broken.json'],
        ];
        $this->enter->models['Broken'] = ['model' => 'Broken'];
        $this->logger = new BufferingLogger();
        $this->catalog = new ModelCatalog(new EnterClient($this->enter->client()), new MetadataInterpreter(new Translator('da')), new ArrayAdapter(), $this->logger);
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
