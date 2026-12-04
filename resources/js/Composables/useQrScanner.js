import QrScanner from 'qr-scanner';
import { onBeforeUnmount, reactive, ref } from 'vue';

/**
 * Camera QR decoding for the staff scanner. Uses the native BarcodeDetector where the browser has
 * one and qr-scanner's worker otherwise. The same value decoded again within 3 s is ignored, so a
 * card held in front of the camera fires once.
 *
 * state: idle | starting | active | denied | unavailable | error
 */
export function useQrScanner(videoEl) {
    const state = ref('idle');
    const error = ref(null);
    const torch = reactive({ supported: false, on: false, toggle });

    let scanner = null;
    let handler = () => {};
    let last = { value: null, at: 0 };

    function onDecode(cb) {
        handler = cb;
    }

    async function start() {
        if (state.value === 'active' || state.value === 'starting') return;
        error.value = null;

        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            // Cameras need HTTPS (or localhost); without it there is nothing to ask for.
            state.value = 'unavailable';
            error.value = 'insecure';
            return;
        }

        state.value = 'starting';
        try {
            if (!(await QrScanner.hasCamera())) {
                state.value = 'unavailable';
                return;
            }
            scanner ??= new QrScanner(videoEl.value, (result) => emit(result.data), {
                preferredCamera: 'environment',
                maxScansPerSecond: 8,
                highlightScanRegion: false,
                highlightCodeOutline: false,
                returnDetailedScanResult: true,
            });
            await scanner.start();
            state.value = 'active';
            torch.supported = await scanner.hasFlash().catch(() => false);
            torch.on = false;
        } catch (e) {
            const message = String(e?.name ?? e?.message ?? e);
            if (/NotAllowed|Permission|denied/i.test(message)) state.value = 'denied';
            else if (/NotFound|not found|Overconstrained/i.test(message)) state.value = 'unavailable';
            else {
                state.value = 'error';
                error.value = message;
            }
        }
    }

    function emit(value) {
        const now = Date.now();
        if (value === last.value && now - last.at < 3000) return;
        last = { value, at: now };
        handler(value);
    }

    function stop() {
        scanner?.stop();
        torch.on = false;
        if (state.value === 'active' || state.value === 'starting') state.value = 'idle';
    }

    /** Pause decoding without releasing the camera (e.g. while a result sheet is open). */
    function pause() {
        scanner?.pause(false);
    }

    function resume() {
        if (scanner && state.value === 'active') scanner.start();
    }

    /** Forget the last value so the same card can be scanned again right away (after "Scan next"). */
    function reset() {
        last = { value: null, at: 0 };
    }

    async function toggle() {
        if (!scanner || !torch.supported) return;
        await scanner.toggleFlash();
        torch.on = scanner.isFlashOn();
    }

    onBeforeUnmount(() => {
        scanner?.destroy();
        scanner = null;
    });

    return { start, stop, pause, resume, reset, onDecode, state, error, torch };
}
