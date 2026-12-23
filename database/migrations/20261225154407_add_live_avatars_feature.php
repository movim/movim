<?php

use Illuminate\Database\Schema\Blueprint;
use Movim\Migration;

class AddLiveAvatarsFeature extends Migration
{
    public function up()
    {
        $this->schema->table('contacts', function (Blueprint $table) {
            $table->string('vrm_file', 128)->nullable();
        });

        $this->schema->table('open_chats', function (Blueprint $table) {
            $table->boolean('live_avatars')->default(false);
        });
    }

    public function down()
    {
        $this->schema->table('contacts', function (Blueprint $table) {
            $table->dropColumn('vrm_file');
        });

        $this->schema->table('open_chats', function (Blueprint $table) {
            $table->dropColumn('live_avatars');
        });
    }
}
