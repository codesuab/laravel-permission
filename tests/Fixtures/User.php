<?php

namespace Codesuab\Permission\Tests\Fixtures;

use Codesuab\Permission\Traits\HasPermissions;
use Codesuab\Permission\Traits\HasTeams;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasPermissions;
    use HasTeams;

    protected $table = 'users';

    protected $guarded = [];
}
