<?php

namespace App\Policies;

use App\Models\Dish;
use App\Models\User;

/**
 * A chef only ever touches their own dishes (BR01).
 */
class DishPolicy
{
    public function update(User $user, Dish $dish): bool
    {
        return $dish->user_id === $user->id;
    }
}
