<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Polymorphic *_type columns store the literal class-name string, not just
 * the table - renaming Modules\Projects\Models\ProjectTask to App\Models\Task
 * (migration 2026_11_08_000001) silently breaks any existing row still
 * tagged with the old class name, since it would no longer match
 * Task::class in a where('...type', Task::class) lookup. Repoints every
 * occurrence found so far: document_links.linkable_type (task document
 * attachments) and audit_logs.subject_type (task audit history).
 */
return new class extends Migration
{
    private const OLD = 'Modules\\Projects\\Models\\ProjectTask';
    private const NEW = 'App\\Models\\Task';

    public function up(): void
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('document_links')) {
            DB::table('document_links')->where('linkable_type', self::OLD)->update(['linkable_type' => self::NEW]);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('audit_logs')) {
            DB::table('audit_logs')->where('subject_type', self::OLD)->update(['subject_type' => self::NEW]);
        }
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('document_links')) {
            DB::table('document_links')->where('linkable_type', self::NEW)->update(['linkable_type' => self::OLD]);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('audit_logs')) {
            DB::table('audit_logs')->where('subject_type', self::NEW)->update(['subject_type' => self::OLD]);
        }
    }
};
