<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class PropertyVerification extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['document_number_encrypted','document_number_hash','document_path','document_hash','supporting_documents','admin_notes','ai_flags'];
    protected function casts(): array { return ['document_number_encrypted'=>'encrypted','supporting_documents'=>'array','ai_flags'=>'array','reviewed_at'=>'datetime','ai_checked_at'=>'datetime','expires_at'=>'date']; }
    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
}
