<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BlockedUser extends Model
{
    use HasFactory;

    protected $fillable = [
        'blocker_id',
        'blocked_id',
    ];

    // Relationships
    public function blocker()
    {
        return $this->belongsTo(User::class, 'blocker_id');
    }

    public function blocked()
    {
        return $this->belongsTo(User::class, 'blocked_id');
    }

    // Helper Methods
    public function isBlockedBy(User $user): bool
    {
        return $this->blocker_id === $user->id;
    }

    public function isBlocking(User $user): bool
    {
        return $this->blocked_id === $user->id;
    }
}