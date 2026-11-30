<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{ChoiceType, EmailType, PasswordType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class UserType extends AbstractType
{
    public const ROLES = ['Administrateur' => 'ROLE_ADMIN', 'Manager' => 'ROLE_MANAGER', 'Employé' => 'ROLE_EMPLOYEE', 'Utilisateur' => 'ROLE_USER'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $required = $options['new_record'];
        $constraints = [
            new Assert\Length(min: 12, max: 72, countUnit: Assert\Length::COUNT_BYTES),
            new Assert\Regex(pattern: '/\x00/', match: false),
        ];
        if ($required) {
            $constraints[] = new Assert\NotBlank();
        }
        $builder->add('email', EmailType::class, ['label' => 'Adresse e-mail'])
            ->add('role', ChoiceType::class, [
                'label' => 'Rôle principal', 'choices' => self::ROLES, 'placeholder' => false,
                'data' => $options['role'], 'mapped' => false,
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => $required ? 'Mot de passe' : 'Nouveau mot de passe',
                'mapped' => false, 'required' => $required, 'trim' => false,
                'help' => $required ? '12 caractères minimum, 72 octets maximum.' : 'Laissez vide pour conserver le mot de passe actuel.',
                'constraints' => $constraints, 'attr' => ['autocomplete' => 'new-password'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class, 'new_record' => false, 'role' => 'ROLE_EMPLOYEE']);
    }
}
