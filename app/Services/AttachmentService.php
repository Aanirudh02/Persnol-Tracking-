<?php

namespace App\Services;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class AttachmentService
{
    public const MAX_FILES_PER_UPLOAD = 10;

    public function __construct(private readonly CloudinaryService $cloudinary) {}

    /**
     * Validation rules for the extra photos field of a form.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(string $field = 'images'): array
    {
        return [
            $field => ['nullable', 'array', 'max:'.self::MAX_FILES_PER_UPLOAD],
            $field.'.*' => ['image', 'max:5120'],
            'remove_attachment_ids' => ['nullable', 'array'],
            'remove_attachment_ids.*' => ['integer'],
        ];
    }

    /**
     * Upload the photos sent in the request and attach them, then remove the ones ticked for removal.
     */
    public function syncFromRequest(Request $request, Model $record, string $kind = 'receipt', string $folder = 'receipts', string $field = 'images'): void
    {
        $this->removeByIds($record, (array) $request->input('remove_attachment_ids', []));

        $files = array_filter((array) $request->file($field, []), fn ($file): bool => $file instanceof UploadedFile);
        $this->attachFiles($record, $files, $kind, $folder);
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function attachFiles(Model $record, array $files, string $kind = 'receipt', string $folder = 'receipts'): void
    {
        $nextSortOrder = (int) $record->attachments()->max('sort_order') + 1;

        foreach (array_slice($files, 0, self::MAX_FILES_PER_UPLOAD) as $file) {
            $record->attachments()->create([
                'user_id' => $record->getAttribute('user_id'),
                'path' => $this->cloudinary->upload($file, $folder),
                'kind' => $kind,
                'sort_order' => $nextSortOrder++,
            ]);
        }
    }

    /**
     * @param  array<int, int|string>  $attachmentIds
     */
    public function removeByIds(Model $record, array $attachmentIds): void
    {
        $attachmentIds = array_values(array_filter(array_map('intval', $attachmentIds)));
        if ($attachmentIds === []) {
            return;
        }

        Attachment::query()
            ->where('attachable_type', $record->getMorphClass())
            ->where('attachable_id', $record->getKey())
            ->whereIn('id', $attachmentIds)
            ->delete();
    }
}
