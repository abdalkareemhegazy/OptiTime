<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A scheduling rule that belongs to one thing: a teacher, a room, a course, a
 * department, a college — or the whole university, which is what `global`
 * means.
 *
 * @property string $scope_type
 * @property string|null $scope_id
 * @property string $rule_key
 * @property array<string, mixed> $value
 * @property bool $is_hard
 * @property int $weight
 * @property bool $is_active
 */
class SchedulingConstraint extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'scope_type', 'scope_id', 'rule_key', 'value', 'is_hard', 'weight', 'is_active', 'created_by',
    ];

    protected $casts = [
        'value' => 'array',
        'is_hard' => 'boolean',
        'is_active' => 'boolean',
        'weight' => 'integer',
    ];
}
