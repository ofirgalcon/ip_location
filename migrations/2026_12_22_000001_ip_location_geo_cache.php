<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class IpLocationGeoCache extends Migration
{
    public function up()
    {
        $capsule = new Capsule();
        $capsule::schema()->create('ip_location_geo_cache', function (Blueprint $table) {
            $table->string('ip', 45);
            $table->string('hostname')->nullable();
            $table->string('city')->nullable();
            $table->string('region')->nullable();
            $table->string('country')->nullable();
            $table->string('location')->nullable();
            $table->string('organization')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('timezone')->nullable();
            $table->string('provider', 32)->nullable();
            $table->bigInteger('resolved_at')->nullable();
            $table->string('status', 16)->default('ok');

            $table->primary('ip');
            $table->index('provider');
            $table->index('resolved_at');
            $table->index('status');
        });
    }

    public function down()
    {
        $capsule = new Capsule();
        $capsule::schema()->dropIfExists('ip_location_geo_cache');
    }
}
