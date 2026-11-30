<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\LeaveRequestService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Formulir izin tidak masuk / sakit dari mesin kiosk (tanpa login).
 * Karyawan memilih namanya dari daftar (autocomplete); pengajuan masuk dengan status "pending"
 * dan baru berlaku setelah disetujui admin/HR.
 */
class KioskLeaveController extends Controller
{
    /** Batas mundur tanggal mulai, mis. sakit kemarin baru sempat lapor hari ini. */
    public const BACKDATE_DAYS = 7;
    public const MAX_DAYS      = 30;

    public function __construct(private readonly LeaveRequestService $leaveService) {}

    public function create()
    {
        return view('kiosk.leave', [
            'minDate' => today()->subDays(self::BACKDATE_DAYS)->toDateString(),
        ]);
    }

    /**
     * Autocomplete nama karyawan untuk formulir kiosk (publik).
     * Sengaja hanya mengembalikan id, nama, dan jabatan, minimal 2 huruf, maks 8 hasil.
     */
    public function employees(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $employees = User::role('karyawan')->active()
            ->where('name', 'like', '%' . $q . '%')
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'jabatan'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'jabatan' => $u->jabatan]);

        return response()->json($employees);
    }

    public function store(Request $request)
    {
        $minDate = today()->subDays(self::BACKDATE_DAYS)->toDateString();

        $data = $request->validate([
            'user_id'    => 'required|integer',
            'type'       => 'required|in:izin,sakit',
            'start_date' => "required|date|after_or_equal:{$minDate}",
            'end_date'   => 'required|date|after_or_equal:start_date',
            'reason'     => 'required_if:type,izin|nullable|string|max:1000',
            'attachment' => 'required_if:type,sakit|nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ], [
            'user_id.required'          => 'Ketik nama Anda lalu pilih dari daftar.',
            'user_id.integer'           => 'Ketik nama Anda lalu pilih dari daftar.',
            'type.required'             => 'Pilih jenis pengajuan.',
            'start_date.after_or_equal' => 'Tanggal mulai paling lambat ' . self::BACKDATE_DAYS . ' hari ke belakang.',
            'end_date.after_or_equal'   => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'reason.required_if'        => 'Alasan wajib diisi untuk izin tidak masuk.',
            'attachment.required_if'    => 'Surat keterangan sakit / foto surat dokter wajib diunggah.',
            'attachment.mimes'          => 'Lampiran harus berupa JPG, PNG, atau PDF.',
            'attachment.max'            => 'Ukuran lampiran maksimal 5 MB.',
        ]);

        $start = \Carbon\Carbon::parse($data['start_date']);
        $end   = \Carbon\Carbon::parse($data['end_date']);
        if ($start->diffInDays($end) + 1 > self::MAX_DAYS) {
            throw ValidationException::withMessages(['end_date' => 'Pengajuan maksimal ' . self::MAX_DAYS . ' hari.']);
        }

        $user = User::role('karyawan')->active()->find($data['user_id']);
        if (!$user) {
            throw ValidationException::withMessages(['user_id' => 'Nama tidak ditemukan atau akun tidak aktif. Hubungi HR.']);
        }

        if ($this->leaveService->hasOverlap($user, $start->toDateString(), $end->toDateString())) {
            throw ValidationException::withMessages(['start_date' => 'Sudah ada pengajuan izin pada tanggal tersebut.']);
        }

        LeaveRequest::create([
            'user_id'         => $user->id,
            'type'            => $data['type'],
            'start_date'      => $start->toDateString(),
            'end_date'        => $end->toDateString(),
            'reason'          => ($data['reason'] ?? null) ?: 'Sakit', // kolom reason NOT NULL
            'attachment_path' => $request->hasFile('attachment')
                ? $this->leaveService->storeAttachment($request->file('attachment'), $user)
                : null,
            'status'          => 'pending',
        ]);

        $label = $data['type'] === 'sakit' ? 'izin sakit' : 'izin tidak masuk';

        return redirect()->route('kiosk.leave.create')
            ->with('success', "Pengajuan {$label} atas nama {$user->name} berhasil dikirim dan menunggu persetujuan HR.");
    }
}
