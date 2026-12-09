<?php
namespace App\Observers;

use App\Models\{MaintenanceTicket, MaintenanceTicketEvent};

/**
 * V11-F28 — every ticket, however it is created or edited (generic module form, maintenance board,
 * tenant phone portal), gets a reference and an append-only activity trail. F29: nothing here (or
 * anywhere in the maintenance flow) creates invoices, payments or ledger entries.
 */
class MaintenanceTicketObserver
{
    public function creating(MaintenanceTicket $t): void
    {
        $t->reference ??= 'MT-'.now()->format('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
        $t->status ??= 'open';
        if (in_array($t->status, ['resolved', 'closed'], true)) $t->closed_at ??= now();
    }

    public function created(MaintenanceTicket $t): void
    {
        $this->log($t, 'created', null, $t->status, $t->source === 'phone_portal' ? 'طلب مقدم من المستأجر عبر رقم الجوال' : null);
    }

    public function updating(MaintenanceTicket $t): void
    {
        if ($t->isDirty('status')) {
            $t->closed_at = in_array($t->status, ['resolved', 'closed'], true) ? ($t->closed_at ?? now()) : null;
        }
    }

    public function updated(MaintenanceTicket $t): void
    {
        if ($t->wasChanged('status')) $this->log($t, 'status', $t->getOriginal('status'), $t->status, request()?->input('event_note'));
        if ($t->wasChanged('assigned_to')) $this->log($t, 'assigned', null, null, 'تكليف: '.($t->assignee?->name ?? 'بدون مسؤول'));
        // V13: executor / responsible worker (staff that may have no login).
        if ($t->wasChanged('worker_id')) $this->log($t, 'assigned', null, null, 'المنفذ: '.($t->worker()->first()?->name ?? 'بدون منفذ'));
        if ($t->wasChanged('responsible_worker_id')) $this->log($t, 'assigned', null, null, 'المسؤول/الحارس: '.($t->responsibleWorker()->first()?->name ?? 'بدون'));
    }

    private function log(MaintenanceTicket $t, string $event, ?string $from, ?string $to, ?string $note): void
    {
        MaintenanceTicketEvent::create(['company_id' => $t->company_id, 'maintenance_ticket_id' => $t->id, 'user_id' => auth()->id(),
            'event' => $event, 'from_status' => $from, 'to_status' => $to, 'note' => $note ? mb_substr((string) $note, 0, 1000) : null]);
    }
}
