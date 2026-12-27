<?php

namespace App\Services\Assistant;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Loopback-only client from an authenticated Laravel web session to the shared V23 engine
 * (the same agent.py used by Telegram and WhatsApp). Identity fields are derived exclusively
 * from the authenticated Eloquent User, never from request input.
 */
class V23ConversationClient
{
    public function enabled(): bool
    {
        return (bool) config('assistant.v23_bridge.enabled', false);
    }

    public function supports(User $user): bool
    {
        if (!$this->enabled() || !$user->is_active || $user->role === 'field_worker') return false;
        try {
            return (int) $user->company_id === (int) \App\Support\AgentOperations::C
                && (int) \App\Support\AgentOperations::company()->id === (int) $user->company_id;
        } catch (Throwable) {
            return false;
        }
    }

    private function endpoint(): ?string
    {
        $url = (string) config('assistant.v23_bridge.url', '');
        $host = parse_url($url, PHP_URL_HOST);
        if (!in_array($host, ['127.0.0.1', 'localhost', '::1', '[::1]'], true)) return null;
        if (!str_starts_with($url, 'http://')) return null;
        return $url;
    }

    public function customerId(User $user): string
    {
        return 'web-c'.(int) $user->company_id.'-u'.(int) $user->id;
    }

    public function ask(User $user, string $question, bool $resetContext = false): ?array
    {
        if (!$this->supports($user) || ($url = $this->endpoint()) === null) return null;
        $trace = bin2hex(random_bytes(12));
        try {
            $res = Http::timeout((float) config('assistant.v23_bridge.timeout', 48))
                ->acceptJson()->asJson()->post($url, [
                    'customer_id' => $this->customerId($user),
                    'message_id' => 'web-'.(int) $user->id.'-'.$trace,
                    'text' => $question,
                    'reset_context' => $resetContext,
                    'channel' => 'web',
                    'web_user' => (int) $user->id,
                    'trace_id' => $trace,
                ]);
            if (!$res->successful()) return null;
            $data = $res->json();
            if (!is_array($data) || !is_string($data['reply'] ?? null) || trim($data['reply']) === '') return null;

            $state = in_array($data['action_state'] ?? '', ['read_only', 'proposed', 'completed', 'cancelled'], true)
                ? $data['action_state'] : 'read_only';
            $out = [
                'answer' => $data['reply'],
                'intent' => mb_substr((string) ($data['intent'] ?? $data['kind'] ?? 'general'), 0, 60),
                'confidence' => 1.0,
                'action_state' => $state,
                'sources' => is_array($data['sources'] ?? null) ? $data['sources'] : [],
                'trace_id' => $trace,
                'monitor_logged' => !empty($data['logged_monitor']),
            ];
            if (!empty($data['draft']) && is_array($data['draft']) && preg_match('/^\d{6}$/', (string) ($data['draft']['code'] ?? ''))) {
                $out['action_state'] = 'proposed';
                $out['draft'] = [
                    'code' => (string) $data['draft']['code'],
                    'summary' => (string) ($data['draft']['summary'] ?? ''),
                    'expires_seconds' => 600,
                ];
            }
            if ($state === 'completed' && !empty($data['record']) && is_array($data['record'])) {
                $rec = $data['record'];
                $verified = false;
                if (($rec['type'] ?? '') === 'maintenance_ticket' && !empty($rec['id'])) {
                    $t = \App\Models\MaintenanceTicket::where('company_id', (int) $user->company_id)->whereKey((int) $rec['id'])->first();
                    $verified = (bool) $t && (empty($rec['status']) || $t->status === $rec['status']);
                    if ($verified) $out['details_url'] = route('maintenance.show', ['ticket' => (int) $t->id], false);
                } elseif (($rec['type'] ?? '') === 'worker_task' && !empty($rec['id'])) {
                    $t = \App\Models\WorkerTask::where('company_id', (int) $user->company_id)->whereKey((int) $rec['id'])->first();
                    $verified = (bool) $t && (empty($rec['status']) || $t->status === $rec['status']);
                    if ($verified) $out['details_url'] = route('workers.tasks', [], false);
                }
                if (!$verified) return null;
                $out['record'] = array_intersect_key($rec, array_flip(['type', 'id', 'reference', 'status']));
            }
            return $out;
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('assistant.v23_bridge_failed', ['exception' => get_class($e)]);
            return null;
        }
    }
}
