<?php

use Database\Seeders\PermissionNames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Talking to systems outside this one.
 *
 * Two halves of the same subject. An **API key** lets something out there —
 * the fingerprint readers at the doors, a payroll system — call in as itself,
 * with only the scopes it was given. An **integration** is this system calling
 * out: the mail server it sends through, an SMS gateway, a device endpoint.
 *
 * A key is never stored: only its hash, and the first few characters so a
 * person can tell one key from another in the list. What is shown once, at the
 * moment it is made, is the only time anybody sees it.
 */
return new class extends Migration
{
    private const PERMISSION = 'integrations.manage';

    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            // Enough to recognise a key in a list, not enough to use it.
            $table->string('key_prefix', 12);
            $table->char('key_hash', 64)->unique();
            $table->json('scopes');
            // Empty means "from anywhere"; a list means only from these.
            $table->json('allowed_ips')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            // Revoked rather than deleted: a key that was used belongs in the
            // record of what called in, even after it is turned off.
            $table->timestamp('revoked_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->index(['revoked_at', 'expires_at'], 'api_keys_usable_idx');
        });

        Schema::create('integrations', function (Blueprint $table) {
            // The thing being talked to: mail, sms, biometric…
            $table->string('key', 40)->primary();
            $table->string('driver', 40);
            // Encrypted with the application key: these hold passwords.
            $table->text('config_encrypted')->nullable();
            $table->boolean('is_enabled')->default(false);
            $table->timestamp('last_tested_at')->nullable();
            $table->string('last_test_result', 20)->nullable();
            $table->text('last_test_message')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        $this->grantPermission();
    }

    /**
     * The permission that opens both screens, given to the administrator only:
     * a key or a mail password is the kind of thing one job holds.
     */
    private function grantPermission(): void
    {
        $now = now();
        [$nameAr, $nameEn] = PermissionNames::for(self::PERMISSION);

        $id = DB::table('permissions')->where('code', self::PERMISSION)->value('id');
        $values = [
            'module' => 'integrations',
            'action' => 'manage',
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'description' => 'system: '.self::PERMISSION,
            'is_system' => true,
            'is_sensitive' => true,
        ];

        if ($id) {
            DB::table('permissions')->where('id', $id)->update($values);
        } else {
            $id = (string) Str::uuid();
            DB::table('permissions')->insert(
                $values + ['id' => $id, 'code' => self::PERMISSION, 'created_at' => $now]
            );
        }

        $roleId = DB::table('roles')->where('code', 'admin')->value('id');
        if ($roleId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $id,
                'granted_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('code', self::PERMISSION)->delete();
        Schema::dropIfExists('integrations');
        Schema::dropIfExists('api_keys');
    }
};
