<?php

namespace App\Models\Concerns;

use App\Models\Attachment;
use App\Services\CloudinaryService;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Lets a record keep several photos. The older single photo column (`receipt_image`, or
 * the one named by legacyImageColumn()) is always listed first so nothing saved before is lost.
 */
trait HasAttachments
{
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Every photo URL for this record, the older receipt first.
     *
     * @return array<int, string>
     */
    public function imageUrls(): array
    {
        $legacyColumn = method_exists($this, 'legacyImageColumn') ? $this->legacyImageColumn() : 'receipt_image';
        $legacyImage = $this->getAttribute($legacyColumn);

        return collect([$legacyImage ? CloudinaryService::url($legacyImage) : null])
            ->merge($this->attachments->map(fn (Attachment $attachment): ?string => $attachment->url()))
            ->filter()
            ->values()
            ->all();
    }
}
