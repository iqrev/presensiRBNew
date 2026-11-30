/**
 * FaceEngine — wrapper di atas face-api.js agar analisis wajah tetap jalan di HP lemah.
 *
 *  - Memilih backend TF.js otomatis: WebGL (hanya jika GPU mendukung float32) → WASM → CPU.
 *  - HP memakai Tiny Face Detector (ringan); desktop memakai SSD MobileNet.
 *  - Warm-up setelah model dimuat supaya deteksi pertama tidak lambat.
 *  - Timeout + fallback ke backend berikutnya bila hasil rusak (NaN) atau error.
 *  - Mengirim log diagnostik ke server saat gagal.
 *
 * Butuh: face-api.min.js (@vladmandic/face-api 1.7.12, TF.js 4.7.0) dimuat lebih dulu.
 */
window.FaceEngine = (() => {
    const tf = faceapi.tf;
    const TFJS_VERSION = tf.version_core || '4.7.0';
    const WASM_PATH = `https://cdn.jsdelivr.net/npm/@tensorflow/tfjs-backend-wasm@${TFJS_VERSION}/dist/`;
    const LOCAL_MODELS = '/models';
    const TINY_MODEL_URI = 'https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.12/model';
    const BACKEND_ORDER = ['webgl', 'wasm', 'cpu'];
    const DETECT_TIMEOUT_MS = 25000;

    const state = {
        ready: false,
        backend: null,
        float32: null,
        detector: null,
        gpu: null,
        timings: {},
        errors: [],
    };

    let initPromise = null;
    let diagnosticsUrl = null;

    const isMobile = () => {
        const ua = navigator.userAgent || '';
        return /Android|iPhone|iPad|iPod|Mobile/i.test(ua)
            || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1); // iPadOS
    };

    const now = () => (performance && performance.now ? performance.now() : Date.now());

    const withTimeout = (promise, ms, label) => Promise.race([
        promise,
        new Promise((_, reject) => setTimeout(() => reject(new Error(`timeout: ${label}`)), ms)),
    ]);

    const pushError = (where, err) => {
        state.errors.push(`${where}: ${err && err.message ? err.message : err}`);
        if (state.errors.length > 10) state.errors.shift();
    };

    function readGpuInfo() {
        try {
            const canvas = document.createElement('canvas');
            const gl = canvas.getContext('webgl2') || canvas.getContext('webgl');
            if (!gl) return 'no-webgl';
            const ext = gl.getExtension('WEBGL_debug_renderer_info');
            const renderer = ext ? gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) : gl.getParameter(gl.RENDERER);
            return `${gl instanceof WebGL2RenderingContext ? 'webgl2' : 'webgl1'} | ${renderer}`;
        } catch (e) {
            return 'unknown';
        }
    }

    async function trySetBackend(name) {
        try {
            if (!(await tf.setBackend(name))) return false;
            await tf.ready();
            if (tf.getBackend() !== name) return false;

            if (name === 'webgl') {
                state.float32 = tf.env().getBool('WEBGL_RENDER_FLOAT32_CAPABLE');
                if (!state.float32) {
                    // GPU hanya float16 → output SSD/recognition rusak (NaN). Jangan dipakai.
                    pushError('webgl', 'float32 tidak didukung GPU');
                    return false;
                }
            }

            // Sanity check: operasi kecil harus menghasilkan angka valid.
            const value = tf.tidy(() => tf.tensor1d([1.5, 2.5]).mul(2).sum().dataSync()[0]);
            if (value !== 8) {
                pushError(name, `sanity check gagal (${value})`);
                return false;
            }
            return true;
        } catch (err) {
            pushError(name, err);
            return false;
        }
    }

    async function selectBackend(startAfter = null) {
        const start = startAfter ? BACKEND_ORDER.indexOf(startAfter) + 1 : 0;
        for (const name of BACKEND_ORDER.slice(start)) {
            if (await trySetBackend(name)) {
                state.backend = name;
                return name;
            }
        }
        throw new Error('Tidak ada backend AI yang bisa dipakai di perangkat ini.');
    }

    async function loadModels() {
        const t0 = now();
        if (isMobile()) {
            try {
                await faceapi.nets.tinyFaceDetector.loadFromUri(TINY_MODEL_URI);
                state.detector = 'tiny';
            } catch (err) {
                pushError('tiny-model', err);
            }
        }
        if (!state.detector) {
            await faceapi.nets.ssdMobilenetv1.loadFromUri(LOCAL_MODELS);
            state.detector = 'ssd';
        }
        await faceapi.nets.faceLandmark68Net.loadFromUri(LOCAL_MODELS);
        await faceapi.nets.faceRecognitionNet.loadFromUri(LOCAL_MODELS);
        state.timings.load_ms = Math.round(now() - t0);
    }

    function detectorOptions() {
        return state.detector === 'tiny'
            ? new faceapi.TinyFaceDetectorOptions({ inputSize: 416, scoreThreshold: 0.45 })
            : new faceapi.SsdMobilenetv1Options({ minConfidence: 0.5, maxResults: 1 });
    }

    /** Jalankan semua net sekali agar shader/kernel terkompilasi sebelum foto asli. */
    async function warmUp() {
        const t0 = now();
        const canvas = document.createElement('canvas');
        canvas.width = 160;
        canvas.height = 160;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#888';
        ctx.fillRect(0, 0, 160, 160);

        await faceapi.detectSingleFace(canvas, detectorOptions());
        await faceapi.detectFaceLandmarks(canvas);
        const descriptor = await faceapi.computeFaceDescriptor(canvas);
        const values = Array.isArray(descriptor) ? descriptor[0] : descriptor;
        if (!values || Array.from(values).some(Number.isNaN)) {
            throw new Error('hasil warm-up berisi NaN');
        }
        state.timings.warmup_ms = Math.round(now() - t0);
    }

    async function init() {
        if (state.ready) return state;
        if (initPromise) return initPromise;

        initPromise = (async () => {
            state.gpu = readGpuInfo();
            try {
                tf.setWasmPaths(WASM_PATH); // harus sebelum backend wasm diinisialisasi
            } catch (err) {
                pushError('wasm-path', err);
            }

            await selectBackend();
            await loadModels();

            // Kalau warm-up gagal di backend ini, turun ke backend berikutnya.
            while (true) {
                try {
                    await withTimeout(warmUp(), DETECT_TIMEOUT_MS, 'warm-up');
                    break;
                } catch (err) {
                    pushError(`warmup@${state.backend}`, err);
                    await selectBackend(state.backend); // throws kalau sudah habis
                }
            }

            state.ready = true;
            return state;
        })();

        try {
            return await initPromise;
        } catch (err) {
            initPromise = null;
            report('init_failed', { error: err.message });
            throw err;
        }
    }

    async function detectOnce(input) {
        const detection = await withTimeout(
            faceapi.detectSingleFace(input, detectorOptions()).withFaceLandmarks().withFaceDescriptor(),
            DETECT_TIMEOUT_MS,
            'deteksi wajah'
        );
        if (!detection) return null;

        const descriptor = Array.from(detection.descriptor);
        if (descriptor.length !== 128 || descriptor.some((v) => !Number.isFinite(v))) {
            throw new Error('descriptor tidak valid (NaN)');
        }
        return descriptor;
    }

    /**
     * Deteksi 1 wajah dan kembalikan descriptor 128 angka, atau null kalau tidak ada wajah.
     * Kalau backend error/timeout, otomatis pindah ke backend berikutnya dan coba sekali lagi.
     */
    async function getDescriptor(input) {
        await init();
        const t0 = now();
        try {
            const result = await detectOnce(input);
            state.timings.detect_ms = Math.round(now() - t0);
            if (!result) report('no_face');
            return result;
        } catch (err) {
            pushError(`detect@${state.backend}`, err);
            const failedBackend = state.backend;
            try {
                await selectBackend(failedBackend);
                const result = await detectOnce(input);
                state.timings.detect_ms = Math.round(now() - t0);
                report('backend_fallback', { from: failedBackend, error: err.message });
                if (!result) report('no_face');
                return result;
            } catch (err2) {
                report('detect_failed', { error: err2.message });
                throw err2;
            }
        }
    }

    function report(event, extra = {}) {
        if (!diagnosticsUrl) return;
        const token = document.querySelector('meta[name="csrf-token"]');
        const payload = {
            event,
            backend: state.backend,
            float32: state.float32,
            detector: state.detector,
            gpu: state.gpu,
            mobile: isMobile(),
            memory_gb: navigator.deviceMemory || null,
            timings: state.timings,
            errors: state.errors.slice(-5),
            ...extra,
        };
        try {
            fetch(diagnosticsUrl, {
                method: 'POST',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token ? token.content : '',
                },
                body: JSON.stringify(payload),
            }).catch(() => {});
        } catch (e) { /* diagnostik tidak boleh mengganggu presensi */ }
    }

    return {
        init,
        getDescriptor,
        report,
        state,
        setDiagnosticsUrl(url) { diagnosticsUrl = url; },
    };
})();
