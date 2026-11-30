<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gesehen in der Übersicht (nfshare.index bzw. nf-share-list): ohne Wert = neuer Eingang (Badge in der Navbar)
        Schema::table('share_uploads', function (Blueprint $table) {
            $table->timestamp('seen_at')->nullable()->index()->after('notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('share_uploads', function (Blueprint $table) {
            $table->dropIndex(['seen_at']);
            $table->dropColumn('seen_at');
        });
    }
};
