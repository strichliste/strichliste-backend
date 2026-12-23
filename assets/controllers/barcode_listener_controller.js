import { Controller } from '@hotwired/stimulus';

// Scanners use modifiers to type capitals and punctuation.
const modifiers = new Set([
    'Shift',
    'Control',
    'Alt',
    'AltGraph',
    'Meta',
    'CapsLock',
]);

// Document-level barcode scanner for the user detail page. A USB-HID scanner
// types in a fast burst (<30ms between keys) ending with Enter; buffered keys
// are dropped once more than `gap` ms passes, which is what separates a scan
// from a human typing. On Enter with enough buffered, POST to the buy endpoint.
export default class extends Controller {
    static values = {
        action: String, // POST URL for `transactions_buy`
        token: String, // CSRF token, scoped to this user
        gap: { type: Number, default: 200 },
        minLength: { type: Number, default: 3 },
    };

    static textEntry =
        'input:not([type="checkbox"], [type="radio"], [type="button"], [type="submit"], [type="reset"], [type="image"]), textarea, select';

    connect() {
        this.reset();
        this.lastKeyAt = 0;
        this.submitted = false;
        this.handler = (e) => this.onKey(e);
        document.addEventListener('keydown', this.handler, { capture: true });
    }

    disconnect() {
        document.removeEventListener('keydown', this.handler, {
            capture: true,
        });
    }

    reset() {
        this.buffer = '';
        this.garbled = false;
    }

    onKey(e) {
        if (!e.isTrusted || modifiers.has(e.key)) return;
        if (
            e.target?.matches?.(this.constructor.textEntry) ||
            e.target?.isContentEditable
        ) {
            this.reset();
            return;
        }

        const now = performance.now();
        if (now - this.lastKeyAt > this.gapValue) this.reset();
        this.lastKeyAt = now;

        // Ctrl+Alt can produce a printable character via AltGr.
        const shortcut = e.metaKey || e.ctrlKey !== e.altKey;
        if (e.key === 'Enter') {
            const { buffer: code, garbled } = this;
            this.reset();
            if (!code && !garbled) return;

            // Even a rejected scan must not press the focused button.
            e.preventDefault();
            if (
                garbled ||
                shortcut ||
                [...code].length < this.minLengthValue ||
                this.submitted
            ) {
                return;
            }
            // a double-trigger scan before the page reloads must buy exactly once
            this.submitted = true;
            this.submit(code);
            return;
        }

        if (e.key === ' ') {
            if (!this.buffer && !this.garbled) return;
            e.preventDefault(); // Space inside a barcode can also press a button.
        }

        // Never join the two halves of a damaged scan into another barcode.
        if (shortcut || e.repeat || e.isComposing) {
            this.garbled = true;
        } else if (/^.$/u.test(e.key)) {
            this.buffer += e.key;
        } else if (
            this.buffer ||
            ['Dead', 'Process', 'Unidentified'].includes(e.key)
        ) {
            this.garbled = true;
        }
    }

    scanned({ detail }) {
        this.submit(detail);
    }

    submit(barcode) {
        const scan = document.getElementById('buy-scan');
        if (scan) {
            scan.value = barcode;
            scan.form.requestSubmit();
            scan.value = '';
            this.submitted = false;
            return;
        }

        // hidden form keeps this on Symfony's normal CSRF/redirect/flash path
        const form = document.createElement('form');
        form.method = 'post';
        form.action = this.actionValue;
        form.style.display = 'none';

        const csrf = document.createElement('input');
        csrf.type = 'hidden';
        csrf.name = '_token';
        csrf.value = this.tokenValue;
        form.appendChild(csrf);

        const bc = document.createElement('input');
        bc.type = 'hidden';
        bc.name = 'barcode';
        bc.value = barcode;
        form.appendChild(bc);

        document.body.appendChild(form);
        form.submit();
    }
}
