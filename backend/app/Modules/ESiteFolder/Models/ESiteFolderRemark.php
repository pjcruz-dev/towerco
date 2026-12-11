<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;

class ESiteFolderRemark extends BaseModel
{
    protected $table = 'esf_remarks';

    protected $fillable = [
        'esf_site_id',
        'register_code',
        'body',
        'created_by',
    ];
}
