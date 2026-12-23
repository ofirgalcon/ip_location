<?php

use munkireport\models\MRModel as Eloquent;

class Ip_location_geo_cache_model extends Eloquent
{
    protected $table = 'ip_location_geo_cache';

    protected $primaryKey = 'ip';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'ip',
        'hostname',
        'city',
        'region',
        'country',
        'location',
        'organization',
        'postal_code',
        'timezone',
        'provider',
        'resolved_at',
        'status',
    ];
}
