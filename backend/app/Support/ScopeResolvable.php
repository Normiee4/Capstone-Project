<?php

namespace App\Support;

use App\Models\User;

interface ScopeResolvable
{
    public function resolveScope(User $user, string $action, string $scope): bool;
}
