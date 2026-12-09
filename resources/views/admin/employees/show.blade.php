@extends('layouts.app')
@section('title', 'Detail Karyawan')
@section('content')
<div class="page-container">
    <div style="padding-top:16px;margin-bottom:20px;">
        <a href="{{ route('admin.karyawan.index') }}" style="color:var(--primary);text-decoration:none;font-size:.875rem;">← Daftar Karyawan</a>
        <div class="flex items-center justify-between" style="margin-top:8px;">
            <div class="page-title">{{ $karyawan->name }}</div>
            <span class="badge badge-{{ $karyawan->status === 'aktif' ? 'success' : 'gray' }}">{{ ucfirst($karyawan->status) }}</span>
        </div>
    </div>

    @if($karyawan->isLateBlocked())
    <div class="card" style="margin-bottom:16px;background:#FEF2F2;border:1px solid #FECACA;">
        <div class="card-body" style="display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;font-size:.875rem;color:#991B1B;">
            <div><i class="ph ph-lock"></i> Akses presensi diblokir sejak {{ $karyawan->late_blocked_at->translatedFormat('d M Y H:i') }} karena mencapai batas keterlambatan bulan ini.</div>
            <form action="{{ route('admin.karyawan.unblock', $karyawan) }}" method="POST" onsubmit="return confirm(@js('Buka blokir presensi ' . $karyawan->name . '? Jika terlambat lagi bulan ini, akses akan diblokir kembali.'));" style="margin:0;">
                @csrf @method('PATCH')
                <button type="submit" class="btn" style="border:none;background:#D1FAE5;color:#065F46;"><i class="ph ph-lock-open"></i> Buka Blokir Presensi</button>
            </form>
        </div>
    </div>
    @endif

    @if($karyawan->status === 'nonaktif')
    <div class="card" style="margin-bottom:16px;background:#F3F4F6;border:1px solid #E5E7EB;">
        <div class="card-body" style="font-size:.875rem;color:var(--gray-600);"><i class="ph ph-info"></i> Akun ini nonaktif: tidak bisa login, presensi di kiosk, atau mengajukan izin. Data kehadiran lama tetap tersimpan.</div>
    </div>
    @endif

    <!-- Profile Card -->
    <div class="card" style="margin-bottom:16px;">
        <div class="card-body">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;font-size:0.875rem;">
                <div><div class="text-xs text-muted">Email</div><div style="font-weight:600;margin-top:2px;">{{ $karyawan->email ?? '-' }}</div></div>
                <div><div class="text-xs text-muted">NIK</div><div style="font-weight:600;margin-top:2px;">{{ $karyawan->nik ?? '-' }}</div></div>
                <div><div class="text-xs text-muted">Jabatan</div><div style="font-weight:600;margin-top:2px;">{{ $karyawan->jabatan ?? '-' }}</div></div>
                <div><div class="text-xs text-muted">Departemen</div><div style="font-weight:600;margin-top:2px;">{{ $karyawan->department ?? '-' }}</div></div>
                <div><div class="text-xs text-muted">No. HP</div><div style="font-weight:600;margin-top:2px;">{{ $karyawan->phone ?? '-' }}</div></div>
            </div>
            <div style="display:flex;gap:8px;margin-top:16px;">
                <a href="{{ route('admin.karyawan.edit', $karyawan) }}" class="btn btn-primary" style="flex:1;justify-content:center;"><i class="ph ph-pencil-simple"></i> Edit</a>
                <a href="{{ route('admin.face.index', $karyawan) }}" class="btn btn-secondary" style="flex:1;justify-content:center;"><i class="ph ph-camera"></i> Foto Wajah ({{ $karyawan->faceReferences->count() }})</a>
                <form action="{{ route('admin.karyawan.status', $karyawan) }}" method="POST" onsubmit="return confirm(@js($karyawan->status === 'aktif' ? 'Nonaktifkan akun ' . $karyawan->name . '? Karyawan ini tidak akan bisa presensi atau mengajukan izin.' : 'Aktifkan kembali akun ' . $karyawan->name . '?'));" style="margin:0; flex:1; display:flex;">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="{{ $karyawan->status === 'aktif' ? 'nonaktif' : 'aktif' }}">
                    @if($karyawan->status === 'aktif')
                        <button type="submit" class="btn" style="width:100%; justify-content:center; border:none; background:#FEF3C7; color:#92400E;"><i class="ph ph-prohibit"></i> Nonaktifkan</button>
                    @else
                        <button type="submit" class="btn" style="width:100%; justify-content:center; border:none; background:#D1FAE5; color:#065F46;"><i class="ph ph-check-circle"></i> Aktifkan</button>
                    @endif
                </form>
                @role('superadmin')
                <form action="{{ route('admin.karyawan.destroy', $karyawan) }}" method="POST" onsubmit="return confirm('Yakin ingin menghapus permanen data {{ $karyawan->name }}? Data kehadiran dan info terkait juga akan ikut terhapus.');" style="margin:0; flex:1; display:flex;">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-danger" style="width:100%; justify-content:center; border:none; background:#FEE2E2; color:#991B1B;"><i class="ph ph-trash"></i> Hapus Permanen</button>
                </form>
                @endrole
            </div>
        </div>
    </div>

    <!-- Attendance This Month -->
    <div class="card">
        <div class="card-header"><i class="ph ph-calendar"></i> Presensi Bulan Ini</div>
        @if($karyawan->attendances->isEmpty())
            <div class="card-body" style="text-align:center;color:var(--gray-400);padding:24px;">Belum ada data presensi bulan ini.</div>
        @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Tanggal</th><th>Tipe</th><th>Jam</th><th>Jarak</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach($karyawan->attendances as $att)
                    <tr>
                        <td>{{ $att->attendance_time->format('d M') }}</td>
                        <td>{!! $att->type === 'check_in' ? '<i class="ph ph-arrow-up-right"></i> Masuk' : '<i class="ph ph-arrow-down-left"></i> Pulang' !!}</td>
                        <td style="font-weight:700;">{{ $att->attendance_time->format('H:i') }}</td>
                        <td>{{ round($att->distance_meter) }} m</td>
                        <td><span class="badge badge-{{ $att->status_color }}">{{ $att->status_label }}</span></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>
@endsection
