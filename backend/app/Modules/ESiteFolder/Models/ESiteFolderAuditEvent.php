<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;

class ESiteFolderAuditEvent extends BaseModel
{
    public const UPDATED_AT = null;

    protected $table = 'esf_audit_events';

    protected $fillable = [
        'action',
        'esf_site_id',
        'esf_batch_id',
        'register_code',
        'actor_id',
        'detail',
    ];
}
