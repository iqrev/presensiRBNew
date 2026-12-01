@extends('layouts.app')
@section('title', 'Mesin Presensi')

@section('content')
<style>
    /* Sengaja polos: tanpa blur, bayangan besar, atau animasi berat supaya ringan di HP Android. */
    .ck { max-width: 480px; margin: 0 auto; padding: 16px; display: flex; flex-direction: column; gap: 16px; min-height: calc(100dvh - 65px); box-sizing: border-box; }
    .ck-head { text-align: center; }
    .ck-date { color: var(--gray-500); font-size: .9rem; }
    .ck-clock { font-size: 2.4rem; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1.1; color: var(--gray-900); }
    .ck-box { flex: 1; display: flex; flex-direction: column; gap: 12px; }
    .ck-center { flex: 1; display: flex; flex-direction: column; justify-content: center; text-align: center; gap: 12px; }
    .ck-btns { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .ck-big { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 22px 8px; border: 0; border-radius: 14px; font: inherit; font-size: 1.05rem; font-weight: 600; color: #fff; background: var(--primary); }
    .ck-big i { font-size: 1.9rem; }
    .ck-big.out { background: var(--gray-800); }
    .ck-big:disabled { opacity: .6; }
    .ck-cam { position: relative; flex: 1; min-height: 300px; border-radius: 14px; overflow: hidden; background: #000; }
    /* Preview digambar ke <canvas> (dicerminkan di canvas). Video tidak diberi CSS transform:
       di sebagian HP Android, <video> + transform + WebGL (TF.js) tampil hitam walau frame-nya ada. */
    .ck-cam video, .ck-cam .ck-preview, .ck-cam img { position: absolute; inset: 0; width: 100%; height: 100%; }
    .ck-cam video { object-fit: cover; }
    .ck-cam img { object-fit: cover; transform: scaleX(-1); }
    .ck-oval { position: absolute; left: 50%; top: 46%; width: 62%; max-width: 240px; aspect-ratio: 3 / 4; transform: translate(-50%, -50%); border: 3px solid rgba(255,255,255,.85); border-radius: 50%; pointer-events: none; }
    .ck-debug { position: absolute; left: 8px; right: 8px; bottom: 8px; padding: 6px 8px; border-radius: 8px; background: rgba(0,0,0,.7); color: #A7F3D0; font: 11px/1.4 ui-monospace, Menlo, monospace; white-space: pre-wrap; word-break: break-all; }
    .ck-tag { position: absolute; top: 10px; left: 10px; padding: 4px 10px; border-radius: 99px; font-size: .75rem; font-weight: 600; color: #fff; background: rgba(0,0,0,.6); }
    .ck-status { text-align: center; font-size: .95rem; font-weight: 600; color: var(--gray-700); min-height: 1.4em; }
    .ck-row { display: flex; gap: 10px; }
    .ck-row .btn { padding: 14px; font-size: 1rem; }
    .ck-msg { padding: 12px; border-radius: 10px; font-size: .9rem; text-align: left; }
    .ck-msg.err { background: var(--danger-light); color: #b91c1c; }
    .ck-msg.warn { background: #FEF3C7; color: #92400E; font-weight: 600; }
    .ck-msg.info { background: var(--primary-50); color: var(--primary-dark); }
    .ck-res-icon { font-size: 4rem; }
    .ck-res-title { font-size: 1.2rem; font-weight: 700; color: var(--gray-900); }
    .ck-res-meta { color: var(--gray-500); font-size: .9rem; }
    .ck-spin { width: 18px; height: 18px; border: 3px solid currentColor; border-right-color: transparent; border-radius: 50%; display: inline-block; vertical-align: -3px; animation: ck-spin .8s linear infinite; }
    @keyframes ck-spin { to { transform: rotate(360deg); } }
</style>

<div class="ck" x-data="attendance()">
    <div class="ck-head">
        <div class="ck-date">{{ now()->translatedFormat('l, d F Y') }}</div>
        <div class="ck-clock" x-text="currentTime">--:--:--</div>
    </div>

    <!-- 1. Pilih Masuk / Pulang -->
    <template x-if="step === 'ready'">
        <div class="ck-box">
            <div class="ck-center">
                <div class="ck-btns">
                    <button type="button" class="ck-big" @click="start('check_in')" :disabled="busy">
                        <i class="ph ph-sign-in"></i> Masuk
                    </button>
                    <button type="button" class="ck-big out" @click="start('check_out')" :disabled="busy">
                        <i class="ph ph-sign-out"></i> Pulang
                    </button>
                </div>
                <div class="ck-msg info" x-show="busy" x-text="notice"></div>
                <div class="ck-msg err" x-show="error" x-text="error"></div>
                <div class="ck-res-meta" x-show="!busy && !error">Pastikan berada di kantor, wajah terlihat jelas, dan cahaya cukup.</div>
                <a href="{{ route('kiosk.leave.create') }}" class="btn btn-secondary btn-full" style="padding:14px;margin-top:8px;">
                    <i class="ph ph-envelope-simple"></i> Ajukan Izin / Sakit
                </a>
            </div>
        </div>
    </template>

    <!-- 2. Kamera -->
    <template x-if="step === 'camera'">
        <div class="ck-box">
            <div class="ck-cam">
                <video id="camera-video" autoplay playsinline muted></video>
                <canvas id="camera-preview" class="ck-preview"></canvas>
                <div class="ck-debug" x-show="debug" x-text="debugText"></div>
                <div class="ck-oval"></div>
                <div class="ck-tag" x-text="gpsCoords ? 'GPS OK' : 'Mencari GPS…'"></div>
            </div>
            <div class="ck-status" x-text="instruction"></div>
            <div class="ck-row">
                <button type="button" class="btn btn-primary btn-full" @click="capture()" :disabled="!canCapture">
                    <i class="ph ph-camera"></i> Ambil Foto
                </button>
                <button type="button" class="btn btn-secondary" @click="cancel()">Batal</button>
            </div>
        </div>
    </template>

    <!-- 3. Proses (analisis wajah + kirim otomatis) -->
    <template x-if="step === 'processing'">
        <div class="ck-box">
            <div class="ck-cam"><img :src="capturedDataUrl" alt="Foto presensi"></div>
            <div class="ck-status"><span class="ck-spin"></span> <span x-text="notice"></span></div>
        </div>
    </template>

    <!-- 4. Hasil -->
    <template x-if="step === 'result'">
        <div class="ck-box">
            <div class="ck-center">
                <div class="ck-res-icon" :style="result.success ? 'color:var(--primary)' : 'color:var(--danger)'">
                    <i :class="result.success ? 'ph ph-check-circle' : 'ph ph-x-circle'"></i>
                </div>
                <div class="ck-res-title" x-text="result.message"></div>
                <div class="ck-res-meta" x-show="result.success" x-text="'Jam ' + result.time + ' · ' + result.distance + ' m dari kantor'"></div>
                <div class="ck-msg" x-show="result.success && result.punctuality" :class="result.punctuality?.late ? 'warn' : 'info'">
                    <i :class="result.punctuality?.late ? 'ph ph-clock-countdown' : 'ph ph-clock'"></i>
                    <span x-text="result.punctuality?.text"></span>
                </div>
                <template x-for="w in (result.warnings || [])" :key="w">
                    <div class="ck-msg warn"><i class="ph ph-warning"></i> <span x-text="w"></span></div>
                </template>
                <button type="button" class="btn btn-secondary btn-full" style="padding:14px" @click="reset()">
                    <span x-text="result.success ? 'Selesai' : 'Coba Lagi'"></span>
                </button>
            </div>
        </div>
    </template>
</div>

<canvas id="capture-canvas" style="display:none;"></canvas>
@endsection

@push('scripts')
<script>
function attendance() {
    return {
        step: 'ready',
        type: 'check_in',
        stream: null,
        gpsCoords: null,
        error: null,
        notice: '',
        busy: false,
        result: null,
        currentTime: '--:--:--',
        instruction: '',
        canCapture: false,
        livenessDone: false,
        capturedDataUrl: null,
        timers: [],
        previewFrame: null,
        // Buka /?debug=1 untuk melihat kondisi kamera di layar (untuk lapor masalah).
        debug: new URLSearchParams(location.search).has('debug'),
        debugText: '',
        build: '{{ filemtime(resource_path('views/employee/checkin.blade.php')) }}',

        init() {
            const tick = () => {
                this.currentTime = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            };
            tick();
            setInterval(tick, 1000);

            // Siapkan AI di latar belakang begitu halaman tampil, supaya saat tombol ditekan sudah siap.
            window.addEventListener('load', () => {
                const warm = () => window.FaceEngine && FaceEngine.init().catch(() => {});
                ('requestIdleCallback' in window) ? requestIdleCallback(warm, { timeout: 3000 }) : setTimeout(warm, 1500);
            });
        },

        async start(type) {
            this.type = type;
            this.error = null;
            this.busy = true;
            this.notice = 'Menyiapkan pengenal wajah… (pertama kali bisa agak lama)';

            this.getGPS();

            try {
                // Script AI dimuat "defer"; tunggu kalau tombol ditekan sebelum selesai dimuat.
                if (!window.FaceEngine && document.readyState !== 'complete') {
                    await new Promise((resolve) => window.addEventListener('load', resolve, { once: true }));
                }
                if (!window.FaceEngine) throw new Error('script AI tidak termuat');
                FaceEngine.setDiagnosticsUrl('{{ route("attendance.diagnostics") }}');
                await FaceEngine.init();
            } catch (err) {
                this.busy = false;
                this.error = 'HP ini gagal menyiapkan pengenal wajah (' + err.message + '). Buka lewat Chrome, bukan dari WhatsApp/Instagram, atau pakai perangkat lain.';
                return;
            }

            try {
                this.stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 854 }, frameRate: { ideal: 20, max: 24 } },
                    audio: false,
                });
            } catch (err) {
                this.busy = false;
                this.error = err.name === 'NotAllowedError' ? 'Izin kamera ditolak. Izinkan akses kamera di pengaturan browser.'
                    : err.name === 'NotFoundError' ? 'Kamera tidak ditemukan di perangkat ini.'
                    : 'Gagal membuka kamera: ' + err.message;
                return;
            }

            this.busy = false;
            this.step = 'camera';
            await this.$nextTick();
            const video = document.getElementById('camera-video');
            // iOS (Safari & Chrome-iOS) wajib playsinline sebelum stream dipasang.
            video.muted = true;
            video.setAttribute('muted', '');
            video.setAttribute('playsinline', '');
            video.setAttribute('webkit-playsinline', '');
            video.playsInline = true;
            video.srcObject = this.stream;
            if (video.readyState < 1) {
                await Promise.race([
                    new Promise((resolve) => video.addEventListener('loadedmetadata', resolve, { once: true })),
                    new Promise((resolve) => setTimeout(resolve, 3000)),
                ]);
            }
            await video.play().catch(() => {});
            this.startPreview(video);
            this.runLiveness();
        },

        /**
         * Gambar frame kamera ke canvas (mirip object-fit: cover + dicerminkan).
         * Jalur ini sama dengan saat mengambil foto, jadi tetap tampil di HP yang
         * menampilkan <video> sebagai layar hitam.
         */
        startPreview(video) {
            const canvas = document.getElementById('camera-preview');
            if (!canvas) return;
            const ctx = canvas.getContext('2d', { alpha: false });
            const dpr = Math.min(window.devicePixelRatio || 1, 1.5);
            let last = 0;

            const draw = (now) => {
                if (!this.stream || this.step !== 'camera') { this.previewFrame = null; return; }
                this.previewFrame = requestAnimationFrame(draw);
                if (now - last < 40) return; // ±25 fps sudah cukup & hemat baterai
                last = now;

                if (video.paused) video.play().catch(() => {});
                const vw = video.videoWidth, vh = video.videoHeight;
                if (this.debug) this.updateDebug(video, canvas);
                if (!vw || !vh) return;

                const cw = Math.round(canvas.clientWidth * dpr), ch = Math.round(canvas.clientHeight * dpr);
                if (!cw || !ch) return;
                if (canvas.width !== cw || canvas.height !== ch) { canvas.width = cw; canvas.height = ch; }

                // object-fit: cover
                const scale = Math.max(cw / vw, ch / vh);
                const sw = cw / scale, sh = ch / scale;
                const sx = (vw - sw) / 2, sy = (vh - sh) / 2;

                ctx.setTransform(-1, 0, 0, 1, cw, 0); // cermin
                ctx.drawImage(video, sx, sy, sw, sh, 0, 0, cw, ch);
            };
            this.previewFrame = requestAnimationFrame(draw);
        },

        updateDebug(video, canvas) {
            const track = this.stream?.getVideoTracks()[0];
            const st = track?.getSettings?.() || {};
            this.debugText = [
                `build ${this.build} · sw ${navigator.serviceWorker?.controller ? 'aktif' : '-'}`,
                `video ${video.videoWidth}x${video.videoHeight} rs=${video.readyState} paused=${video.paused} t=${video.currentTime.toFixed(1)}`,
                `track ${track ? `${track.readyState} muted=${track.muted} enabled=${track.enabled} ${st.width || '?'}x${st.height || '?'}@${st.frameRate ? Math.round(st.frameRate) : '?'}` : 'tidak ada'}`,
                `canvas ${canvas.width}x${canvas.height} · ${navigator.userAgent.match(/(iPhone OS [\d_]+|Android [\d.]+)/)?.[0] || ''} ${/CriOS/.test(navigator.userAgent) ? 'Chrome-iOS' : ''}`,
            ].join('\n');
        },

        getGPS() {
            this.gpsCoords = null;
            if (!navigator.geolocation) {
                this.error = 'Browser tidak mendukung GPS.';
                return;
            }
            navigator.geolocation.getCurrentPosition(
                (pos) => { this.gpsCoords = { lat: pos.coords.latitude, lng: pos.coords.longitude }; this.updateReady(); },
                () => { this.instruction = 'GPS tidak bisa diakses. Aktifkan izin lokasi.'; },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
            );
        },

        runLiveness() {
            const steps = ['Lihat lurus ke kamera', 'Senyum sebentar', 'Kedipkan mata'];
            this.canCapture = false;
            this.livenessDone = false;
            steps.forEach((text, i) => this.timers.push(setTimeout(() => { this.instruction = text; }, i * 1500)));
            this.timers.push(setTimeout(() => { this.livenessDone = true; this.updateReady(); }, steps.length * 1500));
        },

        updateReady() {
            if (this.step !== 'camera' || !this.livenessDone) return;
            this.canCapture = !!this.gpsCoords;
            this.instruction = this.gpsCoords ? 'Siap. Tekan "Ambil Foto".' : 'Menunggu GPS…';
        },

        async capture() {
            const video = document.getElementById('camera-video');
            const canvas = document.getElementById('capture-canvas');
            if (!video || !canvas || !this.canCapture) return;

            // Batasi ukuran gambar supaya analisis tetap ringan di HP.
            const w = video.videoWidth || 640, h = video.videoHeight || 854;
            const scale = Math.min(1, 640 / w, 854 / h);
            canvas.width = Math.round(w * scale);
            canvas.height = Math.round(h * scale);
            canvas.getContext('2d', { alpha: false }).drawImage(video, 0, 0, canvas.width, canvas.height);
            this.capturedDataUrl = canvas.toDataURL('image/jpeg', 0.78);
            const blobPromise = new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.78));

            this.stopCamera();
            this.step = 'processing';
            this.notice = 'Menganalisis wajah…';

            let descriptor;
            try {
                descriptor = await FaceEngine.getDescriptor(canvas);
            } catch (err) {
                return this.backToReady('Gagal menganalisis wajah: ' + err.message + '. Silakan coba lagi.');
            }
            if (!descriptor) {
                return this.backToReady('Wajah tidak terdeteksi. Pastikan wajah terlihat jelas dan cahaya cukup.');
            }

            this.notice = 'Mengirim presensi…';
            await this.submit(await blobPromise, descriptor);
        },

        async submit(blob, descriptor) {
            const formData = new FormData();
            formData.append('_token', document.querySelector('meta[name="csrf-token"]').content);
            formData.append('photo', blob, 'attendance.jpg');
            formData.append('descriptor', JSON.stringify(descriptor));
            formData.append('latitude', this.gpsCoords.lat);
            formData.append('longitude', this.gpsCoords.lng);

            const url = this.type === 'check_in' ? '{{ route("attendance.checkin") }}' : '{{ route("attendance.checkout") }}';

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData,
                });
                let data;
                try { data = await response.json(); } catch (e) { throw new Error('Terjadi kesalahan pada server. Hubungi tim IT.'); }
                if (!response.ok) throw new Error(data.message || `Gagal memproses presensi (HTTP ${response.status}).`);

                this.result = { success: data.success, message: data.message, time: data.attendance_time || '--', distance: data.distance ?? '--', warnings: data.warnings || [], punctuality: data.punctuality || null };
                // Beri waktu lebih lama untuk membaca peringatan keterlambatan.
                if (data.success) this.timers.push(setTimeout(() => this.reset(), this.result.warnings.length ? 12000 : 5000));
            } catch (err) {
                const offline = err instanceof TypeError && err.message === 'Failed to fetch';
                this.result = { success: false, message: offline ? 'Koneksi terputus. Pastikan HP terhubung ke internet.' : err.message };
            }
            this.step = 'result';
        },

        backToReady(message) {
            this.capturedDataUrl = null;
            this.step = 'ready';
            this.error = message;
        },

        clearTimers() {
            this.timers.forEach(clearTimeout);
            this.timers = [];
        },

        stopCamera() {
            this.clearTimers();
            if (this.previewFrame) {
                cancelAnimationFrame(this.previewFrame);
                this.previewFrame = null;
            }
            if (this.stream) {
                this.stream.getTracks().forEach((t) => t.stop());
                this.stream = null;
            }
        },

        cancel() {
            this.stopCamera();
            this.step = 'ready';
        },

        reset() {
            this.clearTimers();
            this.result = null;
            this.error = null;
            this.capturedDataUrl = null;
            this.step = 'ready';
        },
    };
}
</script>
<script defer src="{{ asset('js/face-api.min.js') }}"></script>
<script defer src="{{ asset('js/face-engine.js') }}?v={{ filemtime(public_path('js/face-engine.js')) }}"></script>
@endpush
