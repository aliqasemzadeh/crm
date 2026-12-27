<?php

namespace App\Http\Controllers\Panels\Hr;

use App\Http\Controllers\Controller;
use App\Models\Hr\DayRecord;
use App\Models\Hr\Record;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HrAttachmentController extends Controller
{
    public function record(Request $request, Record $record): BinaryFileResponse
    {
        $this->authorizeAccess((int) $record->user_id);

        abort_unless(
            $record->hasAttachment() && Storage::disk('local')->exists($record->attachment_path),
            404
        );

        return $this->inline(
            $record->attachment_path,
            $record->attachment_name ?: basename($record->attachment_path)
        );
    }

    public function dayRecord(Request $request, DayRecord $dayRecord): BinaryFileResponse
    {
        $this->authorizeAccess((int) $dayRecord->user_id);

        abort_unless(
            $dayRecord->hasAttachment() && Storage::disk('local')->exists($dayRecord->attachment_path),
            404
        );

        return $this->inline(
            $dayRecord->attachment_path,
            $dayRecord->attachment_name ?: basename($dayRecord->attachment_path)
        );
    }

    private function authorizeAccess(int $ownerId): void
    {
        $user = auth()->user();

        abort_unless(
            $user && (
                (int) $user->id === $ownerId
                || $user->can('hr_check_index')
                || $user->can('administrator_user_management_hr')
            ),
            403
        );
    }

    private function inline(string $path, string $name): BinaryFileResponse
    {
        $fullPath = Storage::disk('local')->path($path);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.addslashes($name).'"',
        ]);
    }
}
