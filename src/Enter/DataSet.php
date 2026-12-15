<?php

declare(strict_types=1);

namespace App\Enter;

/**
 * A data set that Enter lists in /sources.json.
 */
final readonly class DataSet
{
    /**
     * @param string      $id           the ID of the data set, e.g. "merged-public-toilets"
     * @param string|null $model        the NGSI-LD entity type of the data set
     * @param string|null $contextUrl   the JSON-LD context that gives the short attribute names of the model
     * @param string|null $modelVersion the version of the model that the data set uses, e.g. "0.0.1"
     * @param string|null $metadataPath the path of the metadata of the model on Enter, e.g. "/models/v1/Bench.json".
     *                                  EnterClient takes it from "metadata_url" and checks it. Null if there is no metadata.
     */
    public function __construct(
        public string $id,
        public string $title,
        public ?string $model,
        public ?string $contextUrl,
        public ?string $modelVersion = null,
        public ?string $metadataPath = null,
    ) {
    }
}
