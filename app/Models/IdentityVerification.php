<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class IdentityVerification extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['legal_full_name','national_id_encrypted','national_id_hash','id_front_path','id_back_path','admin_notes','ai_flags'];
    protected function casts(): array { return ['legal_full_name'=>'encrypted','national_id_encrypted'=>'encrypted','document_expires_at'=>'date','ai_flags'=>'array','reviewed_at'=>'datetime','ai_checked_at'=>'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function scopeCurrentApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved')
            ->where(fn ($verification) => $verification->whereNull('document_expires_at')
                ->orWhere('document_expires_at', '>=', now('Asia/Amman')->toDateString()));
    }
}
