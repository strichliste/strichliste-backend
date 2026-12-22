import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'item', 'status', 'scanForm', 'clear', 'more'];
    static values = {
        perPage: Number,
        resultsLabel: String,
        noResultsLabel: String,
    };

    connect() {
        // the search input ships hidden (useless without JS); the manual barcode
        // form is the no-JS scanner fallback, so hide it once JS is alive
        this.inputTarget.hidden = false;
        if (this.hasScanFormTarget) this.scanFormTarget.hidden = true;
        this.shown = this.perPageValue || Infinity;
        this.filter();
    }

    more(event) {
        this.shown += this.perPageValue;
        this.filter();
        // a focused button would swallow barcode scans
        event.currentTarget.blur();
    }

    clear() {
        this.inputTarget.value = '';
        this.filter();
        this.inputTarget.focus();
    }

    filter() {
        const q = (this.inputTarget.value || '').trim().toLowerCase();
        let visible = 0;
        this.itemTargets.forEach((el, index) => {
            const match = q
                ? (el.dataset.articleName || '').includes(q)
                : index < this.shown;
            el.hidden = !match;
            if (match) visible += 1;
        });
        if (this.hasMoreTarget) {
            this.moreTarget.hidden =
                q !== '' || this.shown >= this.itemTargets.length;
        }
        this.clearTarget.hidden = !this.inputTarget.value;
        this.statusTarget.classList.toggle(
            'visually-hidden',
            !q || visible > 0,
        );
        this.announce(q, visible);
    }

    announce(query, visible) {
        if (!this.hasStatusTarget) return;
        // stay silent until the operator types, so focusing the field
        // doesn't announce the full list
        if (query === '') {
            this.statusTarget.textContent = '';
            return;
        }
        this.statusTarget.textContent =
            visible === 0
                ? this.noResultsLabelValue
                : `${visible} ${this.resultsLabelValue}`;
    }
}
