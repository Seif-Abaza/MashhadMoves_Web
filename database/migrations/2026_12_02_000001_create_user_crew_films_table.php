<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Films a registered user may download because they worked on them.
     * Populated from producer/cast records and exposed in get_profile.
     */
    public function up(): void
    {
        if (! Schema::hasTable('tbl_user_crew_film')) {
            Schema::create('tbl_user_crew_film', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('video_id')->index();
                $table->unsignedInteger('video_type')->default(1);
                $table->timestamps();

                $table->unique(['user_id', 'video_id', 'video_type'], 'user_crew_film_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_user_crew_film');
    }
};
