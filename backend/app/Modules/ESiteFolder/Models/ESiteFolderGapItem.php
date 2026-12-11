<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;

class ESiteFolderGapItem extends BaseModel
{
    protected $table = 'esf_gap_items';

    protected $fillable = [
        'item',
        'proposed_handling',
        'folder',
        'state',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }
}
