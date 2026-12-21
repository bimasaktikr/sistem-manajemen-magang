<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('logbook_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('logbook_id')->constrained('logbooks')->cascadeOnDelete();
            $table->text('activity');
            $table->text('result')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();

            $table->index(['logbook_id', 'sort_order']);
        });

        DB::table('logbooks')
            ->select('id', 'activity', 'result', 'created_at', 'updated_at')
            ->orderBy('id')
            ->chunkById(500, function ($logbooks) {
                $rows = [];

                foreach ($logbooks as $logbook) {
                    $rows[] = [
                        'logbook_id' => $logbook->id,
                        'activity' => (string) $logbook->activity,
                        'result' => $logbook->result,
                        'sort_order' => 1,
                        'created_at' => $logbook->created_at ?? now(),
                        'updated_at' => $logbook->updated_at ?? now(),
                    ];
                }

                if (! empty($rows)) {
                    DB::table('logbook_activities')->insert($rows);
                }
            });

        Schema::table('logbooks', function (Blueprint $table) {
            $table->dropColumn(['activity', 'result']);
        });
    }

    public function down(): void
    {
        Schema::table('logbooks', function (Blueprint $table) {
            $table->text('activity')->nullable();
            $table->text('result')->nullable();
        });

        DB::table('logbooks')
            ->orderBy('id')
            ->chunkById(500, function ($logbooks) {
                foreach ($logbooks as $logbook) {
                    $firstActivity = DB::table('logbook_activities')
                        ->where('logbook_id', $logbook->id)
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->first();

                    if ($firstActivity) {
                        DB::table('logbooks')->where('id', $logbook->id)->update([
                            'activity' => $firstActivity->activity,
                            'result' => $firstActivity->result,
                        ]);
                    }
                }
            });

        Schema::dropIfExists('logbook_activities');
    }
};
