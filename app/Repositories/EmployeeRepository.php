<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\CompanyCollaboratorType;
use App\Models\Employee;
use BackedEnum;
use App\Models\EmployeeDocument;
use App\Support\Auth\ConstrainEmployeesByGrants;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

final class EmployeeRepository
{
    /**
     * @param  array{job_title_id?: int, hired_from?: string, hired_to?: string, eps?: string, type_id?: int, assignment?: string}  $filters
     */
    public function paginateForCompany(
        int $companyId,
        int $perPage = 15,
        ?string $search = null,
        string $status = 'active',
        array $filters = [],
    ): LengthAwarePaginator {
        $query = Employee::query()
            ->with(['jobTitle', 'collaboratorType', 'user', 'securityCompany:id,legal_name,trade_name', 'supervisorPosts.installation:id,name'])
            ->where('security_company_id', $companyId);
        $this->constrainByGrants($query);

        if ($status === 'archived') {
            $query->where('is_active', false);
        } elseif ($status !== 'all') {
            $query->where('is_active', true);
        }

        $jobTitleId = (int) ($filters['job_title_id'] ?? 0);
        if ($jobTitleId > 0) {
            $query->where('job_title_id', $jobTitleId);
        }

        if (is_string($filters['hired_from'] ?? null) && $filters['hired_from'] !== '') {
            $query->whereDate('hired_on', '>=', $filters['hired_from']);
        }
        if (is_string($filters['hired_to'] ?? null) && $filters['hired_to'] !== '') {
            $query->whereDate('hired_on', '<=', $filters['hired_to']);
        }

        $eps = trim((string) ($filters['eps'] ?? ''));
        if ($eps !== '') {
            $query->where('eps_name', $eps);
        }

        $typeId = (int) ($filters['type_id'] ?? 0);
        if ($typeId > 0) {
            $query->where('collaborator_type_id', $typeId);
        }

        $assignment = (string) ($filters['assignment'] ?? '');
        if ($assignment === 'posted') {
            $query->whereHas('supervisorPosts');
        } elseif ($assignment === 'unposted') {
            $query->whereDoesntHave('supervisorPosts');
        }

        if ($search !== null && $search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $needle = mb_strtolower($search);
            $query->where(function ($q) use ($like, $needle): void {
                $q->where('first_names', 'like', $like)
                    ->orWhere('last_name_paternal', 'like', $like)
                    ->orWhere('last_name_maternal', 'like', $like)
                    ->orWhere('document_number', 'like', $like)
                    ->orWhere('document_type', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('eps_name', 'like', $like)
                    ->orWhereRaw("CONCAT_WS(' ', document_type, document_number) LIKE ?", [$like])
                    ->orWhereRaw("CONCAT_WS(' ', first_names, last_name_paternal, last_name_maternal) LIKE ?", [$like])
                    ->orWhereRaw("DATE_FORMAT(hired_on, '%d/%m/%Y') LIKE ?", [$like])
                    ->orWhereHas('jobTitle', fn ($title) => $title->where('name', 'like', $like))
                    ->orWhereHas('securityCompany', fn ($company) => $company
                        ->where('legal_name', 'like', $like)
                        ->orWhere('trade_name', 'like', $like))
                    ->orWhereHas('supervisorPosts', function ($post) use ($like): void {
                        $post->where('name', 'like', $like)
                            ->orWhereHas('installation', fn ($installation) => $installation->where('name', 'like', $like));
                    });

                if (in_array($needle, ['activo', 'activos'], true)) {
                    $q->orWhere('is_active', true);
                }
                if (in_array($needle, ['archivado', 'archivados'], true)) {
                    $q->orWhere('is_active', false);
                }
            });
        }

        return $this->orderByVisibleName($query)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return array{total: int, active: int, archived: int, posted: int, unposted: int, types: list<array{id: int, name: string, count: int}>}
     */
    public function summaryForCompany(int $companyId): array
    {
        $base = Employee::query()->where('security_company_id', $companyId);
        $this->constrainByGrants($base);

        $total = (clone $base)->count();
        $active = (clone $base)->where('is_active', true)->count();
        $posted = (clone $base)->whereHas('supervisorPosts')->count();
        $counts = (clone $base)
            ->selectRaw('collaborator_type_id, COUNT(*) as total')
            ->groupBy('collaborator_type_id')
            ->pluck('total', 'collaborator_type_id');
        $names = CompanyCollaboratorType::query()
            ->whereIn('id', $counts->keys())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'total' => $total,
            'active' => $active,
            'archived' => $total - $active,
            'posted' => $posted,
            'unposted' => $total - $posted,
            'types' => $names->map(fn ($type) => [
                'id' => (int) $type->id,
                'name' => (string) $type->name,
                'count' => (int) ($counts[$type->id] ?? 0),
            ])->values()->all(),
        ];
    }

    /**
     * @return list<array{id: int, document_number: string, name: string, email: ?string, job_title: ?string}>
     */
    public function searchWithoutUser(int $companyId, string $query, int $limit = 15): array
    {
        $term = trim($query);
        if (mb_strlen($term) < 2) {
            return [];
        }

        $like = '%'.$term.'%';

        return Employee::query()
            ->with('jobTitle')
            ->where('security_company_id', $companyId)
            ->where('is_active', true)
            ->whereNull('ceased_at')
            ->whereDoesntHave('user')
            ->where(function ($q) use ($like, $term): void {
                $q->where('document_number', 'like', $term.'%')
                    ->orWhere('document_number', 'like', $like)
                    ->orWhere('first_names', 'like', $like)
                    ->orWhere('last_name_paternal', 'like', $like)
                    ->orWhere('last_name_maternal', 'like', $like);
            })
            ->orderBy('document_number')
            ->limit($limit)
            ->get()
            ->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'document_number' => $employee->document_number,
                'name' => $employee->fullName(),
                'email' => $employee->email,
                'job_title' => $employee->jobTitle?->name,
            ])
            ->values()
            ->all();
    }

    public function paginateForPersonnelDocuments(
        int $companyId,
        ?string $search = null,
        int $perPage = 24,
        ?int $assignedToClientId = null,
        ?array $assignedInstallationIds = null,
        ?string $tenure = null,
        ?string $indexing = null,
        ?string $folder = null,
    ): LengthAwarePaginator {
        $query = Employee::query()
            ->select('employees.*')
            ->where('security_company_id', $companyId)
            ->where('is_active', true)
            ->withCount([
                'documents as documents_count' => fn (Builder $q) => $q
                    ->where('not_applicable', false)
                    ->where('disk_path', '!=', ''),
            ])
            ->addSelect([
                'folders_count' => EmployeeDocument::query()
                    ->selectRaw('count(distinct folder)')
                    ->whereColumn('employee_id', 'employees.id')
                    ->where('not_applicable', false)
                    ->where('disk_path', '!=', ''),
            ]);

        if ($assignedToClientId !== null) {
            $query->assignedToClient($assignedToClientId);
        }
        $installationIds = $assignedInstallationIds ?? [];
        if ($installationIds !== []) {
            $query->assignedToInstallations($installationIds);
        }
        $this->constrainByGrants($query, 'documents');
        $this->applyDocumentSearch($query, $search);
        $this->applyTenure($query, $tenure);
        $this->applyIndexingState($query, $indexing);
        $this->applyDocumentFolder($query, $folder);

        return $this->orderByVisibleName($query)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return array{folders: list<array{key: string, workers: int, bytes: int, files: int}>, workers: int, bytes: int, files: int}
     */
    public function personnelFolderStats(int $companyId): array
    {
        $employees = Employee::query()
            ->where('security_company_id', $companyId)
            ->where('is_active', true);
        $this->constrainByGrants($employees, 'documents');

        $files = EmployeeDocument::query()
            ->whereIn('employee_id', $employees->select('employees.id'))
            ->where('not_applicable', false)
            ->where('disk_path', '!=', '');

        $byFolder = (clone $files)
            ->groupBy('folder')
            ->selectRaw('folder, count(distinct employee_id) as workers, coalesce(sum(size_bytes), 0) as bytes, count(*) as files')
            ->get();

        $total = (clone $files)
            ->selectRaw('count(distinct employee_id) as workers, coalesce(sum(size_bytes), 0) as bytes, count(*) as files')
            ->first();

        $folders = [];
        foreach ($byFolder as $row) {
            $key = $row->folder instanceof BackedEnum ? $row->folder->value : (string) $row->folder;
            $folders[] = [
                'key' => $key,
                'workers' => (int) $row->workers,
                'bytes' => (int) $row->bytes,
                'files' => (int) $row->files,
            ];
        }

        return [
            'folders' => $folders,
            'workers' => (int) ($total->workers ?? 0),
            'bytes' => (int) ($total->bytes ?? 0),
            'files' => (int) ($total->files ?? 0),
        ];
    }

    private function applyDocumentFolder(Builder $query, ?string $folder): void
    {
        if ($folder === null || $folder === '') {
            return;
        }

        $query->whereHas('documents', function (Builder $docs) use ($folder): void {
            $docs->where('not_applicable', false)->where('disk_path', '!=', '');
            if ($folder !== 'all') {
                $docs->where('folder', $folder);
            }
        });
    }

    private function applyDocumentSearch(Builder $query, ?string $search): void
    {
        $words = preg_split('/\s+/u', trim((string) $search)) ?: [];
        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }

            $term = '%'.addcslashes($word, '\\%_').'%';
            $query->where(function (Builder $inner) use ($term): void {
                $inner->where('first_names', 'like', $term)
                    ->orWhere('last_name_paternal', 'like', $term)
                    ->orWhere('last_name_maternal', 'like', $term)
                    ->orWhere('document_number', 'like', $term);
            });
        }
    }

    private function applyTenure(Builder $query, ?string $tenure): void
    {
        if ($tenure === null || $tenure === '') {
            return;
        }

        if ($tenure === 'none') {
            $query->whereNull('hired_on');

            return;
        }

        $today = now()->startOfDay();
        match ($tenure) {
            'lt1' => $query->whereDate('hired_on', '>', $today->copy()->subYear()),
            'y1_3' => $query
                ->whereDate('hired_on', '<=', $today->copy()->subYear())
                ->whereDate('hired_on', '>', $today->copy()->subYears(3)),
            'y3_5' => $query
                ->whereDate('hired_on', '<=', $today->copy()->subYears(3))
                ->whereDate('hired_on', '>', $today->copy()->subYears(5)),
            'gt5' => $query->whereDate('hired_on', '<=', $today->copy()->subYears(5)),
            default => null,
        };
    }

    private function applyIndexingState(Builder $query, ?string $indexing): void
    {
        if ($indexing === 'on') {
            $query->where('indexing_enabled', true);
        } elseif ($indexing === 'off') {
            $query->where('indexing_enabled', false);
        }
    }

    public function paginateForClientPosts(
        int $companyId,
        int $clientId,
        ?array $installationIds,
        int $perPage = 25,
        ?string $search = null,
    ): LengthAwarePaginator {
        $query = Employee::query()
            ->with(['jobTitle'])
            ->where('security_company_id', $companyId)
            ->where('is_active', true)
            ->assignedToClient($clientId);
        if ($installationIds !== null && $installationIds !== []) {
            $query->assignedToInstallations($installationIds);
        }
        $this->constrainByGrants($query, 'employees');
        if ($search !== null && $search !== '') {
            $term = '%'.$search.'%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where('first_names', 'like', $term)
                    ->orWhere('last_name_paternal', 'like', $term)
                    ->orWhere('last_name_maternal', 'like', $term)
                    ->orWhere('document_number', 'like', $term);
            });
        }

        return $query
            ->orderBy('last_name_paternal')
            ->orderBy('first_names')
            ->paginate($perPage)
            ->withQueryString();
    }

    private function orderByVisibleName(Builder $query): Builder
    {
        return $query
            ->orderBy('first_names')
            ->orderBy('last_name_paternal')
            ->orderBy('last_name_maternal');
    }

    private function constrainByGrants(Builder $query, string $module = 'employees'): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        app(ConstrainEmployeesByGrants::class)->apply($query, $user, $module);
    }
}
