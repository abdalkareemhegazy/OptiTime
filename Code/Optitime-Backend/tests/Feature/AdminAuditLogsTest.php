<?php

namespace Tests\Feature;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuditLogsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    protected function adminToken(): string
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@optitime.local',
            // The founding administrator is seeded from the environment, not
            // with the demo world's shared password.
            'password' => env('ADMIN_PASSWORD'),
        ]);
        $response->assertOk();

        return $response->json('token');
    }

    public function test_get_audit_logs_returns_paginated_shape(): void
    {
        $token = $this->adminToken();
        $response = $this->getJson('/api/admin/audit-logs', [
            'Authorization' => 'Bearer '.$token,
        ]);
        $response->assertOk();
        // One page of rows, the totals for the whole trail, and the modules to filter by.
        $response->assertJsonStructure([
            'data',
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            'summary' => ['total', 'success', 'info', 'warning', 'error'],
            'modules',
        ]);
        $this->assertIsArray($response->json('data'));
    }
}
