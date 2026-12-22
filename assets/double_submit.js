// Turbo keeps the picker in place. Serialize purchases across its forms,
// including the scanner, and ignore the second tap of a quick double click.
let purchasePending = false;
let lastPurchase = -Infinity;
let lastItem;
const isPurchase = (form) =>
    form instanceof HTMLFormElement &&
    form.matches('.buy-tab__tile-form, .buy-tab__scan');
document.addEventListener(
    'submit',
    (event) => {
        if (!isPurchase(event.target)) return;
        const item =
            event.target.elements.articleId?.value ??
            event.target.elements.barcode?.value;
        if (
            purchasePending ||
            (lastItem === item && performance.now() - lastPurchase < 350)
        ) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }
        purchasePending = true;
        lastPurchase = performance.now();
        lastItem = item;
    },
    true,
);

// Disables a form's submit buttons on submit so a kiosk double-tap posts once.
// Document-level on purpose: per-form opt-in drifted and left money forms
// unguarded. Turbo reads the clicked submitter before this runs, so
// name/value submit buttons (custom-form direction) still arrive.
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || e.defaultPrevented) return;
    form.querySelectorAll(
        'button[type="submit"]:enabled, input[type="submit"]:enabled',
    ).forEach((b) => {
        b.disabled = true;
        b.setAttribute('aria-busy', 'true');
    });
});

const reEnable = (event) => {
    if (event.type === 'turbo:before-cache' || isPurchase(event.target)) {
        purchasePending = false;
    }
    document
        .querySelectorAll('button[aria-busy="true"], input[aria-busy="true"]')
        .forEach((b) => {
            b.disabled = false;
            b.removeAttribute('aria-busy');
        });
};

// Turbo snapshots the page before navigating; without this reset a
// back/forward restore would bring the buttons back disabled.
document.addEventListener('turbo:before-cache', reEnable);

// On the happy path (PRG redirect) the navigation replaces the page anyway,
// but a failed submit — validation 422, or a network drop on an offline
// kiosk — would otherwise leave the buttons disabled forever. Re-enable
// once the submit settles, and on a fetch-layer error.
document.addEventListener('turbo:submit-end', reEnable);
document.addEventListener('turbo:fetch-request-error', reEnable);
