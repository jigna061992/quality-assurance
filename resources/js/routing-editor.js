import { createProcessCombobox } from './process-combobox';
import { createProcessModal } from './process-modal';
import { createRoutingSteps } from './routing-steps';

const STEP_INTERVAL = 10;

/**
 * Routing steps of a BOM: process search, operations table and the details of one step.
 *
 * Every step is a (mostly hidden) block of form fields; the table only displays those fields.
 * All rules are enforced again on the server.
 */
export function createRoutingEditor(form, { createStep, onChange }) {
    const root = form.querySelector('[data-routing-editor]');
    const container = root.querySelector('[data-rows="step"]');
    const details = root.querySelector('[data-operation-details]');
    const table = root.querySelector('[data-operations]');
    const emptyRow = table.firstElementChild;
    const message = root.querySelector('#process-message');
    const savedMessage = root.querySelector('[data-process-saved]');
    const machines = createRoutingSteps(form);

    const steps = () => [...container.querySelectorAll('[data-step]')];
    const numberInput = (step) => step.querySelector('[data-step-number]');
    const processSelect = (step) => step.querySelector('[data-process-select]');
    const controls = (step) => [...step.querySelectorAll('input, select, textarea')];
    const processName = (step) => processSelect(step).selectedOptions[0]?.dataset.name ?? '';
    const title = (step) => `Step ${numberInput(step).value || '?'} – ${processName(step) || processSelect(step).dataset.previousName || 'no process'}`;
    const usesProcess = (processId, except) => steps().some((step) => step !== except && processSelect(step).value === processId);

    const lastProcess = new WeakMap();
    let editing = null;

    const validate = () => {
        const numbers = steps().map((step) => numberInput(step).value);

        steps().forEach((step) => {
            const number = numberInput(step);
            const isRepeated = number.value !== '' && numbers.filter((value) => value === number.value).length > 1;
            number.setCustomValidity(isRepeated ? `Step number ${number.value} is used more than once.` : '');

            step.querySelectorAll('[data-minutes]').forEach((input) => {
                const value = input.value.trim();
                const isValid = value === '' || /^\d{1,8}(\.\d{1,4})?$/.test(value);
                input.setCustomValidity(isValid ? '' : Number(value) < 0 ? 'Time cannot be negative.' : 'Enter minutes as a number with up to 4 decimals.');
            });
        });
    };

    const cellText = (select, fallback) => {
        const isChosen = select.value !== '';

        return { text: isChosen ? select.selectedOptions[0].text : fallback, isMuted: !isChosen };
    };

    const drawRow = (step, position, all) => {
        const row = root.querySelector('[data-template="operation"]').content.firstElementChild.cloneNode(true);
        const group = step.querySelector('[data-machine-group]');
        const machine = step.querySelector('[data-machine]');
        const minutes = (name) => step.querySelector(`[data-minutes="${name}"]`).value.trim() || '0';
        const isInspected = step.querySelector('[data-inspection]').checked;
        const cells = {
            number: { text: numberInput(step).value || '–' },
            process: { text: processSelect(step).value ? processSelect(step).selectedOptions[0].text : processSelect(step).dataset.previousName || 'No process' },
            group: cellText(group, 'Not selected'),
            'group-small': cellText(group, 'No machine group'),
            type: cellText(step.querySelector('[data-machine-type]'), group.value ? 'Any compatible type' : '–'),
            machine: { text: machine.value ? machine.selectedOptions[0].text : '', isMuted: true },
            setup: { text: minutes('setup_minutes') },
            run: { text: minutes('run_minutes_per_piece') },
            batch: { text: Number(minutes('batch_minutes')) > 0 ? `${minutes('batch_minutes')} min per batch` : '', isMuted: true },
            inspection: { text: isInspected ? 'Required' : 'No', isMuted: !isInspected },
            'times-small': { text: `Setup ${minutes('setup_minutes')} min, run ${minutes('run_minutes_per_piece')} min/piece${isInspected ? ', inspection' : ''}`, isMuted: true },
        };

        Object.entries(cells).forEach(([name, { text, isMuted }]) => {
            const cell = row.querySelector(`[data-cell="${name}"]`);
            cell.textContent = text;
            cell.classList.toggle('text-muted', name === 'group-small' || Boolean(isMuted));
        });

        const problem = row.querySelector('[data-cell="problem"]');
        const hasError = step.querySelector('[aria-invalid="true"]') !== null;
        problem.textContent = hasError ? 'Has errors' : 'Incomplete';
        problem.hidden = !hasError && controls(step).every((control) => control.validity.valid);

        row.toggleAttribute('data-editing', step === editing);
        row.querySelectorAll('[data-operation]').forEach((button) => {
            const { operation } = button.dataset;
            button.setAttribute('aria-label', `${button.title}: ${title(step)}`);
            button.disabled = (operation === 'up' && position === 0) || (operation === 'down' && position === all.length - 1);
        });

        return row;
    };

    const drawSummary = (all) => {
        const totals = { steps: all.length };

        ['setup_minutes', 'run_minutes_per_piece', 'batch_minutes'].forEach((name) => {
            const total = all.reduce((minutes, step) => minutes + (Number(step.querySelector(`[data-minutes="${name}"]`).value) || 0), 0);
            totals[name] = Number(total.toFixed(4));
        });
        Object.entries(totals).forEach(([name, total]) => {
            root.querySelector(`[data-total="${name}"]`).textContent = total;
        });
    };

    const refresh = () => {
        const all = steps();

        validate();
        table.replaceChildren(...(all.length ? all.map(drawRow) : [emptyRow]));
        drawSummary(all);
        details.hidden = editing === null;
        all.forEach((step) => {
            step.hidden = step !== editing;
        });

        if (editing) {
            details.querySelector('[data-details-title]').textContent = title(editing);
        }

        combobox.markAdded(all.map((step) => processSelect(step).value));
        onChange();
    };

    const edit = (step, focused) => {
        editing = step;
        refresh();
        details.scrollIntoView({ block: 'nearest' });
        focused?.focus();
    };

    const add = () => {
        const processId = combobox.value();

        if (processId === '') {
            message.textContent = modal ? 'Select a process from the list first, or use Add Process to create your own.' : 'Select a process from the list first.';
            combobox.input.focus();

            return;
        }

        if (usesProcess(processId)) {
            message.textContent = `${combobox.label()} is already in the routing. Edit the existing step instead.`;
            combobox.input.focus();

            return;
        }

        const highest = Math.max(0, ...steps().map((step) => Number(numberInput(step).value)));
        const step = createStep();
        numberInput(step).value = (Math.floor(highest / STEP_INTERVAL) + 1) * STEP_INTERVAL;
        processSelect(step).value = processId;
        lastProcess.set(step, processId);
        machines.applyDefaults(step);
        message.textContent = '';
        combobox.clear();

        // Open the details only if the process defaults leave something to fill in.
        if (controls(step).some((control) => !control.validity.valid)) {
            editing = step;
        }

        refresh();
        combobox.input.focus();
    };

    // A process saved in the dialog becomes a choice everywhere on the page and is added as a step.
    const useNewProcess = (process) => {
        const label = `${process.code} – ${process.name}`;

        if (process.status !== 'active') {
            savedMessage.textContent = `${label} was saved in the Process Master as inactive. Activate it there to use it in a BOM.`;
            combobox.input.focus();

            return;
        }

        const option = root.querySelector('[data-template="process-option"]').content.firstElementChild.cloneNode(true);
        option.id = `process-option-${process.id}`;
        Object.assign(option.dataset, { value: process.id, label });
        option.querySelector('[data-code]').textContent = process.code;
        option.querySelector('[data-name]').textContent = process.name;

        const template = root.querySelector('[data-template="step"]').content;
        [template, ...steps()].forEach((parent) => {
            const choice = new Option(label, process.id);
            choice.dataset.name = process.name;
            parent.querySelector('[data-process-select]').append(choice);
        });

        machines.addProcess(process);
        combobox.addOption(option);
        combobox.choose(option);
        add();

        const step = steps().find((item) => processSelect(item).value === String(process.id));
        savedMessage.textContent = `${label} was saved in the Process Master and added as step ${numberInput(step).value}. Check its details below, then save the BOM.`;
        edit(step, numberInput(step));
    };

    const move = (step, direction) => {
        const neighbour = direction === 'up' ? step.previousElementSibling : step.nextElementSibling;
        [numberInput(step).value, numberInput(neighbour).value] = [numberInput(neighbour).value, numberInput(step).value];
        direction === 'up' ? neighbour.before(step) : neighbour.after(step);
        refresh();

        const buttons = table.rows[steps().indexOf(step)].querySelectorAll('[data-operation]:not(:disabled)');
        ([...buttons].find((button) => button.dataset.operation === direction) ?? buttons[0]).focus();
    };

    const remove = (step) => {
        if (!window.confirm(`Delete ${title(step)}? Materials assigned to it become unassigned.`)) {
            return;
        }

        const isStandardSequence = steps().every((item, position) => Number(numberInput(item).value) === (position + 1) * STEP_INTERVAL);
        editing = editing === step ? null : editing;
        step.remove();

        // Close the gap in 10, 20, 30…; numbers that were chosen by hand stay as they are.
        if (isStandardSequence) {
            steps().forEach((item, position) => {
                numberInput(item).value = (position + 1) * STEP_INTERVAL;
            });
        }

        refresh();
        combobox.input.focus();
    };

    const closeDetails = () => {
        const invalid = controls(editing).find((control) => !control.validity.valid);

        if (invalid) {
            invalid.reportValidity();

            return;
        }

        const position = steps().indexOf(editing);
        editing = null;
        refresh();
        table.rows[position].querySelector('[data-operation="edit"]').focus();
    };

    const changeProcess = (step) => {
        const select = processSelect(step);
        const duplicateMessage = step.querySelector('[data-duplicate-message]');

        if (select.value !== '' && usesProcess(select.value, step)) {
            duplicateMessage.textContent = `${select.selectedOptions[0].text} is already in the routing.`;
            select.value = lastProcess.get(step) ?? '';

            return;
        }

        duplicateMessage.textContent = '';
        lastProcess.set(step, select.value);
        machines.handleChange(select);
    };

    const sortByNumber = () => {
        const sorted = steps().sort((a, b) => Number(numberInput(a).value) - Number(numberInput(b).value));

        if (sorted.some((step, position) => step !== container.children[position])) {
            container.append(...sorted);
        }
    };

    const clearServerError = (control) => {
        if (control.getAttribute('aria-invalid')) {
            control.removeAttribute('aria-invalid');
            control.parentElement.querySelectorAll('p.text-danger:not([role])').forEach((error) => error.remove());
        }
    };

    const combobox = createProcessCombobox(root.querySelector('[data-process-picker]'), { onSubmit: add, onNew: (name) => modal?.open(name) });
    const modal = createProcessModal(useNewProcess);

    combobox.input.addEventListener('input', () => {
        message.textContent = '';
        savedMessage.textContent = '';
    });

    root.addEventListener('click', (event) => {
        const button = event.target.closest('button');

        if (button?.hasAttribute('data-add-process')) {
            add();
        } else if (button?.hasAttribute('data-create-process')) {
            message.textContent = '';
            modal.open(combobox.value() === '' ? combobox.input.value.trim() : '');
        } else if (button?.hasAttribute('data-close-details')) {
            closeDetails();
        } else if (button?.dataset.operation) {
            const step = steps()[button.closest('tr').sectionRowIndex];
            const { operation } = button.dataset;

            if (operation === 'edit') {
                edit(step, numberInput(step));
            } else if (operation === 'delete') {
                remove(step);
            } else {
                move(step, operation);
            }
        }
    });

    container.addEventListener('input', (event) => {
        clearServerError(event.target);
        refresh();
    });

    container.addEventListener('change', (event) => {
        const { target } = event;

        if (target.matches('[data-process-select]')) {
            changeProcess(target.closest('[data-step]'));
        } else if (target.matches('[data-machine-group], [data-machine-type], [data-machine]')) {
            machines.handleChange(target);
        } else if (target.matches('[data-step-number]')) {
            // Moving a block in the page drops its focus, for example after pressing Tab.
            const focused = document.activeElement;
            sortByNumber();
            focused.focus();
        }

        refresh();
    });

    // The browser cannot point at a field in a hidden step, so open the first step that blocks saving.
    let isRevealing = false;
    container.addEventListener('invalid', (event) => {
        if (!isRevealing) {
            isRevealing = true;
            editing = event.target.closest('[data-step]');
            refresh();
            setTimeout(() => (isRevealing = false));
        }
    }, true);

    return {
        start() {
            steps().forEach((step) => {
                machines.hydrate(step);
                lastProcess.set(step, processSelect(step).value);
            });
            sortByNumber();
            combobox.clear();
            editing = container.querySelector('[aria-invalid="true"]')?.closest('[data-step]') ?? null;
            refresh();
        },

        /** Steps in routing order, as choices for "Used in step". */
        choices: () => steps()
            .filter((step) => numberInput(step).value !== '')
            .map((step) => ({ step, number: numberInput(step).value, name: processName(step) })),
    };
}
