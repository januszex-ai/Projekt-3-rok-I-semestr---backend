<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_running_on_mysql(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
    }

    public function test_migrations(): void
    {
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('personal_access_tokens'));
        $this->assertTrue(Schema::hasTable('categories'));
        $this->assertTrue(Schema::hasTable('reports'));
        $this->assertTrue(Schema::hasTable('report_status_changes'));
        $this->assertTrue(Schema::hasTable('report_photos'));
        $this->assertTrue(Schema::hasTable('report_upvotes'));
        $this->assertTrue(Schema::hasTable('audit_logs'));
        $this->assertTrue(Schema::hasTable('report_comments'));
        $this->assertTrue(Schema::hasTable('report_followers'));
    }
}
