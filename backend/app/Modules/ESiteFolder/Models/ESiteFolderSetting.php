<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;

class ESiteFolderSetting extends BaseModel
{
    protected $table = 'esf_settings';

    protected $fillable = [
        'singleton',
        'max_size_kb',
        'batch_reference',
    ];

    protected function casts(): array
    {
        return [
            'singleton' => 'boolean',
            'max_size_kb' => 'integer',
        ];
    }
}
