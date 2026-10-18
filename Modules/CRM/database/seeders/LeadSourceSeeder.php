<?php

namespace Modules\CRM\Database\Seeders;

use App\Models\Company;
use Illuminate\Database\Seeder;
use Modules\CRM\Models\LeadSource;

/**
 * One-off seed of sensible defaults per company so the new Lead Source
 * dropdown isn't empty on first use. Run by hand (php artisan db:seed
 * --class=Modules\CRM\Database\Seeders\LeadSourceSeeder) - not wired into
 * a bigger seeder chain, same as this app's other standalone seeders.
 */
class LeadSourceSeeder extends Seeder
{
    protected array $defaults = [
        'Website',
        'Referral',
        'Cold Call',
        'Social Media',
        'Event',
        'Existing Customer',
        'Other',
    ];

    public function run(): void
    {
        Company::all(['id'])->each(function (Company $company) {
            foreach ($this->defaults as $name) {
                LeadSource::firstOrCreate([
                    'company_id' => $company->id,
                    'name'       => $name,
                ], [
                    'is_active' => true,
                ]);
            }
        });
    }
}
