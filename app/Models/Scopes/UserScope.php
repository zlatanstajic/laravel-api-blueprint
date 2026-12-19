<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Exceptions\User\UserNotAuthenticatedException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * UserScope
 *
 * A global scope to restrict queries to the authenticated user's records.
 * Queries without an authenticated user throw instead of reading every record.
 *
 * @implements Scope<Model>
 */
class UserScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     *
     * @throws UserNotAuthenticatedException
     */
    public function apply(Builder $builder, Model $model): void
    {
        throw_unless(Auth::check(), UserNotAuthenticatedException::class);

        $builder->where('user_id', Auth::id());
    }
}
