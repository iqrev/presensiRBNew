<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class PhotoController extends Controller
{
    /**
     * Serve a private photo securely.
     * Path is base64-encoded (relative to storage/app, e.g. "private/attendance-photos/5/x.jpg").
     */
    public function show(Request $request, string $path): Response
    {
        $decodedPath = base64_decode($path, true);

        if ($decodedPath === false || !str_starts_with($decodedPath, 'private/')) {
            abort(404);
        }

        // Resolve the real path and make sure it stays inside private storage
        // (blocks "../" traversal and symlink escapes).
        $baseDir  = realpath(storage_path('app/private'));
        $fullPath = realpath(storage_path("app/{$decodedPath}"));

        if ($baseDir === false || $fullPath === false || !is_file($fullPath)
            || !str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR)) {
            abort(404);
        }

        // Admins can see all photos; employees only their own.
        // Expected layout: <category>/<user_id>/<file>
        $user = Auth::user();
        if (!$user->hasRole(['admin', 'superadmin'])) {
            $segments = explode(DIRECTORY_SEPARATOR, substr($fullPath, strlen($baseDir) + 1));

            if (count($segments) !== 3 || $segments[1] !== (string) $user->id) {
                abort(403);
            }
        }

        $mimeType = mime_content_type($fullPath);
        return response()->file($fullPath, ['Content-Type' => $mimeType]);
    }
}
