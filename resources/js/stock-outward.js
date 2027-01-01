/** Unit and open quantity of the material on the Stock Outward form. The server checks them again. */
export function initOutwardForm(form) {
    const { item_id: item, requested_quantity: requested } = form.elements;

    const showUnit = () => form.querySelectorAll('[data-unit-label]').forEach((label) => {
        label.textContent = item.selectedOptions[0].dataset.unit ?? '';
    });

    item.addEventListener('change', () => {
        requested.value = item.selectedOptions[0].dataset.remaining ?? '';
        showUnit();
    });

    if (requested.value === '') {
        requested.value = item.selectedOptions[0].dataset.remaining ?? '';
    }

    showUnit();
}
