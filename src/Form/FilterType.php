<?php

declare(strict_types=1);

namespace App\Form;

use App\Builder\Form\FilterData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One open filter of the map. The template shows the codes in a select with
 * more than one choice. The select sends a list, and the form keeps it as one
 * code on each line. The type, the layers, the values and the values in the
 * data are hidden, because they come from the data model.
 */
final class FilterType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('path', PathType::class, ['label' => 'builder.form.map_filter_path'])
            ->add('label', TextType::class, ['label' => 'builder.form.map_filter_label', 'help' => 'builder.form.map_filter_label_help'])
            ->add('type', HiddenType::class, ['empty_data' => FilterData::TYPE_MULTISELECT])
            ->add('codes', HiddenType::class, ['error_bubbling' => false])
            ->add('layers', HiddenType::class, ['error_bubbling' => false])
            ->add('values', HiddenType::class, ['empty_data' => '{}'])
            ->add('dataValues', HiddenType::class, ['empty_data' => '{}']);

        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (\is_array($data) && \is_array($data['codes'] ?? null)) {
                $data['codes'] = implode("\n", array_filter($data['codes'], static fn (mixed $code): bool => \is_string($code) && '' !== $code));
            }
            $event->setData($data);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => FilterData::class]);
    }
}
