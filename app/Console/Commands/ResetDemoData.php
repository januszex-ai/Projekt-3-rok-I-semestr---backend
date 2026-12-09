<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Restores the demo state on staging (B070): drops every table, migrates, seeds DemoSeeder and removes
 * uploaded report photos. Meant for a demo/staging database only — all real data is lost.
 */
#[AsCommand(name: 'menel:reset-demo')]
class ResetDemoData extends Command
{
    protected $signature = 'menel:reset-demo
        {--force : Do not ask for confirmation (required in non-interactive runs, e.g. deploy scripts)}';

    protected $description = 'Wipe the database and report photos, then seed the demo accounts and reports (staging/demo only)';

    public function handle(): int
    {
        if (DemoSeeder::password() === null) {
            $this->error('Set SEED_DEMO_PASSWORD (and SEED_ADMIN_PASSWORD) before resetting the demo data outside local/testing.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm(
            'This deletes ALL data in the "'.config('database.connections.'.config('database.default').'.database').'" database and all report photos. Continue?',
        )) {
            $this->warn('Cancelled.');

            return self::FAILURE;
        }

        Storage::disk('public')->deleteDirectory('reports');

        $this->call('migrate:fresh', ['--force' => true]);
        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

        $this->info('Demo data restored.');

        return self::SUCCESS;
    }
}
