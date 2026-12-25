<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\People\PersonDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A person's own record (`GET/PUT /admin/users/{id}/details`): read by whoever
 * reads the accounts, kept by whoever keeps them. Personal, so neither a
 * dean, a head nor the coordinator reads it by reaching the person's
 * department.
 */
class PersonDetailsController extends Controller
{
    public function show(string $id): JsonResponse
    {
        return response()->json(PersonDetails::present(User::query()->with('details')->findOrFail($id)));
    }

    /** What was given of it, the rest kept; refused with a reason per field. */
    public function update(Request $request, string $id): JsonResponse
    {
        $user = User::query()->with('details')->findOrFail($id);
        $request->replace(PersonDetails::tidy($request->all()));
        $data = $request->validate(PersonDetails::rules());
        $problems = PersonDetails::problems($data, $user->details);
        if ($problems !== []) {
            throw ValidationException::withMessages(array_map(fn (string $reason) => [$reason], $problems));
        }

        $before = PersonDetails::present($user);
        DB::transaction(function () use ($user, $data) {
            if (array_key_exists('phone', $data)) {
                $user->forceFill(['phone' => $data['phone']])->save();
            }
            $record = $user->details ?? new Employee;
            $record->user_id = $user->id;
            PersonDetails::fill($record, $data);
            $record->save();
        });
        $after = PersonDetails::present($user->refresh()->load('details'));

        // What changed, by name: the values are the person's own.
        $changed = array_keys(array_filter(
            array_diff_key($after, ['missing' => true]),
            fn ($value, $field) => $value !== ($before[$field] ?? null),
            ARRAY_FILTER_USE_BOTH,
        ));
        if ($changed !== []) {
            AuditLogger::log($request->user(), 'users.details', User::class, $user->id, ['changed' => $changed], $request);
        }

        return response()->json($after);
    }
}
