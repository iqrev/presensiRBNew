@extends('layouts.app')
@section('title', 'Pengajuan Izin / Sakit')

@section('content')
<style>
    .kl { max-width: 480px; margin: 0 auto; padding: 16px; box-sizing: border-box; }
    .kl-types { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .kl-type { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; padding: 14px 8px; text-align: center; line-height: 1.25; min-height: 84px; border: 2px solid var(--gray-200); border-radius: 12px; cursor: pointer; font-weight: 600; color: var(--gray-700); background: #fff; }
    .kl-type i { font-size: 1.6rem; }
    .kl-type input { display: none; }
    .kl-type.on { border-color: var(--primary); background: var(--primary-50); color: var(--primary-dark); }
    .kl-ac { position: relative; }
    .kl-ac .form-control { padding-right: 40px; }
    .kl-ac-picked { border-color: var(--primary) !important; background: var(--primary-50) !important; }
    .kl-ac-ok { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); color: var(--primary); font-size: 1.2rem; pointer-events: none; }
    .kl-ac-list { position: absolute; z-index: 30; left: 0; right: 0; top: calc(100% + 6px); max-height: 280px; overflow-y: auto; background: #fff; border: 1px solid var(--gray-200); border-radius: 12px; box-shadow: 0 10px 24px rgba(15,23,42,.12); }
    .kl-ac-item { display: flex; flex-direction: column; align-items: flex-start; width: 100%; padding: 12px 14px; border: 0; border-bottom: 1px solid var(--gray-100); background: #fff; font: inherit; text-align: left; cursor: pointer; }
    .kl-ac-item:last-child { border-bottom: 0; }
    .kl-ac-item.on, .kl-ac-item:active { background: var(--primary-50); }
    .kl-ac-name { font-weight: 600; color: var(--gray-900); font-size: .95rem; }
    .kl-ac-sub { font-size: .75rem; color: var(--gray-500); }
    .kl-ac-empty { padding: 14px; font-size: .85rem; color: var(--gray-500); }
    @media (max-width: 380px) { .kl { padding: 12px; } }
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

                <div class="form-group" x-data="employeePicker(@js(old('user_id')), @js(old('employee_name', '')))" @click.outside="open = false">
                    <label class="form-label" for="employee_name">Nama Karyawan <span>*</span></label>
                    <div class="kl-ac">
                        <input type="text" id="employee_name" name="employee_name" class="form-control" x-model="query"
                            @input.debounce.250ms="search()" @focus="query.length >= 2 && !selectedId && search()"
                            @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                            @keydown.enter="if (open && results.length) { $event.preventDefault(); choose(results[active] || results[0]); }"
                            @keydown.escape="open = false"
                            :class="selectedId && 'kl-ac-picked'"
                            placeholder="Ketik minimal 2 huruf nama Anda" autocomplete="off" autocapitalize="words" required>
                        <i class="ph ph-check-circle kl-ac-ok" x-show="selectedId" x-cloak></i>
                        <input type="hidden" name="user_id" :value="selectedId">

                        <div class="kl-ac-list" x-show="open" x-cloak>
                            <template x-if="loading"><div class="kl-ac-empty">Mencari…</div></template>
                            <template x-if="!loading && !results.length"><div class="kl-ac-empty">Nama tidak ditemukan. Hubungi HR jika nama Anda belum terdaftar.</div></template>
                            <template x-for="(emp, i) in results" :key="emp.id">
                                <button type="button" class="kl-ac-item" :class="i === active && 'on'" @click="choose(emp)" @mouseenter="active = i">
                                    <span class="kl-ac-name" x-text="emp.name"></span>
                                    <span class="kl-ac-sub" x-text="emp.jabatan || 'Karyawan'"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                    <div class="kl-hint" x-show="query.length >= 2 && !selectedId && !open" x-cloak>Pilih nama dari daftar yang muncul.</div>
                    @error('user_id')<div class="form-error">{{ $message }}</div>@enderror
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

                <div class="date-range">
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
                    <label class="file-pick" :class="fileName && 'has'" x-data="{ fileName: '' }">
                        <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf" :required="type === 'sakit'"
                            @change="fileName = $event.target.files[0]?.name || ''">
                        <i class="ph" :class="fileName ? 'ph-file-check' : 'ph-camera'"></i>
                        <span class="file-pick-text">
                            <span class="file-pick-name" x-text="fileName || (type === 'sakit' ? 'Foto / unggah surat dokter' : 'Unggah lampiran (opsional)')"></span>
                            <span class="file-pick-sub" x-text="fileName ? 'Ketuk untuk mengganti' : 'JPG, PNG, atau PDF · maks 5 MB'"></span>
                        </span>
                    </label>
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

@push('scripts')
<script>
function employeePicker(initialId, initialName) {
    return {
        query: initialName || '',
        selectedId: initialId || '',
        selectedName: initialId ? (initialName || '') : '',
        results: [],
        open: false,
        loading: false,
        active: 0,
        controller: null,

        async search() {
            // Mengetik ulang setelah memilih = batalkan pilihan.
            if (this.selectedId && this.query !== this.selectedName) {
                this.selectedId = '';
                this.selectedName = '';
            }
            if (this.selectedId) return;

            const q = this.query.trim();
            if (q.length < 2) { this.open = false; this.results = []; return; }

            this.controller?.abort();
            this.controller = new AbortController();
            this.loading = true;
            this.open = true;
            try {
                const res = await fetch(`{{ route('kiosk.leave.employees') }}?q=${encodeURIComponent(q)}`, {
                    headers: { 'Accept': 'application/json' },
                    signal: this.controller.signal,
                });
                this.results = res.ok ? await res.json() : [];
                this.active = 0;
            } catch (e) {
                if (e.name !== 'AbortError') this.results = [];
            } finally {
                this.loading = false;
            }
        },

        move(step) {
            if (!this.open || !this.results.length) return;
            this.active = (this.active + step + this.results.length) % this.results.length;
        },

        choose(emp) {
            this.selectedId = emp.id;
            this.selectedName = emp.name;
            this.query = emp.name;
            this.open = false;
        },
    };
}
</script>
@endpush
