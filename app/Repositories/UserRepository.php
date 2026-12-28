<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\User;
use App\Services\Auth\UserScopeResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class UserRepository
{
    public function __construct(
        private readonly UserScopeResolver $scopeResolver,
    ) {}

    public function paginateScoped(
        User $actor,
        int $perPage = 15,
        ?string $search = null,
        ?string $status = null,
    ): LengthAwarePaginator {
        return $this->scopedListQuery($actor, $search, $status)
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return Collection<int, User> */
    public function listScoped(User $actor, ?string $status = null): Collection
    {
        return $this->scopedListQuery($actor, null, $status)->get();
    }

    /** @return Builder<User> */
    private function scopedListQuery(User $actor, ?string $search, ?string $status): Builder
    {
        $query = $this->scopeResolver->scopedQuery($actor)
            ->with(['roles', 'securityCompany', 'clients'])
            ->orderBy('name');

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if ($search !== null && $search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    public function paginateClientPanel(
        int $clientId,
        int $perPage = 15,
        ?string $search = null,
        ?string $status = null,
    ): LengthAwarePaginator {
        $query = $this->scopeResolver->clientPanelQuery($clientId)
            ->with(['roles'])
            ->orderBy('name');

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if ($search !== null && $search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function isClientPanelUser(User $user, int $clientId): bool
    {
        return $this->scopeResolver->clientPanelQuery($clientId)->whereKey($user->id)->exists();
    }
}
