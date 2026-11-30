<?php

namespace App\Form;

use App\Entity\Qualification;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{IntegerType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class QualificationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('code', TextType::class, ['label' => 'Code'])
            ->add('name', TextType::class, ['label' => 'Nom'])
            ->add('maxActiveInterventions', IntegerType::class, [
                'label' => 'Capacité d’interventions actives',
                'attr' => ['min' => 1, 'max' => 2147483647],
                'constraints' => [new Assert\LessThanOrEqual(2147483647)],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Qualification::class]);
    }
}
