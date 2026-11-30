<?php

namespace App\Security;

use App\Entity\{Intervention, User};
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;

final class WorkVoter extends Voter
{
    public const ACCESS = 'WORK_ACCESS';
    public const EMPLOYEE_ACCESS = 'EMPLOYEE_ACCESS';
    public const OWN_INTERVENTION = 'OWN_INTERVENTION';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::ACCESS, self::EMPLOYEE_ACCESS], true) ||
            ($attribute === self::OWN_INTERVENTION && $subject instanceof Intervention);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$user->isActive()) {
            return false;
        }

        if ($attribute === self::ACCESS) {
            return true;
        }

        $employee = $user->getEmployee();

        return $user->hasEmployeeRoleOnly() && $employee !== null &&
            ($attribute === self::EMPLOYEE_ACCESS || $subject->getEmployee()?->getId() === $employee->getId());
    }
}
