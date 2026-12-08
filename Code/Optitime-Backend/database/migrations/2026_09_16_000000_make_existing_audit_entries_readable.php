<?php

use App\Services\AuditCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rewrites the entries written before the trail knew what it was recording.
 *
 * Every existing row was filed under the module "api" with the event type
 * "info", its description held the PHP class of the row that changed
 * ("App\Models\CourseOffering") and its target_table held that same class. The
 * page groups and counts by module and event type, so the whole history sat in
 * one bucket and read as a list of class names.
 *
 * Nothing is deleted here: each row keeps its action, its actor, its time and
 * its metadata, and only the three columns that were filled wrongly are
 * worked out again from the action the row already carries.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('audit_logs')
            ->select(['id', 'action', 'description', 'target_table', 'metadata'])
            ->orderBy('id')
            ->chunk(500, function ($rows): void {
                foreach ($rows as $row) {
                    $action = (string) $row->action;
                    $metadata = json_decode((string) ($row->metadata ?? ''), true);

                    DB::table('audit_logs')->where('id', $row->id)->update([
                        'module' => AuditCatalogue::moduleFor($action),
                        'event_type' => AuditCatalogue::eventTypeFor($action),
                        'target_table' => AuditCatalogue::entityFor($row->target_table),
                        // The old description was the class name, which the
                        // target_table column already says; a label naming the
                        // row is recovered from what was saved with it.
                        'description' => AuditCatalogue::subjectFrom(is_array($metadata) ? $metadata : null),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Putting "api"/"info" back would throw away the only reading of these
        // rows anybody can use, and the class names cannot be recovered from
        // them anyway. The trail is left readable.
    }
};
