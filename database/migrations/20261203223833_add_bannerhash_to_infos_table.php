<?php

use Illuminate\Database\Schema\Blueprint;
use Movim\Migration;

class AddBannerhashToInfosTable extends Migration
{
    public function up()
    {
        $this->schema->table('infos', function (Blueprint $table) {
            $table->string('bannerhash', 128)->nullable();
        });
    }

    public function down()
    {
        $this->schema->table('infos', function (Blueprint $table) {
            $table->dropColumn('bannerhash');
        });
    }
}
