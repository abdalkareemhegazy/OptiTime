<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Faculty extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'code', 'name_ar', 'name_en', 'graduation_hours', 'studying_level',
        'color', 'building_id', 'icon_url', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * The dean. Named through `AssignLeaderAction`, which also gives them the
     * `dean` role over this faculty, so it is not mass-assignable.
     */
    public function dean(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dean_user_id');
    }

    /** Where the faculty is housed. Its rooms may be in other buildings too. */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    /** Courses taught anywhere in this faculty. */
    public function courses(): HasManyThrough
    {
        return $this->hasManyThrough(Course::class, Department::class);
    }

    /** Staff and students attached to one of this faculty's departments. */
    public function members(): HasManyThrough
    {
        return $this->hasManyThrough(User::class, Department::class);
    }
}
