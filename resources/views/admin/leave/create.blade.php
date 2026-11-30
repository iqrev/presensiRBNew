@extends('layouts.app')
@section('title', 'Input Izin — Admin')
@section('content')
<div class="page-container" style="max-width:640px;">
    <div style="padding-top:16px;margin-bottom:20px;">
        <a href="{{ route('admin.leave.index') }}" style="color:var(--primary);text-decoration:none;font-size:0.875rem;">← Kembali</a>
        <div class="page-title" style="margin-top:8px;">📝 Input Izin Karyawan</div>
        <div class="page-subtitle">Izin yang diinput admin langsung berstatus disetujui.</div>
    </div>

    <div class="card" x-data="{ type: '{{ old('type', 'izin') }}' }">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.leave.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="form-group">
                    <label class="form-label">Karyawan <span>*</span></label>
                    <select name="user_id" class="form-control" required>
                        <option value="">Pilih karyawan...</option>
                        @foreach($employees as $emp)
                            <option value="{{ $emp->id }}" @selected((string) old('user_id') === (string) $emp->id)>{{ $emp->name }}{{ $emp->nik ? ' — ' . $emp->nik : '' }}</option>
                        @endforeach
                    </select>
                    @error('user_id')<div class="form-error">{{ $message }}</div>@enderror
                </div>

                <div class="form-group">
                    <label class="form-label">Jenis <span>*</span></label>
                    <select name="type" class="form-control" x-model="type" required>
                        <option value="izin">Izin Tidak Masuk</option>
                        <option value="sakit">Sakit</option>
                        <option value="cuti">Cuti</option>
                    </select>
                    @error('type')<div class="form-error">{{ $message }}</div>@enderror
                </div>

                <div class="date-range">
                    <div class="form-group">
                        <label class="form-label">Dari Tanggal <span>*</span></label>
                        <input type="date" name="start_date" class="form-control" value="{{ old('start_date', now()->toDateString()) }}" required>
                        @error('start_date')<div class="form-error">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Sampai Tanggal <span>*</span></label>
                        <input type="date" name="end_date" class="form-control" value="{{ old('end_date', now()->toDateString()) }}" required>
                        @error('end_date')<div class="form-error">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Alasan / Keterangan <span x-show="type === 'izin'">*</span></label>
                    <textarea name="reason" class="form-control" rows="3" maxlength="1000" :required="type === 'izin'">{{ old('reason') }}</textarea>
                    @error('reason')<div class="form-error">{{ $message }}</div>@enderror
                </div>

                <div class="form-group">
                    <label class="form-label">Lampiran (opsional)</label>
                    <label class="file-pick" :class="fileName && 'has'" x-data="{ fileName: '' }">
                        <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf" @change="fileName = $event.target.files[0]?.name || ''">
                        <i class="ph" :class="fileName ? 'ph-file-check' : 'ph-paperclip'"></i>
                        <span class="file-pick-text">
                            <span class="file-pick-name" x-text="fileName || 'Unggah surat dokter / keterangan'"></span>
                            <span class="file-pick-sub" x-text="fileName ? 'Ketuk untuk mengganti' : 'JPG, PNG, atau PDF · maks 5 MB'"></span>
                        </span>
                    </label>
                    @error('attachment')<div class="form-error">{{ $message }}</div>@enderror
                </div>

                <button type="submit" class="btn btn-primary btn-full btn-lg"><i class="ph ph-floppy-disk"></i> Simpan Izin</button>
            </form>
        </div>
    </div>
</div>
@endsection
