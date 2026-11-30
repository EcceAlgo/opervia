<?php

namespace App\Form;

use App\Entity\{Address, Customer, ServiceType};
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{DateType, TextareaType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class OrderType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('customer', EntityType::class, [
                'class' => Customer::class, 'label' => 'Client', 'placeholder' => 'Sélectionner un client',
                'choice_label' => static fn (Customer $c) => $c->getFirstName().' '.$c->getLastName().' · '.$c->getEmail(),
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('c')->andWhere('c.archived = false')->orderBy('c.lastName'),
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('address', EntityType::class, [
                'class' => Address::class, 'label' => 'Adresse d’intervention', 'placeholder' => 'Sélectionner une adresse',
                'choice_label' => static fn (Address $a) => $a->getCustomer()->getLastName().' · '.$a->getStreet().', '.$a->getCity(),
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('a')->join('a.customer', 'c')->addSelect('c')
                    ->andWhere('a.archived = false AND c.archived = false')->orderBy('c.lastName')->addOrderBy('a.city'),
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description', 'attr' => ['rows' => 4],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 5000)],
            ])
            ->add('serviceTypes', EntityType::class, [
                'class' => ServiceType::class, 'label' => 'Prestations souhaitées', 'choice_label' => 'name',
                'multiple' => true, 'required' => false, 'constraints' => [new Assert\Count(max: 12)],
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('s')->orderBy('s.isActive', 'DESC')->addOrderBy('s.name'),
            ])
            ->add('requestedFor', DateType::class, [
                'label' => 'Date souhaitée', 'required' => false, 'widget' => 'single_text', 'input' => 'datetime_immutable',
            ]);
    }
}
