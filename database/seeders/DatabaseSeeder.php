<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Ingestion\DocumentIngestor;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class DatabaseSeeder extends Seeder
{
    /**
     * A demo tenant with a few indexed documents. Log in as demo@example.com with the password "password".
     */
    public function run(): void
    {
        // Index during seeding, so the demo works before a worker is started.
        config()->set('queue.default', 'sync');

        $tenant = Tenant::factory()->create(['name' => 'Northwind Outfitters', 'monthly_token_budget' => 5_000_000]);
        User::factory()->for($tenant)->create(['name' => 'Demo User', 'email' => 'demo@example.com']);

        CurrentTenant::run($tenant, function (): void {
            foreach (File::files(resource_path('evals/northwind/documents')) as $file) {
                app(DocumentIngestor::class)->fromNote(
                    str($file->getFilenameWithoutExtension())->headline()->toString(),
                    $file->getContents(),
                );
            }
        });
    }
}
