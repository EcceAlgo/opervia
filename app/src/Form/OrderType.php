<?php

namespace App\Form;

use App\Entity\{Address, Customer, ServiceType};
use App\Repository\AddressRepository;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{DateType, TextareaType};
use Symfony\Component\Form\{FormBuilderInterface, FormEvent, FormEvents, FormInterface};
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
                'attr' => ['data-order-addresses-target' => 'customer', 'data-action' => 'change->order-addresses#change'],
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

        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            self::addAddress($event->getForm(), $event->getData()['customer'] ?? null);
        });
        $builder->get('customer')->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $customer = $event->getForm();
            self::addAddress($customer->getParent(), $customer->isSynchronized() ? $customer->getData() : null);
        });
    }

    private static function addAddress(FormInterface $form, ?Customer $customer): void
    {
        $form->add('address', EntityType::class, [
            'class' => Address::class,
            'label' => 'Adresse d’intervention',
            'placeholder' => $customer ? 'Sélectionner une adresse' : 'Sélectionner d’abord un client',
            'choice_label' => static fn (Address $address) => $address->getLabel(),
            'query_builder' => static fn (AddressRepository $repository) => $repository->activeForCustomer($customer),
            'invalid_message' => 'Sélectionnez une adresse active du client choisi.',
            'constraints' => [new Assert\NotNull()],
            'attr' => ['data-order-addresses-target' => 'address'],
        ]);
    }
}
