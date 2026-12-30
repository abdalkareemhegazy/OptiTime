<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Something a room offers (Phase 5, step 2): a projector, a smart board,
 * computers, a sound system. A room holds a feature in a quantity (28
 * computers); the timetable will match a section's needs against them.
 */
class Feature extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'name_ar', 'name_en', 'icon', 'sort', 'is_active'];

    protected $casts = [
        'sort' => 'integer',
        'is_active' => 'boolean',
    ];

    /** The catalogue a new installation starts with: key => [name_ar, name_en, icon]. */
    public const STANDARD = [
        'projector' => ['جهاز عرض', 'Projector', 'bi bi-projector'],
        'smart_board' => ['سبورة ذكية', 'Smart board', 'bi bi-easel3'],
        'whiteboard' => ['سبورة بيضاء', 'Whiteboard', 'bi bi-easel2'],
        'display_screen' => ['شاشة عرض كبيرة', 'Large display', 'bi bi-display'],
        'pcs' => ['حواسيب', 'Computers', 'bi bi-pc-display'],
        'sound_system' => ['نظام صوتي', 'Sound system', 'bi bi-speaker'],
        'microphone' => ['ميكروفون', 'Microphone', 'bi bi-mic'],
        'video_conference' => ['مؤتمرات مرئية', 'Video conferencing', 'bi bi-camera-video'],
        'air_conditioning' => ['تكييف', 'Air conditioning', 'bi bi-snow'],
        'lab_benches' => ['طاولات مخبرية', 'Lab benches', 'bi bi-grid-3x2-gap'],
        'network_points' => ['نقاط شبكة', 'Network points', 'bi bi-ethernet'],
        'printer' => ['طابعة', 'Printer', 'bi bi-printer'],
    ];

    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'room_features')
            ->using(RoomFeature::class)
            ->withPivot('quantity')
            ->withTimestamps();
    }
}
