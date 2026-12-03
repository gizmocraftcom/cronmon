<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Team extends Model
{
    /** @use HasFactory<\Database\Factories\TeamFactory> */
    use HasFactory;

    protected $fillable = ['name'];

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @return HasMany<Cronjob, $this>
     */
    public function jobs(): HasMany
    {
        return $this->hasMany(Cronjob::class);
    }

    public function removeMembers($userIds)
    {
        return $this->members()->detach($userIds);
    }

    public function addMember($userId)
    {
        if ($this->isAlreadyAMember($userId)) {
            return false;
        }

        $this->members()->attach($userId);

        return null;
    }

    protected function isAlreadyAMember($userId)
    {
        return $this->members()->where('user_id', $userId)->first();
    }

    public function delete()
    {
        $this->jobs->each->update(['team_id' => null]);
        return parent::delete();
    }
}
