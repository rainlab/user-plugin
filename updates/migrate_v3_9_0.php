<?php

use October\Rain\Database\Updates\Migration;

/**
 * Adds the anonymized_at column to existing installs. Fresh installs receive it from
 * the base schema.
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('users') || Schema::hasColumn('users', 'anonymized_at')) {
            return;
        }

        Schema::table('users', function ($table) {
            $table->timestamp('anonymized_at')->nullable();
        });
    }

    public function down()
    {
    }
};
