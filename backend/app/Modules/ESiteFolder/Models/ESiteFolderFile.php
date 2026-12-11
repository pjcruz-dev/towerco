<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;

class ESiteFolderFile extends BaseModel
{
    public const SCAN_NOT_CONFIGURED = 'not_configured';

    public const SCAN_CLEAN = 'clean';

    protected $table = 'esf_files';

    protected $fillable = [
        'esf_site_id',
        'esf_batch_id',
        'register_code',
        'sub_code',
        'version',
        'display_name',
        'disk',
        'object_key',
        'mime',
        'size_bytes',
        'checksum',
        'scan_state',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'size_bytes' => 'integer',
        ];
    }
}
