<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V13 — photo / document of a maintenance ticket, stored privately per company and served through an authorised route. */
class MaintenanceTicketAttachment extends Model
{
    protected $guarded = ['id'];
    public function uploader() { return $this->belongsTo(User::class, 'uploaded_by'); }
}
