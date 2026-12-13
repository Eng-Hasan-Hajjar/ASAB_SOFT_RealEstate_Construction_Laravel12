<?php
namespace App\Services\Assistant;

/**
 * Short, bounded follow-up memory («طيب الكهرباء فقط؟»). Stored in the user's own server session,
 * keyed by company + user, expires after 30 minutes, and only holds ids/keys the user was allowed
 * to see when they were resolved — never money, names or text from the database.
 */
final class ConversationContext
{
    private const TTL = 1800;

    public static function key(AssistantScope $s): string { return 'assistant.context.'.$s->companyId().'.'.$s->user->id; }

    public static function get(AssistantScope $s): ?array
    {
        $ctx = session(self::key($s));
        if (!is_array($ctx) || ($ctx['at'] ?? 0) < time() - self::TTL || (int) ($ctx['company_id'] ?? 0) !== $s->companyId()) return null;
        // Grants may have changed since: drop a remembered property the user can no longer see.
        if (!empty($ctx['entities']['property_id']) && !$s->canSeeProperty((int) $ctx['entities']['property_id'])) return null;
        return $ctx;
    }

    public static function put(AssistantScope $s, string $intent, array $entities): void
    {
        $keep = array_intersect_key($entities, array_flip(['property_id', 'unit_id', 'period', 'category', 'status', 'days', 'compare']));
        session([self::key($s) => ['company_id' => $s->companyId(), 'intent' => $intent, 'entities' => $keep, 'at' => time()]]);
    }

    public static function forget(AssistantScope $s): void { session()->forget(self::key($s)); }
}
