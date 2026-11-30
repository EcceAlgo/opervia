<?php

namespace App\Form;

use App\Entity\{Employee, Qualification, User};
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{TelType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EmployeeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('firstName', TextType::class, ['label' => 'Prénom'])
            ->add('lastName', TextType::class, ['label' => 'Nom'])
            ->add('phone', TelType::class, ['label' => 'Téléphone', 'required' => false])
            ->add('qualification', EntityType::class, [
                'label' => 'Qualification', 'class' => Qualification::class, 'choice_label' => 'name',
                'placeholder' => 'Sélectionner une qualification',
            ]);

        if ($options['new_record']) {
            $builder->add('account', EntityType::class, [
                'label' => 'Compte employé disponible', 'class' => User::class, 'choice_label' => 'email',
                'placeholder' => 'Sélectionner un compte',
                'choices' => array_values(array_filter($options['accounts'], static fn (User $user) => $user->hasEmployeeRoleOnly())),
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Employee::class, 'new_record' => false, 'accounts' => []]);
    }
}
