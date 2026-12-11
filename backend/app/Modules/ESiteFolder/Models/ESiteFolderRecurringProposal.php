<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;

class ESiteFolderRecurringProposal extends BaseModel
{
    protected $table = 'esf_recurring_proposals';

    protected $fillable = [
        'code',
        'name',
        'library',
        'frequency',
        'approval',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }
}
