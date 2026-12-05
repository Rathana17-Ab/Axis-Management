<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The old "EOT Axis" project becomes Laravel System (its products stay in it), and Mobile app and
     * Video record are added. Products with "video" in their name move into Video record.
     */
    public function up(): void
    {
        if (Schema::hasColumn('modules', 'product_group')) {
            Schema::table('modules', function (Blueprint $table): void {
                $table->dropColumn('product_group');
            });
        }

        $template = DB::table('projects')->where('name', 'EOT Axis')->first();

        // Only a workspace that still has the old project is reorganised; a new install starts empty.
        if ($template === null) {
            return;
        }

        $now = now();

        DB::table('projects')->where('id', $template->id)->update(['name' => 'Laravel System', 'updated_at' => $now]);

        $ids = [];
        foreach (['Mobile app', 'Video record'] as $name) {
            $ids[$name] = DB::table('projects')->where('name', $name)->value('id')
                ?? DB::table('projects')->insertGetId([
                    'name' => $name,
                    'start_date' => $template->start_date,
                    'deadline' => $template->deadline,
                    'status' => 'Processing',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
        }

        DB::table('modules')->where('name', 'like', '%video%')->update(['project_id' => $ids['Video record']]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('projects')->where('name', 'Laravel System')->update(['name' => 'EOT Axis']);
    }
};
