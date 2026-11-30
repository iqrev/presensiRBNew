@extends('layouts.app')
@section('title', 'Pengajuan Izin / Sakit')

@section('content')
<style>
    .kl { max-width: 480px; margin: 0 auto; padding: 16px; box-sizing: border-box; }
    .kl-types { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .kl-type { display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 14px 8px; border: 2px solid var(--gray-200); border-radius: 12px; cursor: pointer; font-weight: 600; color: var(--gray-700); background: #fff; }
    .kl-type i { font-size: 1.6rem; }
    .kl-type input { display: none; }
    .kl-type.on { border-color: var(--primary); background: var(--primary-50); color: var(--primary-dark); }
    .kl-hint { font-size: .75rem; color: var(--gray-400); margin-top: 4px; }
</style>

<div class="kl" x-data="{ type: '{{ old('type', 'izin') }}' }">
    <div style="margin-bottom:16px;">
        <a href="{{ route('attendance.index') }}" style="color:var(--primary);text-decoration:none;font-size:0.875rem;">← Kembali ke Presensi</a>
        <div class="page-title" style="margin-top:8px;">📝 Pengajuan Izin / Sakit</div>
        <div class="page-subtitle">Isi formulir ini jika Anda tidak masuk kerja. Pengajuan akan diperiksa oleh HR.</div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('kiosk.leave.store') }}" enctype="multipart/form-data">
                @csrf

                <div class="form-group">
                    <label class="form-label">NIK <span>*</span></label>
                    <input type="text" name="nik" class="form-control" value="{{ old('nik') }}" maxlength="20" autocomplete="off" inputmode="text" placeholder="Nomor Induk Karyawan" required>
                    @error('nik')<div class="form-error">{{ $message }}</div>@enderror
                </div>

                <div class="form-group">
                    <label class="form-label">Jenis <span>*</span></label>
                    <div class="kl-types">
                        <label class="kl-type" :class="type === 'izin' && 'on'">
                            <input type="radio" name="type" value="izin" x-model="type">
                            <i class="ph ph-calendar-x"></i> Izin Tidak Masuk
                        </label>
                        <label class="kl-type" :class="type === 'sakit' && 'on'">
                            <input type="radio" name="type" value="sakit" x-model="type">
                            <i class="ph ph-first-aid-kit"></i> Izin Sakit
                        </label>
                    </div>
                    @error('type')<div class="form-error">{{ $message }}</div>@enderror
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div class="form-group">
                        <label class="form-label">Dari Tanggal <span>*</span></label>
                        <input type="date" name="start_date" class="form-control" value="{{ old('start_date', now()->toDateString()) }}" min="{{ $minDate }}" required>
                        @error('start_date')<div class="form-error">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Sampai Tanggal <span>*</span></label>
                        <input type="date" name="end_date" class="form-control" value="{{ old('end_date', now()->toDateString()) }}" min="{{ $minDate }}" required>
                        @error('end_date')<div class="form-error">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <span x-text="type === 'sakit' ? 'Keluhan / Keterangan' : 'Alasan Tidak Masuk'"></span>
                        <span x-show="type === 'izin'">*</span>
                    </label>
                    <textarea name="reason" class="form-control" rows="3" maxlength="1000" :required="type === 'izin'"
                        :placeholder="type === 'sakit' ? 'Mis. demam, dirawat di rumah (opsional)' : 'Jelaskan alasan tidak masuk...'">{{ old('reason') }}</textarea>
                    @error('reason')<div class="form-error">{{ $message }}</div>@enderror
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <span x-text="type === 'sakit' ? 'Surat Dokter / Keterangan Sakit' : 'Lampiran Pendukung'"></span>
                        <span x-show="type === 'sakit'">*</span>
                    </label>
                    <input type="file" name="attachment" class="form-control" accept=".jpg,.jpeg,.png,.pdf" :required="type === 'sakit'">
                    <div class="kl-hint" x-text="type === 'sakit' ? 'Wajib. Foto atau PDF surat dokter, maks 5 MB.' : 'Opsional. JPG, PNG, atau PDF, maks 5 MB.'"></div>
                    @error('attachment')<div class="form-error">{{ $message }}</div>@enderror
                </div>

                <button type="submit" class="btn btn-primary btn-full btn-lg">
                    <i class="ph ph-paper-plane-tilt"></i> Kirim Pengajuan
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
