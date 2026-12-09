<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDeliveryV1FieldsToDeliveryOrdersTable extends Migration
{
    public function up()
    {
        Schema::table('delivery_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('delivery_orders', 'pickup_address')) {
                $table->string('pickup_address')->nullable()->after('status');
            }
            if (!Schema::hasColumn('delivery_orders', 'pickup_lat')) {
                $table->decimal('pickup_lat', 10, 7)->nullable()->after('pickup_address');
            }
            if (!Schema::hasColumn('delivery_orders', 'pickup_lng')) {
                $table->decimal('pickup_lng', 10, 7)->nullable()->after('pickup_lat');
            }
            if (!Schema::hasColumn('delivery_orders', 'eligible_product_id')) {
                $table->unsignedBigInteger('eligible_product_id')->nullable()->after('category_id');
            }
            if (!Schema::hasColumn('delivery_orders', 'package_photo')) {
                $table->string('package_photo')->nullable()->after('delivery_instructions');
            }
            if (!Schema::hasColumn('delivery_orders', 'proof_of_delivery')) {
                $table->string('proof_of_delivery')->nullable()->after('package_photo');
            }
            if (!Schema::hasColumn('delivery_orders', 'assigned_at')) {
                $table->timestamp('assigned_at')->nullable()->after('proof_of_delivery');
            }
            if (!Schema::hasColumn('delivery_orders', 'pickup_confirmed_at')) {
                $table->timestamp('pickup_confirmed_at')->nullable()->after('assigned_at');
            }
            if (!Schema::hasColumn('delivery_orders', 'delivered_at')) {
                $table->timestamp('delivered_at')->nullable()->after('pickup_confirmed_at');
            }
        });
    }

    public function down()
    {
        Schema::table('delivery_orders', function (Blueprint $table) {
            foreach ([
                'pickup_address',
                'pickup_lat',
                'pickup_lng',
                'eligible_product_id',
                'package_photo',
                'proof_of_delivery',
                'assigned_at',
                'pickup_confirmed_at',
                'delivered_at',
            ] as $column) {
                if (Schema::hasColumn('delivery_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
}
