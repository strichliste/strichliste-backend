import { Controller } from '@hotwired/stimulus';

// Keep Enter and the search button for global search. Live results use the
// paginated user list, so an inactive member can be found from any page.
export default class extends Controller {
    filter() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => {
            const url = new URL(location.pathname, location.origin);
            const query = this.element.value.trim();
            if (query) url.searchParams.set('q', query);
            document.getElementById('user-results').src = url.href;
            window.scrollTo(0, 0);
        }, 150);
    }

    clear() {
        this.element.value = '';
        this.filter();
    }

    disconnect() {
        clearTimeout(this.timer);
    }
}
