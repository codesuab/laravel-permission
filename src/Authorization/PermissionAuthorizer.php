<?php

namespace Codesuab\Permission\Authorization;

use Codesuab\Permission\Exceptions\PermissionDeniedException;
use Illuminate\Contracts\Auth\Authenticatable;

class PermissionAuthorizer
{
    public function authorize(?Authenticatable $user, string $permission): void
    {
        if (! app('permission')->check($user, $permission)) {
            throw new PermissionDeniedException($permission);
        }
    }

    public function check(?Authenticatable $user, string $permission): bool
    {
        return app('permission')->check($user, $permission);
    }
}
