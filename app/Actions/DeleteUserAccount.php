<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

/**
 * Deletes an account and all its data, in one transaction: everything goes or
 * nothing does. AI call logs stay, without a link to the person.
 *
 * The dishes go first. A recipe line can point to an ingredient, and that
 * foreign key has no delete rule on purpose (BR09): PostgreSQL refuses to
 * cascade from the user to the ingredients while a recipe line uses them.
 */
class DeleteUserAccount
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            // Cascades to recipe lines, allergens and places in menus.
            $user->dishes()->delete();

            // Keyed by email, without a foreign key.
            Password::deleteToken($user);

            // Cascades to ingredients, menus, sections and passkeys.
            $user->delete();
        });
    }
}
