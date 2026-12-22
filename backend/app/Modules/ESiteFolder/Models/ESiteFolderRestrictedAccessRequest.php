<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;

class ESiteFolderRestrictedAccessRequest extends BaseModel
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DENIED = 'denied';

    protected $table = 'esf_restricted_access_requests';

    protected $fillable = [
        'esf_site_id',
        'esf_batch_id',
        'register_code',
        'requester_id',
        'status',
        'reason',
        'decided_by',
        'decided_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
