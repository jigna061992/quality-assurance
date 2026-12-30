import { initBomStock } from './bom-stock';
import { initMaterialCreation } from './material-modal';
import { createRoutingEditor } from './routing-editor';

/** Dynamic material and routing rows. All rules are enforced again on the server. */
export function initBomForm(form) {
    let nextIndex = Math.max(
        -1,
        ...[...form.elements].map((element) => Number(element.name?.match(/^\w+\[(\d+)\]/)?.[1] ?? -1)),
    ) + 1;

    // Materials point at a step, not at its number, so renumbering keeps them assigned.
    const assignedStep = new WeakMap();

    const addRow = (type) => {
        const container = form.querySelector(`[data-rows="${type}"]`);
        const html = form.querySelector(`[data-template="${type}"]`).innerHTML.replaceAll('__INDEX__', nextIndex++);
        container.insertAdjacentHTML('beforeend', html);

        return container.lastElementChild;
    };

    const refreshStepSelects = () => {
        form.querySelectorAll('[data-step-select]').forEach((select) => {
            const options = routing.choices().map(({ step, number, name }) => new Option(`${number}. ${name}`, number, false, step === assignedStep.get(select)));

            select.replaceChildren(new Option('Not assigned', ''), ...options);
        });
    };

    const rememberAssignment = (select) => {
        assignedStep.set(select, routing.choices().find(({ number }) => number === select.value)?.step);
    };

    const routing = createRoutingEditor(form, { createStep: () => addRow('step'), onChange: refreshStepSelects });

    form.addEventListener('click', (event) => {
        const button = event.target.closest('button');

        if (button?.dataset.addRow) {
            const row = addRow(button.dataset.addRow);
            refreshStepSelects();
            row.querySelector('select').focus();
        } else if (button?.hasAttribute('data-remove-row')) {
            button.closest('[data-row]').remove();
        }
    });

    form.addEventListener('change', ({ target }) => {
        const selected = target.selectedOptions?.[0];

        if (target.matches('[data-step-select]')) {
            rememberAssignment(target);
        } else if (target.matches('[data-material-select]') && selected.dataset.unit) {
            target.closest('[data-row]').querySelector('[data-unit-select]').value = selected.dataset.unit;
        } else if (target.matches('[data-product-select]') && selected.dataset.unit) {
            form.elements.unit.value = selected.dataset.unit;
            form.elements.version.value = selected.dataset.nextVersion;
        }
    });

    form.querySelectorAll('[data-step-select]').forEach(rememberAssignment);
    routing.start();
    initMaterialCreation(form);
    initBomStock(form);
}
