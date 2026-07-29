<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * survey_collaborators.role venia con default 'editor'.
     *
     * Un insert que se olvide del rol otorgaba edicion, que es lo contrario de
     * lo que uno quiere si se equivoca. El default pasa a 'viewer': ante un
     * descuido, el permiso mas chico.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE survey_collaborators MODIFY role ENUM('editor','viewer') NOT NULL DEFAULT 'viewer'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE survey_collaborators MODIFY role ENUM('editor','viewer') NOT NULL DEFAULT 'editor'");
    }
};
