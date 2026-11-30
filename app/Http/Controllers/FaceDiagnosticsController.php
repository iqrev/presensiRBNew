<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Menerima log diagnostik dari FaceEngine (public/js/face-engine.js) di halaman kiosk,
 * supaya kegagalan analisis wajah per perangkat bisa dilacak di storage/logs/face-diagnostics-*.log.
 */
class FaceDiagnosticsController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'event'     => 'required|string|in:init_failed,no_face,backend_fallback,detect_failed',
            'backend'   => 'nullable|string|max:20',
            'float32'   => 'nullable|boolean',
            'detector'  => 'nullable|string|max:20',
            'gpu'       => 'nullable|string|max:200',
            'mobile'    => 'nullable|boolean',
            'memory_gb' => 'nullable|numeric',
            'timings'   => 'nullable|array',
            'timings.*' => 'nullable|integer',
            'errors'    => 'nullable|array|max:5',
            'errors.*'  => 'string|max:300',
            'from'      => 'nullable|string|max:20',
            'error'     => 'nullable|string|max:300',
        ]);

        Log::channel('face_diagnostics')->info($data['event'], $data + [
            'user_agent' => substr((string) $request->userAgent(), 0, 300),
            'ip'         => $request->ip(),
        ]);

        return response()->noContent();
    }
}
