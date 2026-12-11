<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ESiteFolderEvent extends BaseModel
{
    protected $table = 'esf_events';

    protected $fillable = [
        'esf_site_id',
        'register_code',
    ];

    /**
     * @return BelongsTo<ESiteFolderSite, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(ESiteFolderSite::class, 'esf_site_id');
    }
}
