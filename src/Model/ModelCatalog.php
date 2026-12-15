<?php

declare(strict_types=1);

namespace App\Model;

use App\Enter\DataSet;
use App\Enter\EnterClient;
use App\Enter\EnterUnavailableException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Gives the fields of the data model of a data set.
 *
 * The data set links its metadata in "metadata_url" of /sources.json.
 * EnterClient takes the path of that URL, and only that link gives the
 * metadata. The catalog never makes a path from the name of the model.
 *
 * A published version of the metadata never changes. A change in Enter
 * gives a new "metadata_url" in /sources.json. The cache therefore keeps two
 * things:
 *
 * - The link from a data set to the path of its metadata, for ten minutes.
 *   Then a new link takes effect. If the data set has no metadata, the cache
 *   keeps that for one minute, because Enter can add it.
 * - The metadata itself, by its path, for 30 days. Data sets with the same
 *   metadata share it.
 *
 * If Enter does not answer, or the metadata is not valid, the catalog writes
 * a warning to the log, keeps nothing new in the cache, and gives null. The
 * builder then uses the sample of the data set, as before.
 *
 * Example: forDataSet('osm-bench', 'da') gives the fields of Bench 0.0.1 with
 * the Danish texts.
 */
final readonly class ModelCatalog
{
    private const int LINK_LIFETIME = 600;

    private const int NO_METADATA_LIFETIME = 60;

    /**
     * The metadata of a path never changes. The cache frees it after 30 days,
     * so that metadata that no data set uses goes away.
     */
    private const int METADATA_LIFETIME = 30 * 24 * 3600;

    /**
     * Uses Enter for the metadata, the factory for the fields, the cache of the builder, and the log for warnings.
     */
    public function __construct(
        private EnterClient $enter,
        private ModelFieldsFactory $factory,
        #[Autowire(service: 'cache.builder')]
        private CacheItemPoolInterface $cache,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Gives the fields of the data model of a data set, with the texts of one language.
     *
     * @param string $dataSetId the ID of the data set in /sources.json
     * @param string $locale    the language of the texts, e.g. "da"
     *
     * @return ModelFields|null the fields, or null if the data set has no metadata, or Enter does not give it
     */
    public function forDataSet(string $dataSetId, string $locale): ?ModelFields
    {
        $metadata = $this->metadata($dataSetId);
        if (null === $metadata) {
            return null;
        }

        try {
            return $this->factory->fromMetadata($metadata, $locale);
        } catch (\InvalidArgumentException $exception) {
            $this->logger->warning('The metadata of the data set "{dataSet}" is not valid: {reason}', ['dataSet' => $dataSetId, 'reason' => $exception->getMessage()]);

            return null;
        }
    }

    /**
     * Gives the metadata of a data set. The link to the path of the metadata
     * comes from the cache, or else from /sources.json.
     *
     * @return array<mixed>|null the decoded metadata, or null if there is none
     */
    private function metadata(string $dataSetId): ?array
    {
        $link = $this->cache->getItem('model.link.'.hash('xxh128', $dataSetId));

        try {
            if ($link->isHit()) {
                $path = $link->get();

                return \is_string($path) ? $this->metadataAt($path) : null;
            }

            $dataSet = $this->enter->getDataSets()[$dataSetId] ?? null;
            $path = $dataSet?->metadataPath;
            $metadata = null !== $path ? $this->metadataAt($path) : null;
        } catch (EnterUnavailableException $exception) {
            $this->logger->warning('Enter did not give the metadata of the data set "{dataSet}": {reason}', ['dataSet' => $dataSetId, 'reason' => $exception->getMessage()]);

            return null;
        }

        if (null !== $dataSet && null !== $metadata) {
            $this->checkLink($dataSet, $metadata);
        }

        $link->expiresAfter(null === $path ? self::NO_METADATA_LIFETIME : self::LINK_LIFETIME);
        $this->cache->save($link->set($path));

        return $metadata;
    }

    /**
     * Gives the metadata at a path on Enter from the cache, or else from Enter, and keeps it in the cache.
     *
     * @return array<mixed> the decoded metadata
     *
     * @throws EnterUnavailableException
     */
    private function metadataAt(string $path): array
    {
        $item = $this->cache->getItem(self::metadataKey($path));
        if ($item->isHit()) {
            /** @var array<mixed> $metadata */
            $metadata = $item->get();

            return $metadata;
        }

        $metadata = $this->enter->getModelMetadata($path);
        $item->expiresAfter(self::METADATA_LIFETIME);
        $this->cache->save($item->set($metadata));

        return $metadata;
    }

    /**
     * Gives the key of the cache for the metadata at a path on Enter.
     */
    public static function metadataKey(string $path): string
    {
        return 'model.metadata.'.hash('xxh128', $path);
    }

    /**
     * Writes a warning if the metadata is for another model or version than
     * the data set. The catalog still uses the metadata.
     *
     * @param array<mixed> $metadata
     */
    private function checkLink(DataSet $dataSet, array $metadata): void
    {
        $model = $metadata['model'] ?? null;
        $version = $metadata['modelVersion'] ?? null;
        if ((null !== $dataSet->model && $model !== $dataSet->model) || (null !== $dataSet->modelVersion && $version !== $dataSet->modelVersion)) {
            $this->logger->warning('The data set "{dataSet}" uses {model} {version}, but its metadata is for {metadataModel} {metadataVersion}.', [
                'dataSet' => $dataSet->id,
                'model' => $dataSet->model,
                'version' => $dataSet->modelVersion,
                'metadataModel' => \is_string($model) ? $model : '?',
                'metadataVersion' => \is_string($version) ? $version : '?',
            ]);
        }
    }
}
