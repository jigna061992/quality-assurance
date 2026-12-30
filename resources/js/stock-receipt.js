/** Unit, expiry rule and matching requests of the material on the receipt form. The server checks them again. */
export function initReceiptForm(form) {
    const { item_id: item, material_request_id: request, expiry_date: expiry } = form.elements;

    const update = () => {
        const selected = item.selectedOptions[0];
        const tracksExpiry = selected.dataset.tracksExpiry !== undefined;
        form.querySelector('[data-unit-label]').textContent = selected.dataset.unit ?? '';
        expiry.required = tracksExpiry;
        form.querySelector('[data-expiry-hint]').textContent = tracksExpiry ? 'Required for this material.' : 'Required only if the material tracks expiry.';

        [...request.options].forEach((option) => {
            option.hidden = option.disabled = option.value !== '' && item.value !== '' && option.dataset.item !== item.value;
        });

        if (request.selectedOptions[0]?.disabled) {
            request.value = '';
        }
    };

    item.addEventListener('change', update);
    request.addEventListener('change', () => {
        if (request.value !== '') {
            item.value = request.selectedOptions[0].dataset.item;
            update();
        }
    });
    update();
}
