<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WeeklyMenu;

/**
 * A chef only ever sees and changes their own menus (BR01). The public page of
 * a menu does not go through here: it is reached by its QR token.
 */
class WeeklyMenuPolicy
{
    public function view(User $user, WeeklyMenu $menu): bool
    {
        return $menu->user_id === $user->id;
    }

    public function update(User $user, WeeklyMenu $menu): bool
    {
        return $menu->user_id === $user->id;
    }

    public function delete(User $user, WeeklyMenu $menu): bool
    {
        return $menu->user_id === $user->id;
    }
}
