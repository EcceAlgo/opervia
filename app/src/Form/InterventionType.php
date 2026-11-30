<?php

namespace App\Form;

use App\Entity\{Employee, ServiceType};
use App\Repository\EmployeeRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{DateTimeType, TextareaType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class InterventionType extends AbstractType
{
    public const PRICE = '/^\d{1,8}(?:[.,]\d{1,2})?$/D';

    public function __construct(private readonly EmployeeRepository $employees)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['operation'] === 'assignment') {
            $builder->add('employee', EntityType::class, [
                'class' => Employee::class, 'label' => 'Employé', 'placeholder' => 'Sélectionner un employé',
                'choice_label' => static fn (Employee $e) => $e->getFirstName().' '.$e->getLastName().' · '.$e->getQualification()->getName(),
                'choices' => $this->employees->findAssignable(),
                'constraints' => [new Assert\NotNull()],
            ]);

            return;
        }

        if ($options['operation'] === 'planning') {
            $retained = $options['retained_type'];
            $builder
                ->add('serviceType', EntityType::class, [
                    'class' => ServiceType::class, 'label' => 'Type de prestation', 'choice_label' => 'name',
                    'choices' => $options['service_types'],
                    'placeholder' => $retained ? 'Conserver la prestation actuelle' : 'Sélectionner une prestation',
                    'required' => $retained === null,
                    'constraints' => $retained ? [] : [new Assert\NotNull()],
                    'disabled' => $retained !== null && $options['service_types'] === [],
                    'help' => $retained ? 'Prestation actuellement enregistrée : '.$retained->getName().'.' : null,
                ])
                ->add('description', TextareaType::class, [
                    'label' => 'Consignes et description', 'attr' => ['rows' => 4],
                    'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 5000)],
                ])
                ->add('scheduledAt', DateTimeType::class, [
                    'label' => 'Date et heure prévues (Europe/Paris)', 'widget' => 'single_text', 'input' => 'datetime_immutable',
                    'model_timezone' => 'UTC', 'view_timezone' => 'Europe/Paris', 'required' => false,
                    'help' => $options['requested_for']
                        ? 'Date souhaitée dans la demande : '.$options['requested_for']->format('d/m/Y').'. La planification peut être différente.'
                        : null,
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
        $resolver->setDefaults(['operation' => 'planning', 'service_types' => [], 'retained_type' => null, 'requested_for' => null]);
        $resolver->setAllowedValues('operation', ['planning', 'assignment', 'price']);
    }
}
