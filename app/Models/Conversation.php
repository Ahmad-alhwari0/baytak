<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Conversation extends Model
{
    protected $guarded=['*'];
    protected $hidden=['conversation_key'];
    protected function casts(): array { return ['last_message_at'=>'datetime','participant_one_last_read_at'=>'datetime','participant_two_last_read_at'=>'datetime']; }
    public function messages() { return $this->hasMany(Message::class); }
    public function participantOne() { return $this->belongsTo(User::class,'participant_one_id'); }
    public function participantTwo() { return $this->belongsTo(User::class,'participant_two_id'); }
    public function scopeForUser($query,int $id) { return $query->where(fn ($q)=>$q->where('participant_one_id',$id)->orWhere('participant_two_id',$id)); }
}
