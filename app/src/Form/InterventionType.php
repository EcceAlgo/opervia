<?php

namespace App\Form;

use App\Entity\{Employee, ServiceType};
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{DateTimeType, TextareaType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class InterventionType extends AbstractType
{
    public const PRICE = '/^\d{1,8}(?:[.,]\d{1,2})?$/D';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['operation'] === 'assignment') {
            $builder->add('employee', EntityType::class, [
                'class' => Employee::class, 'label' => 'Employé', 'placeholder' => 'Sélectionner un employé',
                'choice_label' => static fn (Employee $e) => $e->getFirstName().' '.$e->getLastName().' · '.$e->getQualification()->getName(),
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('e')->join('e.account', 'u')
                    ->join('e.qualification', 'q')->addSelect('q')->andWhere('u.isActive = true')->orderBy('e.lastName')->addOrderBy('e.firstName'),
                'constraints' => [new Assert\NotNull()],
            ]);

            return;
        }

        if ($options['operation'] === 'planning') {
            $builder
                ->add('serviceType', EntityType::class, [
                    'class' => ServiceType::class, 'label' => 'Type de prestation', 'choice_label' => 'name',
                    'placeholder' => 'Sélectionner une prestation', 'constraints' => [new Assert\NotNull()],
                    'query_builder' => static function (EntityRepository $r) use ($options) {
                        $query = $r->createQueryBuilder('s')->andWhere('s.isActive = true')->orderBy('s.name');
                        if ($options['current_type']) {
                            $query->orWhere('s = :current')->setParameter('current', $options['current_type']);
                        }

                        return $query;
                    },
                ])
                ->add('description', TextareaType::class, [
                    'label' => 'Consignes et description', 'attr' => ['rows' => 4],
                    'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 5000)],
                ])
                ->add('scheduledAt', DateTimeType::class, [
                    'label' => 'Date et heure prévues (Europe/Paris)', 'widget' => 'single_text', 'input' => 'datetime_immutable',
                    'model_timezone' => 'UTC', 'view_timezone' => 'Europe/Paris', 'required' => false,
                ]);
        }

        $required = $options['operation'] === 'price';
        $constraints = [new Assert\Regex(pattern: self::PRICE, message: 'Saisissez un montant positif avec au plus deux décimales.')];
        if ($required) {
            $constraints[] = new Assert\NotBlank();
        }
        $builder->add('price', TextType::class, [
            'label' => 'Tarif en euros', 'required' => $required, 'constraints' => $constraints,
            'attr' => ['inputmode' => 'decimal', 'placeholder' => '150,50'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['operation' => 'planning', 'current_type' => null]);
        $resolver->setAllowedValues('operation', ['planning', 'assignment', 'price']);
    }
}
