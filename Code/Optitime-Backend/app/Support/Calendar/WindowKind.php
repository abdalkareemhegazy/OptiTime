<?php

namespace App\Support\Calendar;

use App\Enums\WindowType;
use App\Models\User;
use App\Support\Settings\SettingList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A kind of window a term can be given: the work it opens, whom that work
 * concerns, and whether they are told when a window of it opens and the day
 * before it closes.
 *
 * The kinds are one of the installation's settings (`calendar.window_kinds`
 * in `system_settings`); a window names its kind by code
 * (`semester_windows.type`), as the ERD has it. The system's own kinds are
 * known by their codes (App\Enums\WindowType), and the screens of the work
 * they name are held to them. Academic affairs adds kinds of its own for work
 * done outside the system: such a window is shown on the calendars of the
 * people it concerns and announced to them, and holds nothing back, as there
 * is nothing here for it to hold.
 */
final class WindowKind
{
    /** Whom a kind can concern, each with the role that is told of it. */
    public const AUDIENCES = [
        'students' => 'student',
        'teachers' => 'instructor',
        'coordinators' => 'coordinator',
        'exams_office' => 'exam_officer',
    ];

    /** What a kind holds, as the setting keeps it. */
    public const FIELDS = ['name_ar', 'name_en', 'about_ar', 'about_en', 'audiences', 'announces', 'is_active'];

    /**
     * @param  list<string>  $audiences
     */
    public function __construct(
        public readonly string $id,
        public readonly string $code,
        public readonly string $name_ar,
        public readonly string $name_en,
        public readonly ?string $about_ar,
        public readonly ?string $about_en,
        public readonly array $audiences,
        public readonly bool $announces,
        public readonly bool $is_builtin,
        public readonly bool $is_active,
        public readonly int $sort_order,
    ) {}

    public static function list(): SettingList
    {
        return new SettingList('calendar.window_kinds', 'calendar');
    }

    /**
     * Every kind, in the order a term meets them, the added ones last.
     *
     * @return Collection<int, self>
     */
    public static function ordered(): Collection
    {
        return collect(self::list()->all())
            ->map(fn (array $kind) => self::from($kind))
            ->sortBy('sort_order')
            ->values();
    }

    public static function find(?string $code): ?self
    {
        return $code === null ? null : self::ordered()->firstWhere('code', $code);
    }

    public static function findById(string $id): ?self
    {
        return self::ordered()->firstWhere('id', $id);
    }

    /** @param  array<string, mixed>  $kind  as the setting keeps it */
    public static function from(array $kind): self
    {
        return new self(
            id: (string) $kind['id'],
            code: (string) $kind['code'],
            name_ar: (string) ($kind['name_ar'] ?? ''),
            name_en: (string) ($kind['name_en'] ?? ''),
            about_ar: isset($kind['about_ar']) ? (string) $kind['about_ar'] : null,
            about_en: isset($kind['about_en']) ? (string) $kind['about_en'] : null,
            audiences: array_values(array_map('strval', (array) ($kind['audiences'] ?? []))),
            announces: (bool) ($kind['announces'] ?? false),
            is_builtin: (bool) ($kind['is_builtin'] ?? false),
            is_active: (bool) ($kind['is_active'] ?? true),
            sort_order: (int) ($kind['sort_order'] ?? 0),
        );
    }

    /** @return array<string, mixed> as the setting keeps it */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'about_ar' => $this->about_ar,
            'about_en' => $this->about_en,
            'audiences' => $this->audiences,
            'announces' => $this->announces,
            'is_builtin' => $this->is_builtin,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
        ];
    }

    /**
     * What a window of it does to its work: `enforced`, a screen is held to
     * it; `later`, the system's own work whose screen is still to come;
     * `calendar`, work done outside the system, shown and announced only.
     */
    public function holding(): string
    {
        return match (true) {
            ! $this->is_builtin => 'calendar',
            (bool) WindowType::tryFrom($this->code)?->enforced() => 'enforced',
            default => 'later',
        };
    }

    /** The people told of its windows: the roles of the audiences it concerns. */
    public function recipients(): Builder
    {
        $roles = array_values(array_intersect_key(self::AUDIENCES, array_flip($this->audiences)));

        return User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->whereIn('code', $roles));
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'about_ar' => $this->about_ar,
            'about_en' => $this->about_en,
            'audiences' => $this->audiences,
            'announces' => $this->announces,
            'is_builtin' => $this->is_builtin,
            'is_active' => $this->is_active,
            'holding' => $this->holding(),
        ];
    }
}
