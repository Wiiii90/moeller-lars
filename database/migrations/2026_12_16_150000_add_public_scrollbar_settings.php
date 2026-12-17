<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['public', 'committed'] as $schema) {
            Schema::table($schema.'.public_content_settings', function (Blueprint $table): void {
                $table->boolean('scrollbar_enabled')->default(true);
                $table->string('scrollbar_width', 8)->default('thin');
                $table->string('scrollbar_color_mode', 8)->default('custom');
                $table->string('scrollbar_thumb_color', 7)->default('#686868');
                $table->string('scrollbar_track_color', 64)->default('rgba(0, 0, 0, 0)');
            });
        }
    }

    public function down(): void
    {
        foreach (['public', 'committed'] as $schema) {
            Schema::table($schema.'.public_content_settings', function (Blueprint $table): void {
                $table->dropColumn([
                    'scrollbar_enabled',
                    'scrollbar_width',
                    'scrollbar_color_mode',
                    'scrollbar_thumb_color',
                    'scrollbar_track_color',
                ]);
            });
        }
    }
};
