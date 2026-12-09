<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pricing_rules')) {
            Schema::create('pricing_rules', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('country')->nullable();
                $table->string('country_code', 10)->nullable();
                $table->string('currency', 10)->default('USD');
                $table->enum('distance_unit', ['km', 'mile'])->default('mile');
                $table->decimal('base_fare', 10, 2)->default(0);
                $table->decimal('per_km', 10, 2)->nullable();
                $table->decimal('per_mile', 10, 2)->nullable();
                $table->decimal('per_minute', 10, 2)->default(0);
                $table->decimal('min_fare', 10, 2)->default(0);
                $table->decimal('price_multiplier', 8, 2)->default(1);
                $table->decimal('surge_multiplier', 8, 2)->default(1);
                $table->enum('status', ['active', 'inactive'])->default('active');
                $table->timestamps();
            });
        }

        Schema::table('cities', function (Blueprint $table) {
            if (!Schema::hasColumn('cities', 'default_pricing_rule_id')) {
                $table->foreignId('default_pricing_rule_id')
                    ->nullable()
                    ->after('distance_unit')
                    ->constrained('pricing_rules')
                    ->nullOnDelete();
            }
        });

        Schema::table('service_zones', function (Blueprint $table) {
            if (!Schema::hasColumn('service_zones', 'override_pricing_rule_id')) {
                $table->foreignId('override_pricing_rule_id')
                    ->nullable()
                    ->after('use_city_pricing')
                    ->constrained('pricing_rules')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('service_zones', function (Blueprint $table) {
            if (Schema::hasColumn('service_zones', 'override_pricing_rule_id')) {
                $table->dropConstrainedForeignId('override_pricing_rule_id');
            }
        });

        Schema::table('cities', function (Blueprint $table) {
            if (Schema::hasColumn('cities', 'default_pricing_rule_id')) {
                $table->dropConstrainedForeignId('default_pricing_rule_id');
            }
        });

        Schema::dropIfExists('pricing_rules');
    }
};
