<?php

namespace App\Services\Assistant;

use App\Models\User;
use App\Support\{AgentOperations, AgentStaffActions, PropertyAccess};
use Throwable;

/**
 * Server-side adapter from an authenticated Laravel session to the production V23 staff engine.
 * - Identity comes only from the authenticated Eloquent User (never from request input).
 * - No Telegram binding or challenge code is created or required.
 * - Uses a web-namespaced actor hash so web drafts/receipts never collide with Telegram actors.
 * - Reuses AgentStaffActions / AgentOperations verbatim (validation, snapshots, idempotency, transactions, audit).
 */
class V23WebBridge
{
    private const STAFF_OPS = [
        'staff_list', 'staff_lookup', 'staff_prepare', 'staff_confirm',
        'staff_cancel', 'staff_report', 'staff_context',
    ];

    public function available(User $user): bool
    {
        if (!class_exists(AgentStaffActions::class) || !class_exists(AgentOperations::class)) return false;
        if (!$user->is_active) return false;
        try {
            return (int) $user->company_id === (int) AgentStaffActions::C
                && (int) AgentOperations::company()->id === (int) $user->company_id;
        } catch (Throwable) {
            return false;
        }
    }

    /** Mirrors AgentStaffActions::execute entry gate (role + unrestricted property scope + company). */
    public function canPropose(User $user): bool
    {
        return $this->available($user)
            && in_array($user->role, ['company_admin', 'manager'], true)
            && !PropertyAccess::restricted($user)
            && AgentStaffActions::permitted($user, 'staff');
    }

    /** Web actor key in the same 64-hex namespace used by V23 storage, disjoint from Telegram bindings. */
    public function actorFor(User $user): string
    {
        return hash('sha256', 'asab-web-v23|company:'.(int) $user->company_id.'|user:'.(int) $user->id);
    }

    public function execute(User $user, string $op, array $params = []): array
    {
        if (!in_array($op, self::STAFF_OPS, true)) return ['status' => 'forbidden'];
        if (!$this->available($user) || (int) $user->company_id !== (int) $user->getRawOriginal('company_id')) {
            return ['status' => 'forbidden'];
        }
        $company = AgentOperations::company();
        if ((int) $company->id !== (int) $user->company_id) return ['status' => 'forbidden'];

        $actor = $this->actorFor($user);
        $req = array_merge($params, ['op' => $op, 'actor' => $actor, 'channel' => 'web']);
        return AgentOperations::state(
            fn (array &$s) => AgentStaffActions::execute($s, $actor, $user, 'staff', $company, $req)
        );
    }

    /** Read the current principal's own pending draft code (server-side only; never accepted from browser). */
    public function pendingDraftCode(User $user): ?string
    {
        if (!$this->available($user)) return null;
        $actor = $this->actorFor($user);
        return AgentOperations::state(function (array &$s) use ($actor) {
            $d = $s['staff_drafts'][$actor] ?? null;
            return is_array($d) && isset($d['code']) ? (string) $d['code'] : null;
        });
    }
}
