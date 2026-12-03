<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Secondo fattore (codice a tempo) per chi lavora in amministrazione.
 * Ogni colonna si crea solo se manca: se l'SQL di docs/sql/admin-2fa.sql e'
 * gia' stato eseguito a mano, il deploy non si ferma.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'two_factor_secret' => fn (Blueprint $table) => $table->text('two_factor_secret')->nullable(),
            'two_factor_recovery_codes' => fn (Blueprint $table) => $table->text('two_factor_recovery_codes')->nullable(),
            'two_factor_confirmed_at' => fn (Blueprint $table) => $table->timestamp('two_factor_confirmed_at')->nullable(),
        ] as $column => $definition) {
            if (! Schema::hasColumn('users', $column)) {
                Schema::table('users', $definition);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
        });
    }
};
