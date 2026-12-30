<?php

namespace App\Http\Controllers\Api\Resources;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Feature;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The catalogue of room features (API reference §7, `/rooms/{id}/features`
 * reads from it): what a room can offer, named once so that rooms, sections'
 * needs and the free-room search all speak of the same things.
 *
 * A feature's key is what the timetable will match on, so it is set when the
 * feature is made and kept. One that rooms hold cannot be deleted; it can be
 * switched off, which keeps it on those rooms and out of the choices.
 */
class FeatureController extends Controller
{
    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{1,39}$/';

    public function index(): JsonResponse
    {
        $rows = Feature::query()
            ->withCount('rooms')
            ->orderBy('sort')
            ->orderBy('name_en')
            ->get()
            ->map(fn (Feature $feature) => $this->present($feature));

        return response()->json($rows->values()->all());
    }

    public function store(Request $request): JsonResponse
    {
        if (! $request->filled('key') && $request->filled('name_en')) {
            // "LCD Screen" → lcd_screen.
            $words = Str::lower(preg_replace('/[^A-Za-z0-9 ]+/', ' ', (string) $request->input('name_en')) ?? '');
            $request->merge(['key' => Str::limit(Str::snake(trim($words)), 40, '')]);
        }
        $data = $request->validate([
            'key' => ['required', 'string', 'max:40', 'regex:'.self::KEY_PATTERN, Rule::unique('features', 'key')],
            ...$this->rules(),
        ]);
        $data['sort'] ??= ((int) Feature::query()->max('sort')) + 10;
        $data['is_active'] ??= true;

        $feature = Feature::query()->create($data);
        AuditLogger::log($request->user(), 'features.create', Feature::class, $feature->id, $data, $request);

        return response()->json($this->present($feature->loadCount('rooms')), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $feature = Feature::query()->findOrFail($id);
        $rules = [];
        foreach ($this->rules() as $field => $rule) {
            $rules[$field] = ['sometimes', ...$rule];
        }
        $data = $request->validate($rules);

        $feature->update($data);
        AuditLogger::log($request->user(), 'features.update', Feature::class, $feature->id, $data, $request);

        return response()->json($this->present($feature->loadCount('rooms')));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $feature = Feature::query()->withCount('rooms')->findOrFail($id);
        if ((int) $feature->rooms_count > 0) {
            throw BusinessRuleException::of('RES_FEATURE_IN_USE', 409, details: ['rooms_count' => (int) $feature->rooms_count]);
        }

        $feature->delete();
        AuditLogger::log($request->user(), 'features.delete', Feature::class, $id, ['key' => $feature->key], $request);

        return response()->json(['deleted' => true]);
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        return [
            'name_ar' => ['required', 'string', 'max:100'],
            'name_en' => ['required', 'string', 'max:100'],
            // A Bootstrap icon's class, as the screens draw it.
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^bi bi-[a-z0-9-]+$/'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, mixed> */
    private function present(Feature $feature): array
    {
        return [
            'id' => (string) $feature->id,
            'key' => (string) $feature->key,
            'name_ar' => (string) $feature->name_ar,
            'name_en' => (string) $feature->name_en,
            'icon' => $feature->icon,
            'sort' => (int) $feature->sort,
            'is_active' => (bool) $feature->is_active,
            'rooms_count' => (int) ($feature->rooms_count ?? 0),
        ];
    }
}
