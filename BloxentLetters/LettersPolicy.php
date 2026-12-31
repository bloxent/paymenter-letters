<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use App\Models\User;
use App\Policies\BasePolicy;
use Illuminate\Database\Eloquent\Model;
use Paymenter\Extensions\Others\BloxentLetters\Models\Letter;

class LettersPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('admin.bxletters.view');
    }

    public function view(User $user, Model $one): bool
    {
        return $user->hasPermission('admin.bxletters.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('admin.bxletters.update');
    }

    /** What has gone out is not written anew. */
    public function update(User $user, Model $one): bool
    {
        return $user->hasPermission('admin.bxletters.update') && ! ($one instanceof Letter && ! $one->trigger && $one->state !== 'draft');
    }

    public function delete(User $user, Model $one): bool
    {
        return ! ($one instanceof Letter && $one->state === 'sending') && $user->hasPermission('admin.bxletters.update');
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
