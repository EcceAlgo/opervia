<?php

namespace App\Security;

use App\Entity\{Intervention, User};
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;

final class WorkVoter extends Voter
{
    public const ACCESS = 'WORK_ACCESS';
    public const OWN_INTERVENTION = 'OWN_INTERVENTION';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::ACCESS || ($attribute === self::OWN_INTERVENTION && $subject instanceof Intervention);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$user->isActive()) {
            return false;
        }

        return $attribute === self::ACCESS ||
            ($user->getId() !== null && $subject->getEmployee()?->getAccount()?->getId() === $user->getId());
    }
}
