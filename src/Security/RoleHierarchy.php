<?php

namespace App\Security;

class RoleHierarchy
{
    private array $hierarchy = [
        'ROLE_ADMIN' => ['ROLE_DOCTOR', 'ROLE_NURSE', 'ROLE_REGISTRAR', 'ROLE_USER'],
        'ROLE_DOCTOR' => ['ROLE_NURSE', 'ROLE_REGISTRAR', 'ROLE_USER'],
        'ROLE_NURSE' => ['ROLE_REGISTRAR', 'ROLE_USER'],
        'ROLE_REGISTRAR' => ['ROLE_USER'],
        'ROLE_USER' => [],
    ];

    public function getReachableRoles(array $roles): array
    {
        $reachableRoles = $roles;
        
        foreach ($roles as $role) {
            if (isset($this->hierarchy[$role])) {
                $reachableRoles = array_merge($reachableRoles, $this->hierarchy[$role]);
            }
        }
        
        return array_unique($reachableRoles);
    }

    public function isGranted(string $requiredRole, array $userRoles): bool
    {
        $reachableRoles = $this->getReachableRoles($userRoles);
        return in_array($requiredRole, $reachableRoles);
    }
}