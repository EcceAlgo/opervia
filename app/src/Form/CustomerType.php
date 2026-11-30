<?php

namespace App\Form;

use App\Entity\Customer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{EmailType, TelType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

final class CustomerType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, ['label' => 'Prénom', 'attr' => ['autocomplete' => 'given-name']])
            ->add('lastName', TextType::class, ['label' => 'Nom', 'attr' => ['autocomplete' => 'family-name']])
            ->add('email', EmailType::class, ['label' => 'Adresse e-mail', 'attr' => ['autocomplete' => 'email']])
            ->add('phone', TelType::class, [
                'label' => 'Téléphone',
                'required' => $options['phone_required'],
                'constraints' => $options['phone_required'] ? [new NotBlank()] : [],
                'attr' => ['autocomplete' => 'tel'],
            ])
            ->add('companyName', TextType::class, ['label' => 'Entreprise', 'required' => false, 'attr' => ['autocomplete' => 'organization']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Customer::class, 'phone_required' => false]);
        $resolver->setAllowedTypes('phone_required', 'bool');
    }
}
