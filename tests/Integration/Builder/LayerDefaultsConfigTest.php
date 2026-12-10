<?php

declare(strict_types=1);

namespace App\Tests\Integration\Builder;

use App\Builder\FieldSnapshot;
use App\Builder\LayerDefaults;
use App\MapConfig\InvalidMapConfigException;
use App\MapConfig\MapConfigParser;
use App\Model\MetadataInterpreter;
use App\Tests\Support\FakeEnter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * Validates each entry of config/packages/map_layer_defaults.yaml against the
 * JSON Schema, so that a mistake in the defaults fails here and not in the
 * map form.
 */
final class LayerDefaultsConfigTest extends KernelTestCase
{
    public function testMakesAValidLayerOfEachEntry(): void
    {
        $entries = self::getContainer()->get(LayerDefaults::class)->all();
        $this->assertArrayHasKey(LayerDefaults::DEFAULT_KEY, $entries);

        foreach ($entries as $type => $layer) {
            // The form adds these keys to the entry. The title path comes from the data set if the entry has none.
            $layer += ['id' => 'layer', 'dataSet' => 'data-set', 'label' => 'Lag', 'colour' => '#3661d8'];
            $layer['row']['title']['path'] ??= 'name';

            try {
                self::getContainer()->get(MapConfigParser::class)->parse(json_encode(['version' => 1, 'title' => 'Kort', 'layers' => [$layer]], \JSON_THROW_ON_ERROR));
            } catch (InvalidMapConfigException $exception) {
                $this->fail(\sprintf('The entry "%s" is not valid: %s', $type, implode(' ', $exception->errors)));
            }
        }
    }

    /**
     * An entry gives only the paths of the fields of the model. The labels
     * come from the model, so a field outside the model needs its own label.
     */
    public function testGivesALabelToEachFieldThatIsNotInTheModel(): void
    {
        $translator = self::getContainer()->get('translator');
        \assert($translator instanceof TranslatorBagInterface);
        $interpreter = new MetadataInterpreter($translator);

        $missing = [];
        foreach (self::getContainer()->get(LayerDefaults::class)->all() as $type => $layer) {
            $file = FakeEnter::METADATA_DIR.'/'.$type.'.json';
            if (!is_file($file)) {
                continue;
            }
            $metadata = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
            \assert(\is_array($metadata));
            $fields = $interpreter->interpret($metadata, 'da');

            $layerFields = ['subtitle' => $layer['row']['subtitle'] ?? null];
            foreach ($layer['detail'] ?? [] as $index => $field) {
                $layerFields['detail '.$index] = $field;
            }
            foreach ($layerFields as $name => $field) {
                if (\is_array($field) && !FieldSnapshot::displayable($fields, $field['path']) instanceof \App\Model\FieldDefinition && !isset($field['label'])) {
                    $missing[] = \sprintf('%s %s (%s)', $type, $name, $field['path']);
                }
            }
        }

        $this->assertSame([], $missing);
    }
}
