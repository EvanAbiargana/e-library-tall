<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $fillable = ['user_id', 'activity', 'description'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $activity, ?string $description = null): void
    {
        static::create(['user_id' => auth()->id(), 'activity' => $activity, 'description' => $description]);
    }
}
