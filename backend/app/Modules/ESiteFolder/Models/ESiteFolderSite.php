<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;

class ESiteFolderSite extends BaseModel
{
    protected $table = 'esf_sites';

    protected $fillable = [
        'anchor_site_id',
        'tco_site_id',
        'mno',
        'region',
        'territory',
        'site_type',
        'city',
        'search_ring',
        'status',
        'current_milestone',
        'last_step_date',
        'lessor_type',
        'within_hoa',
        'community_info',
        'neighbor_consent',
        'flood_cert',
        'caap',
        'denr',
        'dc_power',
        'site_id',
        'rollout_program_id',
    ];

    protected function casts(): array
    {
        return [
            'current_milestone' => 'integer',
            'last_step_date' => 'date',
        ];
    }
}
