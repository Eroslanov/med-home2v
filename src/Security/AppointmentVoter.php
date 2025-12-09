<?php

namespace App\Security;

use App\Entity\Appointment;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class AppointmentVoter extends Voter
{
    const VIEW = 'view';
    const EDIT = 'edit';
    const DELETE = 'delete';
    const CREATE = 'create';
    const CANCEL = 'cancel';
    const COMPLETE = 'complete';

    protected function supports(string $attribute, $subject): bool
    {
        if (!in_array($attribute, [self::VIEW, self::EDIT, self::DELETE, self::CREATE, self::CANCEL, self::COMPLETE])) {
            return false;
        }

        if ($attribute === self::CREATE && ($subject === null || $subject === Appointment::class)) {
            return true;
        }

        return $subject instanceof Appointment;
    }

    protected function voteOnAttribute(string $attribute, $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        // Администратор имеет полный доступ
        if ($this->isAdmin($user)) {
            return true;
        }

        /** @var Appointment $appointment */
        $appointment = $subject;

        switch ($attribute) {
            case self::CREATE:
                return $this->canCreate($user);
            case self::VIEW:
                return $this->canView($appointment, $user);
            case self::EDIT:
                return $this->canEdit($appointment, $user);
            case self::DELETE:
                return $this->canDelete($appointment, $user);
            case self::CANCEL:
                return $this->canCancel($appointment, $user);
            case self::COMPLETE:
                return $this->canComplete($appointment, $user);
        }

        throw new \LogicException('This code should not be reached!');
    }

    private function isAdmin(User $user): bool
    {
        return in_array('ROLE_ADMIN', $user->getRoles());
    }

    private function isDoctor(User $user): bool
    {
        return in_array('ROLE_DOCTOR', $user->getRoles());
    }

    private function isNurse(User $user): bool
    {
        return in_array('ROLE_NURSE', $user->getRoles());
    }

    private function isRegistrar(User $user): bool
    {
        return in_array('ROLE_REGISTRAR', $user->getRoles());
    }

    private function canCreate(User $user): bool
    {
        // Врачи, медсестры и регистраторы могут создавать приемы
        return $this->isDoctor($user) || $this->isNurse($user) || $this->isRegistrar($user);
    }

    private function canView(Appointment $appointment, User $user): bool
    {
        // Врач может просматривать свои приемы
        if ($this->isDoctor($user)) {
            return $appointment->getDoctor() && $appointment->getDoctor()->getUser() === $user;
        }

        // Медсестра может просматривать приемы в своем отделении
        if ($this->isNurse($user)) {
            // Логика проверки отделения
            return true;
        }

        // Регистратор может просматривать все приемы
        if ($this->isRegistrar($user)) {
            return true;
        }

        // Пациент может просматривать свои приемы
        if ($appointment->getPatient() && $appointment->getPatient()->getUser() === $user) {
            return true;
        }

        return false;
    }

    private function canEdit(Appointment $appointment, User $user): bool
    {
        // Врач может редактировать свои приемы
        if ($this->isDoctor($user)) {
            return $appointment->getDoctor() && $appointment->getDoctor()->getUser() === $user;
        }

        // Регистратор может редактировать любые приемы
        if ($this->isRegistrar($user)) {
            return true;
        }

        // Администратор уже проверен выше
        return false;
    }

    private function canDelete(Appointment $appointment, User $user): bool
    {
        // Только администраторы и регистраторы могут удалять приемы
        return $this->isAdmin($user) || $this->isRegistrar($user);
    }

    private function canCancel(Appointment $appointment, User $user): bool
    {
        // Врач может отменять свои приемы
        if ($this->isDoctor($user)) {
            return $appointment->getDoctor() && $appointment->getDoctor()->getUser() === $user;
        }

        // Пациент может отменять свои приемы
        if ($appointment->getPatient() && $appointment->getPatient()->getUser() === $user) {
            return true;
        }

        // Регистратор может отменять любые приемы
        if ($this->isRegistrar($user)) {
            return true;
        }

        return false;
    }

    private function canComplete(Appointment $appointment, User $user): bool
    {
        // Только врач может отмечать прием как завершенный
        if ($this->isDoctor($user)) {
            return $appointment->getDoctor() && $appointment->getDoctor()->getUser() === $user;
        }

        return false;
    }
}