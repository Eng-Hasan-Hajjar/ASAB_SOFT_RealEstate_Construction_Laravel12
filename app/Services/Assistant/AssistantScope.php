<?php
namespace App\Services\Assistant;

use App\Models\{Company, User};
use App\Support\{PropertyAccess, Workspace};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Authorization context of ONE assistant request. Every query the engine runs goes through it:
 * company_id is always applied, property grants are applied for restricted staff, and money is
 * only shown to finance roles. Built from the authenticated session — never from the question text.
 */
final class AssistantScope
{
    public const FINANCE_ROLES = ['company_admin', 'manager', 'accountant'];
    public const MANAGER_ROLES = ['company_admin', 'manager'];

    /** @param int[]|null $propertyIds null = every property of the company */
    private function __construct(public readonly Company $company, public readonly User $user, public readonly string $role, public readonly ?array $propertyIds) {}

    public static function current(User $user): self
    {
        $company = Workspace::company();
        abort_unless($company && (int) $company->id === (int) Workspace::companyId(), 403);
        $ids = PropertyAccess::restricted($user) ? array_values(array_map('intval', PropertyAccess::grantedPropertyIds($user))) : null;
        return new self($company, $user, (string) Workspace::role(), $ids);
    }

    public function companyId(): int { return (int) $this->company->id; }
    public function finance(): bool { return in_array($this->role, self::FINANCE_ROLES, true); }
    public function manager(): bool { return in_array($this->role, self::MANAGER_ROLES, true); }
    public function restricted(): bool { return $this->propertyIds !== null; }
    public function money($amount): string { return $this->company->money($amount); }

    /** Apply property grants to a query whose rows carry property_id (null property rows are hidden from restricted staff). */
    public function byProperty(Builder|QueryBuilder $q, string $column = 'property_id'): Builder|QueryBuilder
    {
        if ($this->propertyIds !== null) $q->whereIn($column, $this->propertyIds ?: [-1]);
        return $q;
    }

    public function canSeeProperty(?int $propertyId): bool
    {
        return $this->propertyIds === null || ($propertyId !== null && in_array($propertyId, $this->propertyIds, true));
    }

    /** Cache-key fragment so cached figures never cross companies, users' grants or roles. */
    public function cacheKey(string $name): string
    {
        return 'asab-assistant:'.$this->companyId().':'.$this->role.':'.md5(json_encode($this->propertyIds)).':'.$name;
    }
}
