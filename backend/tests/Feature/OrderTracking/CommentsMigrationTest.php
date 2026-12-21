<?php

namespace Tests\Feature\OrderTracking;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CommentsMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = '2026_12_24_000001_create_stage_comments_table';

    public function test_ac297_comments_migration_runs_and_rolls_back_without_losing_deals(): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('stage_comments'));

        $dealId = DB::table('deals')->insertGetId([
            'deal_number' => 'Old comment deal',
            'bitrix_client_ref' => 'migration-client',
            'status' => 'active',
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'deal_id');

        $migration->up();
        $migration->down();
        $migration->up();

        $this->assertTrue(Schema::hasTable('stage_comments'));
        $this->assertSame('Old comment deal', DB::table('deals')->where('deal_id', $dealId)->value('deal_number'));
    }
}
