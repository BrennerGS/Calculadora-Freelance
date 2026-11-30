<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    /** @use HasFactory<Factory<Project>> */
    use HasFactory;

    protected $fillable = [
        'project_name',
        'client_name',
        'description',
        'hourly_rate',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'hourly_rate' => 'decimal:2',
        ];
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function getTotalHoursAttribute(): float
    {
        return (float) $this->tasks->sum('estimated_hours');
    }

    public function getEstimatedTotalAttribute(): float
    {
        return round($this->total_hours * (float) $this->hourly_rate, 2);
    }
}
