<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row of the instance-wide key/value settings. Read and write them through
 * App\Settings\InstanceSettings, which knows the keys and their types.
 *
 * @property string $key
 * @property string $value
 */
class AppSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;
}
