<?php

namespace App\Support\Resources;

/**
 * How v1's counted kit reads in the terms of Phase 5, step 2.
 *
 * A v1 resource was a kind of thing with a free-text type ("projector",
 * "lab-kit"), a quantity, and the rooms it was installed in. It becomes two
 * things: the room features the timetable matches against (a room with a
 * projector), and tagged units of equipment (PRJ-0001, PRJ-0002…). This class
 * holds the reading of a v1 row; the migration and its rollback use it.
 */
final class LegacyKit
{
    /** v1 types whose rooms offer a feature, by the feature's key. */
    private const FEATURE_OF_TYPE = [
        'projector' => 'projector',
        'whiteboard' => 'whiteboard',
        'smart_board' => 'smart_board',
        'smartboard' => 'smart_board',
        'screen' => 'display_screen',
        'display' => 'display_screen',
        'speaker' => 'sound_system',
        'sound' => 'sound_system',
        'audio' => 'sound_system',
        'microphone' => 'microphone',
        'computer' => 'pcs',
        'network' => 'network_points',
        'printer' => 'printer',
        'ac' => 'air_conditioning',
        'air_conditioning' => 'air_conditioning',
        'video_conference' => 'video_conference',
    ];

    private const CATEGORY_OF_TYPE = [
        'computer' => 'computer',
        'projector' => 'projector',
        'screen' => 'display',
        'display' => 'display',
        'smart_board' => 'display',
        'smartboard' => 'display',
        'speaker' => 'audio',
        'sound' => 'audio',
        'audio' => 'audio',
        'microphone' => 'audio',
        'network' => 'network',
        'printer' => 'printer',
        'lab-kit' => 'lab_device',
        'lab_kit' => 'lab_device',
        'microscope' => 'microscope',
        'oscilloscope' => 'oscilloscope',
        'vr' => 'vr',
        'furniture' => 'furniture',
        'whiteboard' => 'furniture',
    ];

    /** And back, for the rollback: a category's v1 type. */
    private const TYPE_OF_CATEGORY = [
        'computer' => 'computer',
        'projector' => 'projector',
        'display' => 'screen',
        'audio' => 'speaker',
        'network' => 'network',
        'printer' => 'printer',
        'lab_device' => 'lab-kit',
        'microscope' => 'lab-kit',
        'oscilloscope' => 'lab-kit',
        'vr' => 'vr',
        'furniture' => 'furniture',
        'other' => 'other',
    ];

    public static function categoryFor(?string $type, ?string $nameEn, ?string $nameAr): string
    {
        $type = self::key($type);
        $names = mb_strtolower(trim($nameEn.' '.$nameAr));

        if ($type === 'lab_kit' || $type === 'lab-kit' || $type === 'device' || $type === 'other' || $type === '') {
            return match (true) {
                self::mentions($names, ['microscope', 'مجهر']) => 'microscope',
                self::mentions($names, ['oscilloscope', 'راسم']) => 'oscilloscope',
                self::mentions($names, ['virtual reality', ' vr', 'vr ', 'واقع افتراضي']) => 'vr',
                self::mentions($names, ['laptop', 'computer', 'tablet', 'حاسوب', 'حاسب', 'لوحي']) => 'computer',
                $type === 'lab-kit' || $type === 'lab_kit' => 'lab_device',
                default => 'other',
            };
        }

        if ($type === 'whiteboard' && self::mentions($names, ['smart', 'ذكي'])) {
            return 'display';
        }

        return self::CATEGORY_OF_TYPE[$type] ?? 'other';
    }

    /** The feature a room holding this kit offers, or null for kit that is no feature (a testing rig). */
    public static function featureFor(?string $type, ?string $nameEn, ?string $nameAr): ?string
    {
        $type = self::key($type);
        $names = mb_strtolower(trim($nameEn.' '.$nameAr));

        if ($type === 'furniture') {
            return self::mentions($names, ['bench', 'طاولات مخبر', 'طاولات مختبر']) ? 'lab_benches' : null;
        }
        if ($type === 'whiteboard' && self::mentions($names, ['smart', 'ذكي'])) {
            return 'smart_board';
        }

        return self::FEATURE_OF_TYPE[$type] ?? null;
    }

    /** Laptops, wireless microphones and VR sets travel; installed kit does not. */
    public static function isPortable(?string $type, ?string $nameEn, ?string $nameAr): bool
    {
        $type = self::key($type);
        $names = mb_strtolower(trim($nameEn.' '.$nameAr));

        return in_array($type, ['device', 'vr', 'microphone'], true)
            || self::mentions($names, ['laptop', 'portable', 'wireless', 'محمول', 'لاسلكي', 'متنقل']);
    }

    /**
     * Whether a room holds many of this kit (a lab's computers, its benches
     * and devices, a hall's microphones) or one (a projector, a printer).
     */
    public static function manyPerRoom(?string $type): bool
    {
        return in_array(self::key($type), [
            'computer', 'device', 'furniture', 'lab-kit', 'lab_kit', 'microphone', 'microscope', 'oscilloscope', 'vr',
        ], true);
    }

    /** v1 kept available / maintenance / unavailable for the whole stock. */
    public static function statusFor(?string $status): string
    {
        return match ((string) $status) {
            'maintenance' => 'maintenance',
            'unavailable' => 'out_of_service',
            default => 'available',
        };
    }

    /**
     * The v1 type a kind of unit goes back to. The names tell apart what one
     * category holds (a microphone from a speaker, a whiteboard from a
     * bench), so migrating forwards again gives the same features.
     */
    public static function typeFor(string $category, ?string $nameEn = null, ?string $nameAr = null): string
    {
        $names = mb_strtolower(trim($nameEn.' '.$nameAr));

        return match (true) {
            $category === 'audio' && self::mentions($names, ['microphone', 'ميكروفون', 'مايك']) => 'microphone',
            $category === 'furniture' && self::mentions($names, ['whiteboard', 'سبورة']) => 'whiteboard',
            $category === 'display' && self::mentions($names, ['smart', 'ذكي']) => 'smart_board',
            $category === 'computer' && self::mentions($names, ['laptop', 'محمول']) => 'device',
            default => self::TYPE_OF_CATEGORY[$category] ?? 'other',
        };
    }

    private static function key(?string $type): string
    {
        return str_replace(' ', '_', mb_strtolower(trim((string) $type)));
    }

    /** @param  list<string>  $words */
    private static function mentions(string $haystack, array $words): bool
    {
        $haystack = ' '.$haystack.' ';
        foreach ($words as $word) {
            if (str_contains($haystack, $word)) {
                return true;
            }
        }

        return false;
    }
}
