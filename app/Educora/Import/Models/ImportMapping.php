<?php

namespace App\Educora\Import\Models;

use Illuminate\Database\Eloquent\Model;

class ImportMapping extends Model
{
    protected $table = 'educora_import_mappings';

    protected $guarded = ['id'];

    protected $casts = ['mapping' => 'array'];
}
