<?php

namespace App\Form;

use App\Entity\ServiceType;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{DateType, TextareaType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class ServiceRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('customer', CustomerType::class, ['label' => 'Vos coordonnées', 'phone_required' => true, 'constraints' => [new Assert\Valid()]])
            ->add('address', AddressType::class, ['label' => 'Adresse d’intervention', 'constraints' => [new Assert\Valid()]])
            ->add('serviceTypes', EntityType::class, [
                'class' => ServiceType::class,
                'choice_label' => 'name',
                'label' => 'Prestations souhaitées',
                'multiple' => true,
                'expanded' => true,
                'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('s')
                    ->andWhere('s.isActive = true')->orderBy('s.name'),
                'constraints' => [new Assert\Count(min: 1, max: 12)],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Décrivez votre besoin',
                'attr' => ['rows' => 5, 'maxlength' => 5000],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 5000)],
            ])
            ->add('requestedFor', DateType::class, [
                'label' => 'Date souhaitée',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'model_timezone' => 'Europe/Paris',
                'view_timezone' => 'Europe/Paris',
                'required' => false,
                'constraints' => [new Assert\GreaterThanOrEqual(new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris')))],
            ])
            ->add('website', TextType::class, ['label' => 'Site web', 'required' => false, 'mapped' => false,
                'attr' => ['tabindex' => -1, 'autocomplete' => 'off']]);
    }
}
