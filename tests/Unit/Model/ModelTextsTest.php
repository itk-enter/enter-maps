<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Model\FieldKind;
use App\Model\MetadataInterpreter;
use App\Model\ModelFields;
use App\Tests\Support\FakeEnter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Yaml\Yaml;

/**
 * The texts in translations/models.{da,en}.yaml agree with the committed
 * metadata. If Enter renames an attribute or a code, a text must not stay
 * behind without notice, and each field that the builder offers must have a
 * Danish text.
 *
 * The test loads only the two files of the domain "models", not the kernel.
 */
final class ModelTextsTest extends TestCase
{
    private const string TRANSLATIONS = __DIR__.'/../../../translations';

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'Danish' => ['da'];
        yield 'English' => ['en'];
    }

    #[DataProvider('locales')]
    public function testEachTextBelongsToAFieldOrACodeOfTheModels(string $locale): void
    {
        $models = $this->models($this->translator(), $locale);
        $texts = Yaml::parseFile(self::TRANSLATIONS.'/models.'.$locale.'.yaml');
        \assert(\is_array($texts));

        $unknown = [];
        foreach ($texts as $section => $paths) {
            \assert(\is_array($paths));
            $sectionModels = MetadataInterpreter::COMMON === $section ? $models : array_intersect_key($models, [$section => true]);
            $this->assertNotSame([], $sectionModels, \sprintf('The section "%s" is not a model.', $section));
            foreach ($this->keys($paths) as $key) {
                if (!$this->exists($sectionModels, $key)) {
                    $unknown[] = $section.'.'.$key;
                }
            }
        }

        $this->assertSame([], $unknown, 'These texts belong to no field or code of the models.');
    }

    public function testEachFieldThatTheBuilderOffersHasADanishText(): void
    {
        $translator = $this->translator();
        $catalogue = $translator->getCatalogue('da');
        $defined = static fn (string $model, string $key): bool => $catalogue->defines($model.'.'.$key, MetadataInterpreter::DOMAIN)
            || $catalogue->defines(MetadataInterpreter::COMMON.'.'.$key, MetadataInterpreter::DOMAIN);

        $missing = [];
        foreach ($this->models($translator, 'da') as $model => $fields) {
            foreach ($fields->displayable() as $field) {
                $keys = [$field->path.'.label', ...array_map(static fn (int|string $code): string => $field->path.'.values.'.$code, array_keys($field->options))];
                foreach ($keys as $key) {
                    if (!$defined($model, $key)) {
                        $missing[] = $model.'.'.$key;
                    }
                }
            }
        }

        $this->assertSame([], $missing);
    }

    private function translator(): Translator
    {
        $translator = new Translator('da');
        $translator->addLoader('yaml', new YamlFileLoader());
        foreach (['da', 'en'] as $locale) {
            $translator->addResource('yaml', self::TRANSLATIONS.'/models.'.$locale.'.yaml', $locale, MetadataInterpreter::DOMAIN);
        }

        return $translator;
    }

    /**
     * @return array<string, ModelFields> the fields of each committed model, with the name of the model as key
     */
    private function models(Translator $translator, string $locale): array
    {
        $interpreter = new MetadataInterpreter($translator);

        $models = [];
        foreach (glob(FakeEnter::METADATA_DIR.'/*.json') ?: [] as $file) {
            $metadata = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
            \assert(\is_array($metadata));
            $fields = $interpreter->interpret($metadata, $locale);
            $models[$fields->model] = $fields;
        }

        return $models;
    }

    /**
     * @param array<mixed> $tree
     *
     * @return list<string> the keys of the texts, e.g. "material.values.wood"
     */
    private function keys(array $tree, string $prefix = ''): array
    {
        $keys = [];
        foreach ($tree as $key => $value) {
            $keys = [...$keys, ...(\is_array($value) ? $this->keys($value, $prefix.$key.'.') : [$prefix.$key])];
        }

        return $keys;
    }

    /**
     * @param array<string, ModelFields> $models
     */
    private function exists(array $models, string $key): bool
    {
        if (1 !== preg_match('/^(.+)\.(label|unit|values\.(.+))$/', $key, $match)) {
            return false;
        }

        foreach ($models as $fields) {
            $field = $fields->get($match[1]);
            if (null === $field || FieldKind::Hidden === $field->kind) {
                continue;
            }
            if (!isset($match[3]) || \array_key_exists($match[3], $field->options)) {
                return true;
            }
        }

        return false;
    }
}
