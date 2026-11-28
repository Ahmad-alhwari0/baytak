<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class AppNotification extends Model
{
    use HasUuids;
    protected $table='notifications';
    protected $guarded=['*'];
    protected $hidden=['deduplication_key','email_status','email_sent_at'];
    protected function casts(): array { return ['data'=>'array','read_at'=>'datetime','email_sent_at'=>'datetime']; }
}
