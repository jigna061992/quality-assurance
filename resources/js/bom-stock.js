import { createRecordDialog } from './record-dialog';

const DELAY = 300;
const COLOURS = {
    sufficient: ['bg-success/10', 'text-success'],
    low: ['bg-warning/10', 'text-warning'],
    quality_hold: ['bg-warning/10', 'text-warning'],
    no_stock: ['bg-danger/10', 'text-danger'],
    expired: ['bg-danger/10', 'text-danger'],
};

/**
 * Stock information below each material line. The server compares the lines with usable stock.
 * It only informs: a BOM can always be saved with a shortage.
 */
export function initBomStock(form) {
    const planned = form.querySelector('[data-planned-quantity]');

    if (!planned) {
        return;
    }

    const rows = () => [...form.querySelectorAll('[data-rows="material"] [data-row]')];
    const itemId = (row) => row.querySelector('[data-material-select]').value;
    const amount = (input) => (/^\d{1,12}(\.\d{1,6})?$/.test(input.value.trim()) && Number(input.value) > 0 ? input.value.trim() : null);
    const levels = new Map();
    let timer;
    let latest = 0;

    const draw = () => {
        rows().forEach((row) => {
            const panel = row.querySelector('[data-stock-panel]');
            const stock = levels.get(itemId(row));
            panel.hidden = !stock;

            if (!stock) {
                return;
            }

            panel.querySelectorAll('[data-stock]').forEach((cell) => {
                const value = stock[cell.dataset.stock];
                cell.textContent = value === null ? '–' : `${value} ${stock.unit}`;
            });
            const status = panel.querySelector('[data-stock-status]');
            status.classList.remove(...Object.values(COLOURS).flat());
            status.classList.add(...COLOURS[stock.status]);
            status.textContent = stock.status_label;
            panel.querySelector('[data-stock-message]').textContent = stock.message ?? '';
            panel.querySelector('[data-request-material]')?.toggleAttribute('hidden', stock.status === 'sufficient');
        });
    };

    const check = async () => {
        const request = ++latest;
        const lines = rows()
            .filter((row) => /^\d+$/.test(itemId(row)))
            .map((row) => {
                const wastage = row.querySelector('[name$="[wastage_percent]"]').value.trim();

                return {
                    item_id: itemId(row),
                    quantity: amount(row.querySelector('[name$="[quantity]"]')),
                    unit: row.querySelector('[data-unit-select]').value,
                    wastage_percent: /^\d{1,3}(\.\d{1,4})?$/.test(wastage) ? wastage : null,
                };
            });

        let result = {};

        if (lines.length) {
            try {
                const response = await fetch(form.dataset.stockUrl, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
                    body: JSON.stringify({ base_quantity: amount(form.elements.base_quantity), planned_quantity: amount(planned), lines }),
                });
                result = response.ok ? (await response.json()).data : {};
            } catch {
                // Without a connection the panels stay hidden; the form itself keeps working.
            }
        }

        // An older answer must not replace a newer one.
        if (request === latest) {
            levels.clear();
            Object.entries(result).forEach(([id, stock]) => levels.set(id, stock));
            draw();
        }
    };

    const schedule = () => {
        clearTimeout(timer);
        timer = setTimeout(check, DELAY);
    };

    const isRelevant = (target) => target === planned || target.name === 'base_quantity' || target.closest('[data-rows="material"]') !== null;
    form.addEventListener('input', ({ target }) => isRelevant(target) && schedule());
    form.addEventListener('change', ({ target }) => {
        if (isRelevant(target)) {
            draw();
            schedule();
        }
    });
    form.addEventListener('click', ({ target }) => target.closest('[data-remove-row]') && schedule());

    const element = document.querySelector('[data-request-modal]');

    if (element) {
        const message = form.querySelector('[data-material-saved]');
        const dialog = createRecordDialog(element, {
            noun: 'material request',
            onSaved: ({ number }) => {
                message.textContent = `${number} was sent to the store. Stock changes only when the material is received.`;
            },
        });

        form.addEventListener('click', ({ target }) => {
            if (!target.closest('[data-request-material]')) {
                return;
            }

            const id = itemId(target.closest('[data-row]'));
            const stock = levels.get(id);
            dialog.open('required_quantity');
            dialog.form.elements.item_id.value = id;
            dialog.form.elements.required_quantity.value = stock.required ?? '';
            element.querySelector('[data-request="item"]').textContent = stock.item;
            element.querySelector('[data-request="usable"]').textContent = `${stock.usable} ${stock.unit}`;
            element.querySelector('[data-request="shortage"]').textContent = stock.shortage === null ? '–' : `${stock.shortage} ${stock.unit}`;
        });
    }

    check();
}
