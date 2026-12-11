<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;

class ESiteFolderRegisterItem extends BaseModel
{
    protected $table = 'esf_register_items';

    protected $fillable = [
        'code',
        'name',
        'gate',
        'milestone',
        'milestone_label',
        'applies_to',
        'uploaded_by_role',
        'verified_by_role',
        'library',
        'sub_codes',
        'subcodes_proposed',
        'wbs',
        'notes',
        'file_name_rule',
        'scope',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'milestone' => 'integer',
            'subcodes_proposed' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
