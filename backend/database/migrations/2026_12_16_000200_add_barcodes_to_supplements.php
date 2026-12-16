<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Real shop barcodes: which registered products carry one, and what a scan of one found. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplements', function (Blueprint $table) {
            // 8 or 13 digits; the same for every package of a product, so not unique.
            $table->string('barcode', 13)->nullable()->index()->after('qr_code');
        });

        Schema::table('supplement_scans', function (Blueprint $table) {
            $table->string('product_name', 200)->nullable()->after('scanned_code');
            $table->string('product_brand', 120)->nullable()->after('product_name');
        });
    }

    public function down(): void
    {
        Schema::table('supplement_scans', fn (Blueprint $table) => $table->dropColumn(['product_name', 'product_brand']));
        Schema::table('supplements', function (Blueprint $table) {
            $table->dropIndex(['barcode']);
            $table->dropColumn('barcode');
        });
    }
};
