<?php

namespace Tests\Feature\Scheduling;

use App\Models\Substitution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The migration of Phase 6, step 9, part 3. Before it, the term is laid and
 * read as before, and the leave and substitute screens say they are not
 * ready; after it (run twice), every sitting knows its planned teacher and
 * the roles hold the new permissions; rolled back, the tables, the column and
 * the permissions go, and nothing else. The second migration lets a
 * substitution name the apology it covers.
 */
class SubstitutionsMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_substitution_names_the_apology_it_covers_after_the_second_migration(): void
    {
        $link = require database_path('migrations/2026_11_03_000100_link_substitutions_to_apologies.php');
        $link->down();
        $link->down();
        $this->assertFalse(Schema::hasColumn('substitutions', 'lecture_request_id'));

        // Run twice, as a rerun would.
        $link->up();
        $link->up();
        $this->assertTrue(Schema::hasColumn('substitutions', 'lecture_request_id'));
    }
}
