<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;

class LeaveRequestService
{
    public function __construct(private readonly ImageCompressionService $imageService) {}

    /**
     * Simpan lampiran (foto dikompres, PDF apa adanya) ke storage privat.
     * Path yang dikembalikan relatif ke storage/app (diawali "private/"),
     * sama seperti foto presensi, supaya bisa dibuka lewat route photos.show.
     */
    public function storeAttachment(UploadedFile $file, User $user): string
    {
        $directory = "leave-attachments/{$user->id}";

        if (str_starts_with((string) $file->getMimeType(), 'image/')) {
            return $this->imageService->compressAndStore($file, $directory)['path'];
        }

        // Disk "local" berakar di storage/app/private.
        return 'private/' . $file->store($directory, 'local');
    }

    /** Apakah sudah ada pengajuan (menunggu/disetujui) yang tanggalnya bertabrakan. */
    public function hasOverlap(User $user, string $start, string $end): bool
    {
        return LeaveRequest::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->exists();
    }
}
