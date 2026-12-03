<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Il controllo "il dominio e' ancora nostro?": esito, motivo, registrar e nameserver trovati.
        Schema::table('domain_names', function (Blueprint $table) {
            $table->string('ownership', 12)->nullable()->index()->after('is_active');
            $table->string('ownership_note', 500)->nullable()->after('ownership');
            $table->string('registrar', 150)->nullable()->after('ownership_note');
            $table->string('nameservers', 500)->nullable()->after('registrar');
            $table->timestamp('ownership_checked_at')->nullable()->index()->after('nameservers');
        });
    }

    public function down(): void
    {
        Schema::table('domain_names', function (Blueprint $table) {
            $table->dropColumn(['ownership', 'ownership_note', 'registrar', 'nameservers', 'ownership_checked_at']);
        });
    }
};
