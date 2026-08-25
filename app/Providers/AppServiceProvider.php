<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Deliberately no Relation::morphMap() here. One was registered
        // for StockIssue/StockEntry, but every write site that sets
        // stock_transactions.txable_type uses raw get_class($entry) (which
        // ignores the morph map and always stores the full class name),
        // while whereMorphedTo()/morphTo() read through the morph map and
        // looked for the short alias instead. The two never matched, so
        // StockService::postEntry()'s "already posted" check was always
        // false and unpostEntry() never actually found the old ledger rows
        // to delete - editing/reposting/unposting/deleting a posted Stock
        // Entry silently left the original transaction in place and added
        // a new one on top instead of replacing it. Every existing row in
        // the DB already uses full class names, so removing the map (full
        // class names everywhere, the Eloquent default) fixes the mismatch
        // with zero data migration needed.
    }
}
