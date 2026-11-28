<?php
namespace App\Services\Property;
use App\Models\IdentityVerification;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
class IdentityService
{
    public function submit(User $owner,UploadedFile $front,UploadedFile $back): IdentityVerification
    {
        $paths=[];
        try {
            return DB::transaction(function () use ($owner,$front,$back,&$paths) {
                User::lockForUpdate()->findOrFail($owner->id);
                $previous=IdentityVerification::where('user_id',$owner->id)->latest('id')->lockForUpdate()->first();
                if ($previous && in_array($previous->status,['pending','under_review'],true)) abort(409);
                if ($previous && $previous->status==='approved') {
                    if (!$previous->document_expires_at || $previous->document_expires_at->toDateString()>=now('Asia/Amman')->toDateString()) abort(409);
                    $previous->status='expired'; $previous->national_id_hash=null; $previous->save();
                }
                foreach ([$front,$back] as $file) {
                    $path=$file->store('identity-documents','local');
                    if (!$path) throw new RuntimeException('Unable to store identity document.');
                    $paths[]=$path;
                }
                $record=new IdentityVerification();
                $record->user_id=$owner->id; $record->id_front_path=$paths[0]; $record->id_back_path=$paths[1];
                $record->status='pending'; $record->save();
                return $record->refresh();
            });
        } catch (Throwable $e) { if ($paths) Storage::disk('local')->delete($paths); throw $e; }
    }
    public function review(User $admin,int $id,array $data): IdentityVerification
    {
        try {
            return DB::transaction(function () use ($admin,$id,$data) {
                $target=IdentityVerification::findOrFail($id);
                $owner=User::lockForUpdate()->findOrFail($target->user_id);
                $record=IdentityVerification::where('user_id',$owner->id)->latest('id')->lockForUpdate()->firstOrFail();
                abort_unless($record->id===$target->id && in_array($record->status,['pending','under_review'],true),409);
                if ($data['decision']==='approved') {
                    abort_unless($owner->role->value==='owner' && $owner->status->value==='active' && $owner->email_verified_at!==null,409);
                    abort_unless(Storage::disk('local')->exists($record->id_front_path) && Storage::disk('local')->exists($record->id_back_path),409);
                    $record->legal_full_name=$data['legal_full_name'];
                    $record->national_id_encrypted=$data['national_id'];
                    $record->national_id_hash=hash_hmac('sha256','national-id:'.$data['national_id'],(string) config('app.key'));
                    $record->document_expires_at=$data['document_expires_at'] ?? null;
                }
                $record->status=$data['decision']; $record->reviewed_by=$admin->id; $record->reviewed_at=now();
                $record->rejection_reason=$data['rejection_reason'] ?? null; $record->admin_notes=$data['admin_notes'] ?? null;
                $record->save();
                return $record->refresh();
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['national_id'=>['This identity is already associated with an approved verification.']]);
        }
    }
    public function revoke(User $admin,int $id,string $reason): IdentityVerification
    {
        return DB::transaction(function () use ($admin,$id,$reason) {
            $target=IdentityVerification::findOrFail($id);
            User::lockForUpdate()->findOrFail($target->user_id);
            $record=IdentityVerification::lockForUpdate()->findOrFail($id);
            abort_unless($record->status==='approved',409);
            $record->status='revoked'; $record->national_id_hash=null;
            $record->reviewed_by=$admin->id; $record->reviewed_at=now(); $record->rejection_reason=$reason; $record->save();
            Property::where('owner_id',$record->user_id)->where('status','published')->update([
                'status'=>'suspended','rejection_reason'=>'Owner identity verification revoked.','reviewed_by'=>$admin->id,'reviewed_at'=>now(),
            ]);
            return $record->refresh();
        }, attempts: 3);
    }
}
