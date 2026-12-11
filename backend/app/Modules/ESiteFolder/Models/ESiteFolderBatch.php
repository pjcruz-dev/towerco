<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ESiteFolderBatch extends BaseModel
{
    protected $table = 'esf_batches';

    protected $fillable = [
        'mno',
        'reference',
    ];

    /**
     * @return HasMany<ESiteFolderBatchSite, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(ESiteFolderBatchSite::class, 'esf_batch_id');
    }
}
