import { createRecordDialog } from './record-dialog';

const NEW_MATERIAL = 'new';

/**
 * "+ Add New Material" in the material dropdowns: saves an item in the Item Master and selects it
 * in the line that asked for it. Without permission the dialog and the option are not on the page.
 */
export function initMaterialCreation(bomForm) {
    const element = document.querySelector('[data-material-modal]');

    if (!element) {
        return;
    }

    const savedMessage = bomForm.querySelector('[data-material-saved]');
    let line = null;
    let previousValue = '';

    const addOption = (select, material) => {
        const option = new Option(material.label, material.id);
        option.dataset.unit = material.unit;
        const next = [...select.options].find((other) => other.value !== '' && (other.value === NEW_MATERIAL || other.text.localeCompare(material.label) > 0));
        select.add(option, next ?? null);
    };

    const useMaterial = (material) => {
        if (material.status !== 'active' || material.type !== 'material') {
            const reason = material.status === 'active' ? document.querySelector('[data-material-modal]').dataset.needsBom : document.querySelector('[data-material-modal]').dataset.inactive;
            savedMessage.textContent = `${material.label} was saved in the Item Master. ${reason}`;

            return;
        }

        const template = bomForm.querySelector('[data-template="material"]').content;
        [template, bomForm].forEach((parent) => parent.querySelectorAll('[data-material-select]').forEach((select) => addOption(select, material)));

        line.value = material.id;
        // The BOM form fills in the unit, as for any other material.
        line.dispatchEvent(new Event('change', { bubbles: true }));
        savedMessage.textContent = `${material.label} was saved in the Item Master and selected. Enter its quantity, then save the BOM.`;
        line.closest('[data-row]').querySelector('[name$="[quantity]"]').focus();
    };

    const dialog = createRecordDialog(element, { noun: 'material', onSaved: useMaterial });

    // "Add New Material" is an action, not a value: the line keeps its material until a new one is saved.
    bomForm.addEventListener('focusin', ({ target }) => {
        if (target.matches('[data-material-select]')) {
            previousValue = target.value;
        }
    });
    bomForm.addEventListener('change', ({ target }) => {
        if (!target.matches('[data-material-select]')) {
            return;
        }

        if (target.value === NEW_MATERIAL) {
            line = target;
            line.value = previousValue;
            savedMessage.textContent = '';
            dialog.open('name');
        } else {
            previousValue = target.value;
        }
    });
}
