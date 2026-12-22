import { Controller } from '@hotwired/stimulus';

// Dynamic participant rows for the split-invoice form. Focus follows each
// mutation (new row's select on add, a neighbour on remove) so keyboard users
// aren't dropped to <body>, and every select / remove button gets a numbered
// accessible name — identical names are indistinguishable in a SR rotor.
export default class extends Controller {
    static targets = ['list', 'template', 'add', 'preview', 'submit', 'review'];
    static values = {
        rowLabel: String,
        removeLabel: String,
        previewLabel: String,
        duplicateLabel: String,
        currency: String,
    };

    connect() {
        this.refresh();
        this.onInput = () => this.updatePreview();
        this.element.addEventListener('input', this.onInput);
        this.element.addEventListener('change', this.onInput);
        // rows get their Tom Select after us; relabel once each one exists
        this.onPicker = () => this.refresh();
        this.element.addEventListener('autocomplete:connect', this.onPicker);
        this.updatePreview(true);
    }

    disconnect() {
        this.element.removeEventListener('input', this.onInput);
        this.element.removeEventListener('change', this.onInput);
        this.element.removeEventListener('autocomplete:connect', this.onPicker);
    }

    add(event) {
        event.preventDefault();
        if (!this.hasTemplateTarget) return;
        const frag = this.templateTarget.content.cloneNode(true);
        this.listTarget.appendChild(frag);
        this.refresh();
        this.updatePreview();
        const row = this.rows().at(-1);
        // wait a frame: Stimulus enhances the inserted select asynchronously
        requestAnimationFrame(() => this.pickIn(row)?.focus());
    }

    remove(event) {
        event.preventDefault();
        const row = event.currentTarget.closest('.participants__row');
        if (!row) return;
        if (this.rows().length <= 1) return; // always keep at least one row

        // pick the focus target before the row detaches
        const prev = row.previousElementSibling;
        const next = row.nextElementSibling;
        row.remove();
        this.refresh();
        this.updatePreview();

        const focusTarget =
            this.pickIn(prev) ||
            this.pickIn(next) ||
            (this.hasAddTarget ? this.addTarget : null);
        if (focusTarget) focusTarget.focus();
    }

    // the focusable picker: Tom Select's input, or the plain select without it
    pickIn(row) {
        return (
            row?.querySelector('.ts-control input') ||
            row?.querySelector('select')
        );
    }

    rows() {
        return Array.from(
            this.listTarget.querySelectorAll('.participants__row'),
        );
    }

    // Same integer-cent remainder rule as SplitCalculator. Use the server's
    // preview for grouped or other complex formats handled by MoneyParser.
    updatePreview(initial = false) {
        const entries = this.rows().map((row) => ({
            id: row.querySelector('select').value,
            share: row.querySelector('.participants__share'),
        }));
        const selected = entries.filter((entry) => entry.id);
        const duplicate =
            new Set(selected.map((entry) => entry.id)).size !== selected.length;
        this.submitTarget.disabled = duplicate;
        this.previewTarget.classList.toggle('row-error', duplicate);

        const raw = this.element.querySelector('#amount').value.trim();
        const match = raw.match(/^([0-9]+)(?:[.,]([0-9]{1,2}))?$/);
        this.reviewTarget.hidden = !raw || !!match;
        if (initial && raw && !match && !duplicate) return;
        this.previewTarget.textContent = duplicate
            ? this.duplicateLabelValue
            : '';
        entries.forEach((entry) => (entry.share.textContent = ''));
        if (!match || duplicate || !selected.length) return;

        const cents =
            Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0'));
        if (!Number.isSafeInteger(cents) || cents < 1) return;
        const formatter = new Intl.NumberFormat(document.documentElement.lang, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
        const format = (n) => this.currencyValue + formatter.format(n / 100);
        const payer = this.element.querySelector('#recipient').value;
        const base = Math.floor(cents / selected.length);
        const remainder = cents % selected.length;
        let credit = 0;
        selected.forEach(({ id, share }, i) => {
            const amount = base + (i < remainder ? 1 : 0);
            share.textContent = format(amount);
            if (id !== payer) credit += amount;
        });
        if (payer) {
            this.previewTarget.textContent = this.previewLabelValue.replace(
                '%share%',
                format(credit),
            );
        }
    }

    refresh() {
        const rows = this.rows();
        const showRemove = rows.length > 1;
        rows.forEach((row, i) => {
            const btn = row.querySelector('.participants__remove');
            if (btn) {
                btn.hidden = !showRemove;
                if (this.hasRemoveLabelValue)
                    btn.setAttribute(
                        'aria-label',
                        `${this.removeLabelValue} ${i + 1}`,
                    );
            }
            if (!this.hasRowLabelValue) return;
            row.querySelectorAll('select, .ts-control input').forEach((el) =>
                el.setAttribute('aria-label', `${this.rowLabelValue} ${i + 1}`),
            );
        });
    }
}
