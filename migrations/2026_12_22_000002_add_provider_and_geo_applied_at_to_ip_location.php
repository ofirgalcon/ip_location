<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class AddProviderAndGeoAppliedAtToIpLocation extends Migration
{
    public function up()
    {
        $capsule = new Capsule();
        $capsule::schema()->table('ip_location', function (Blueprint $table) {
            $table->string('provider', 32)->nullable();
            $table->bigInteger('geo_applied_at')->nullable();
        });

        try {
            $capsule::schema()->table('ip_location', function (Blueprint $table) {
                $table->index('provider');
                $table->index('geo_applied_at');
            });
        } catch (\Throwable $e) {
            // SQLite / duplicate index — columns still added above
        }
    }

    public function down()
    {
        $capsule = new Capsule();

        try {
            $capsule::schema()->table('ip_location', function (Blueprint $table) {
                $table->dropIndex(['provider']);
            });
        } catch (\Throwable $e) {
            // ignore
        }
        try {
            $capsule::schema()->table('ip_location', function (Blueprint $table) {
                $table->dropIndex(['geo_applied_at']);
            });
        } catch (\Throwable $e) {
            // ignore
        }

        // Split dropColumn calls for SQLite compatibility
        if ($capsule::schema()->hasColumn('ip_location', 'provider')) {
            $capsule::schema()->table('ip_location', function (Blueprint $table) {
                $table->dropColumn('provider');
            });
        }
        if ($capsule::schema()->hasColumn('ip_location', 'geo_applied_at')) {
            $capsule::schema()->table('ip_location', function (Blueprint $table) {
                $table->dropColumn('geo_applied_at');
            });
        }
    }
}
