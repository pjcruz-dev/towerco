<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Models;

use App\Core\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ESiteFolderSiteRequirement extends BaseModel
{
    public const STATUS_PENDING_UPLOAD = 'pending_upload';

    public const STATUS_UNCONFIRMED = 'unconfirmed';

    public const STATUS_NOT_APPLICABLE = 'not_applicable';

    public const STATUS_UPLOADED = 'uploaded';

    public const STATUS_PENDING_VERIFICATION = 'pending_verification';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REJECTED = 'rejected';

    /**
     * Statuses left out of the completion denominator.
     *
     * @var list<string>
     */
    public const EXCLUDED_FROM_COMPLETION = [
        self::STATUS_UNCONFIRMED,
        self::STATUS_NOT_APPLICABLE,
    ];

    protected $table = 'esf_site_requirements';

    protected $fillable = [
        'esf_site_id',
        'register_code',
        'status',
        'na_reason',
    ];

    /**
     * @return BelongsTo<ESiteFolderSite, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(ESiteFolderSite::class, 'esf_site_id');
    }
}
