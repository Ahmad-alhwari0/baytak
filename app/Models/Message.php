<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Message extends Model
{
    use \Illuminate\Database\Eloquent\SoftDeletes;
    protected $guarded=['*'];
    protected function casts(): array { return ['sent_at'=>'datetime']; }
    public function reactions() { return $this->hasMany(MessageReaction::class); }
}
