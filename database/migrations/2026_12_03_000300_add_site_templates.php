<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Il modello del sito si sceglie dalla categoria; l'azienda puo' avere il suo e il suo colore.
        if (! Schema::hasColumn('company_categories', 'site_template')) {
            Schema::table('company_categories', function (Blueprint $table) {
                $table->string('site_template', 20)->nullable();
            });
        }

        Schema::table('companies', function (Blueprint $table) {
            if (! Schema::hasColumn('companies', 'site_template')) {
                $table->string('site_template', 20)->nullable();
            }

            if (! Schema::hasColumn('companies', 'site_color')) {
                $table->string('site_color', 7)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['site_template', 'site_color']);
        });

        Schema::table('company_categories', function (Blueprint $table) {
            $table->dropColumn('site_template');
        });
    }
};
