<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ESiteFolderBatchSite extends BaseModel
{
    protected $table = 'esf_batch_sites';

    protected $fillable = [
        'esf_batch_id',
        'esf_site_id',
    ];

    /**
     * @return BelongsTo<ESiteFolderBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ESiteFolderBatch::class, 'esf_batch_id');
    }

    /**
     * @return BelongsTo<ESiteFolderSite, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(ESiteFolderSite::class, 'esf_site_id');
    }
}
