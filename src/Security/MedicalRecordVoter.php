<?php

namespace App\Security;

use App\Entity\MedicalRecord;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class MedicalRecordVoter extends Voter
{
    const VIEW = 'view';
    const EDIT = 'edit';
    const DELETE = 'delete';
    const CREATE = 'create';

    protected function supports(string $attribute, $subject): bool
    {
        // Если атрибут не один из поддерживаемых, возвращаем false
        if (!in_array($attribute, [self::VIEW, self::EDIT, self::DELETE, self::CREATE])) {
            return false;
        }

        // Создание медицинской записи (subject может быть null или классом)
        if ($attribute === self::CREATE && ($subject === null || $subject === MedicalRecord::class)) {
            return true;
        }

        // Редактирование/просмотр/удаление существующей записи
        return $subject instanceof MedicalRecord;
    }

    protected function voteOnAttribute(string $attribute, $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        // Пользователь должен быть аутентифицирован
        if (!$user instanceof User) {
            return false;
        }

        // Администратор имеет полный доступ
        if ($this->isAdmin($user)) {
            return true;
        }

        switch ($attribute) {
            case self::CREATE:
                return $this->canCreate($user);
            case self::VIEW:
                return $this->canView($subject, $user);
            case self::EDIT:
                return $this->canEdit($subject, $user);
            case self::DELETE:
                return $this->canDelete($subject, $user);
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

    private function canCreate(User $user): bool
    {
        // Врачи и медсестры могут создавать записи
        return $this->isDoctor($user) || $this->isNurse($user);
    }

    private function canView(MedicalRecord $record, User $user): bool
    {
        // Врач может просматривать записи своих пациентов
        if ($this->isDoctor($user)) {
            // Проверяем, является ли пользователь врачом, который создал запись
            if ($record->getDoctor() && $record->getDoctor()->getUser() === $user) {
                return true;
            }
            
            // Проверяем, имеет ли врач доступ к пациенту (через назначения)
            // Это можно реализовать через дополнительную проверку
        }

        // Медсестра может просматривать записи пациентов в своем отделении
        if ($this->isNurse($user)) {
            // Здесь можно добавить логику проверки отделения
            return true;
        }

        return false;
    }

    private function canEdit(MedicalRecord $record, User $user): bool
    {
        // Только врач, создавший запись, может ее редактировать
        if ($this->isDoctor($user)) {
            return $record->getDoctor() && $record->getDoctor()->getUser() === $user;
        }

        // Медсестры не могут редактировать медицинские записи
        return false;
    }

    private function canDelete(MedicalRecord $record, User $user): bool
    {
        // Только администраторы могут удалять медицинские записи
        return $this->isAdmin($user);
    }
}