<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\LeaveRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LeaveRequestController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->get('status', 'pending');
        $leaves = LeaveRequest::with('user', 'approvedBy')
            ->when($status !== 'all', fn($q) => $q->where('status', $status))
            ->latest()->paginate(20);

        return view('admin.leave.index', compact('leaves', 'status'));
    }

    /** Admin/HR menginput izin atas nama karyawan (langsung disetujui). */
    public function create()
    {
        $employees = User::role('karyawan')->active()->orderBy('name')->get(['id', 'name', 'nik']);

        return view('admin.leave.create', compact('employees'));
    }

    public function store(Request $request, LeaveRequestService $leaveService)
    {
        $data = $request->validate([
            'user_id'    => 'required|exists:users,id',
            'type'       => 'required|in:izin,sakit,cuti',
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after_or_equal:start_date',
            'reason'     => 'required_if:type,izin|nullable|string|max:1000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ], [
            'user_id.required'        => 'Pilih karyawan.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'reason.required_if'      => 'Alasan wajib diisi untuk izin tidak masuk.',
        ]);

        $employee = User::findOrFail($data['user_id']);

        if ($leaveService->hasOverlap($employee, $data['start_date'], $data['end_date'])) {
            throw ValidationException::withMessages(['start_date' => "{$employee->name} sudah punya pengajuan izin pada tanggal tersebut."]);
        }

        LeaveRequest::create([
            'user_id'         => $employee->id,
            'type'            => $data['type'],
            'start_date'      => $data['start_date'],
            'end_date'        => $data['end_date'],
            'reason'          => ($data['reason'] ?? null) ?: ucfirst($data['type']),
            'attachment_path' => $request->hasFile('attachment')
                ? $leaveService->storeAttachment($request->file('attachment'), $employee)
                : null,
            'status'          => 'approved',
            'approved_by'     => Auth::id(),
            'approved_at'     => now(),
        ]);

        return redirect()->route('admin.leave.index', ['status' => 'approved'])
            ->with('success', "Izin {$employee->name} berhasil dicatat.");
    }

    public function approve(Request $request, LeaveRequest $leaveRequest)
    {
        if ($leaveRequest->status !== 'pending') {
            return back()->withErrors(['leave' => 'Pengajuan ini sudah diproses.']);
        }

        $leaveRequest->update([
            'status'      => 'approved',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
        ]);

        return back()->with('success', "Pengajuan {$leaveRequest->user->name} disetujui.");
    }

    public function reject(Request $request, LeaveRequest $leaveRequest)
    {
        $request->validate(['rejection_note' => 'required|string|max:500']);

        if ($leaveRequest->status !== 'pending') {
            return back()->withErrors(['leave' => 'Pengajuan ini sudah diproses.']);
        }

        $leaveRequest->update([
            'status'         => 'rejected',
            'approved_by'    => Auth::id(),
            'approved_at'    => now(),
            'rejection_note' => $request->rejection_note,
        ]);

        return back()->with('success', "Pengajuan {$leaveRequest->user->name} ditolak.");
    }
}
