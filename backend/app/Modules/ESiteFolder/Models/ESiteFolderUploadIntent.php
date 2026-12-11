<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;

class ESiteFolderUploadIntent extends BaseModel
{
    protected $table = 'esf_upload_intents';

    protected $fillable = [
        'token',
        'esf_site_id',
        'esf_batch_id',
        'register_code',
        'sub_code',
        'version',
        'display_name',
        'disk',
        'object_key',
        'size_bytes',
        'uploaded_by',
        'expires_at',
        'consumed_at',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'size_bytes' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
