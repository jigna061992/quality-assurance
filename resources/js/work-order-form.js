const DELAY = 300;

/**
 * Planned quantity, and the active BOM, routing and material availability of the selected product.
 * The server works out and checks everything again when the order is saved.
 */
export function initWorkOrderForm(form) {
    const { order_type: type, product_id: product, order_quantity: order, extra_quantity: extra } = form.elements;
    const planned = form.querySelector('[data-planned]');
    const preview = form.querySelector('[data-preview]');
    let timer;
    let latest = 0;

    const number = (value) => (/^\d{1,9}(\.\d{1,6})?$/.test(value.trim()) ? Number(value) : null);

    const plannedQuantity = () => {
        const [quantity, more] = [number(order.value), extra.value.trim() === '' ? 0 : number(extra.value)];

        return quantity === null || more === null || quantity === 0 ? null : Number((quantity + more).toFixed(6));
    };

    const load = async () => {
        const request = ++latest;
        const parameters = new URLSearchParams({ product_id: product.value });
        const quantity = plannedQuantity();

        if (quantity !== null) {
            parameters.set('planned_quantity', quantity);
        }

        let html = '';

        if (product.value !== '') {
            try {
                const response = await fetch(`${form.dataset.previewUrl}?${parameters}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                html = response.ok ? await response.text() : '';
            } catch {
                // Without a connection there is no preview; the form itself keeps working.
            }
        }

        // An older answer must not replace a newer one.
        if (request === latest) {
            preview.innerHTML = html;
        }
    };

    const update = () => {
        planned.textContent = plannedQuantity() ?? '–';
        form.querySelectorAll('[data-customer-field]').forEach((field) => (field.required = type.value === 'customer'));
    };

    form.addEventListener('input', ({ target }) => {
        update();

        if ([product, order, extra].includes(target)) {
            clearTimeout(timer);
            timer = setTimeout(load, DELAY);
        }
    });
    update();
    load();
}
