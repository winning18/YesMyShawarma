<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A page added to or taken from one user, where they differ from their
 * role (owner, 2026-11-28; PageAccessService). The same at every branch.
 */
#[Fillable(['user_id', 'page', 'allowed', 'set_by'])]
class UserPageAccess extends Model
{
    protected $table = 'user_page_access';

    protected function casts(): array
    {
        return ['allowed' => 'boolean'];
    }
}
