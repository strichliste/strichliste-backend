import { Controller } from '@hotwired/stimulus';

const FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128'];

// Barcode scanning with the phone camera. The button stays hidden unless this
// is a phone with a camera the browser lets us use (needs HTTPS or localhost).
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['button', 'dialog', 'video', 'error'];
    static values = { wasm: String, input: String };

    async connect() {
        this.buttonTarget.hidden = !(await this.supported());
    }

    disconnect() {
        this.stop();
        this.dialogTarget.close();
    }

    async supported() {
        const phone =
            matchMedia('(pointer: coarse)').matches &&
            Math.min(screen.width, screen.height) < 600;
        // mediaDevices is missing without HTTPS
        if (!phone || !navigator.mediaDevices?.getUserMedia) return false;
        if (!window.WebAssembly && !(await this.nativeWorks())) return false;
        try {
            const devices = await navigator.mediaDevices.enumerateDevices();
            return devices.some((device) => device.kind === 'videoinput');
        } catch {
            return false;
        }
    }

    async nativeWorks() {
        const formats = await window.BarcodeDetector?.getSupportedFormats();
        return FORMATS.every((format) => formats?.includes(format));
    }

    async detector() {
        if (await this.nativeWorks()) {
            return new window.BarcodeDetector({ formats: FORMATS });
        }
        const { BarcodeDetector, prepareZXingModule } =
            await import('barcode-detector/ponyfill');
        // the library would load this file from a CDN
        prepareZXingModule({
            overrides: { locateFile: () => this.wasmValue },
        });
        return new BarcodeDetector({ formats: FORMATS });
    }

    async open() {
        this.errorTarget.hidden = true;
        this.videoTarget.hidden = false;
        this.dialogTarget.showModal();
        const scan = (this.scan = {});
        try {
            const [stream, detector] = await Promise.all([
                this.startCamera(scan),
                this.detector(),
            ]);
            if (this.scan !== scan) return;
            this.videoTarget.srcObject = stream;
            await this.videoTarget.play();
            await this.read(detector, scan);
        } catch {
            if (this.scan !== scan) return;
            this.stop();
            this.videoTarget.hidden = true;
            this.errorTarget.hidden = false;
        }
    }

    async startCamera(scan) {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: 'environment',
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
        });
        // closed while the browser was asking for permission
        if (this.scan === scan) this.stream = stream;
        else stream.getTracks().forEach((track) => track.stop());
        return stream;
    }

    async read(detector, scan) {
        while (this.scan === scan) {
            const [code] = await detector.detect(this.videoTarget);
            if (this.scan !== scan) return;
            if (code) {
                this.dialogTarget.close();
                this.send(code.rawValue);
                return;
            }
            await new Promise((resolve) => setTimeout(resolve, 100));
        }
    }

    send(code) {
        if (!this.inputValue) {
            this.dispatch('code', { detail: code });
            return;
        }
        const input = document.querySelector(this.inputValue);
        input.value = code;
        input.form.requestSubmit();
    }

    close() {
        this.dialogTarget.close();
    }

    // also runs when the dialog is closed with Escape or the back gesture
    stop() {
        this.scan = null;
        this.stream?.getTracks().forEach((track) => track.stop());
        this.stream = null;
        this.videoTarget.srcObject = null;
    }
}
