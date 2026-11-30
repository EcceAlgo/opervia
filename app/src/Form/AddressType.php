<?php

namespace App\Form;

use App\Entity\{Address, Customer};
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{CountryType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class AddressType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['choose_customer']) {
            $builder->add('customer', EntityType::class, [
                'label' => 'Client',
                'class' => Customer::class,
                'choice_label' => static fn (Customer $customer) => $customer->getFirstName().' '.$customer->getLastName().' · '.$customer->getEmail(),
                'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('c')
                    ->andWhere('c.archived = false')->orderBy('c.lastName')->addOrderBy('c.firstName'),
                'placeholder' => 'Sélectionner un client',
            ]);
        }

        $builder
            ->add('street', TextType::class, ['label' => 'Rue et numéro', 'attr' => ['autocomplete' => 'address-line1']])
            ->add('addressComplement', TextType::class, ['label' => 'Complément d’adresse', 'required' => false, 'attr' => ['autocomplete' => 'address-line2']])
            ->add('postalCode', TextType::class, ['label' => 'Code postal', 'attr' => ['autocomplete' => 'postal-code']])
            ->add('city', TextType::class, ['label' => 'Ville', 'attr' => ['autocomplete' => 'address-level2']])
            ->add('country', CountryType::class, ['label' => 'Pays', 'preferred_choices' => ['FR'], 'attr' => ['autocomplete' => 'country']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Address::class, 'choose_customer' => false]);
        $resolver->setAllowedTypes('choose_customer', 'bool');
    }
}
