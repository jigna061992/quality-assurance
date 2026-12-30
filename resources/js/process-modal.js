/**
 * "Add New Process" dialog. The server validates everything; its messages are shown at the fields.
 * Returns null when the user may not create processes, because the dialog is not on the page then.
 */
export function createProcessModal(onCreated) {
    const dialog = document.querySelector('[data-process-modal]');

    if (!dialog) {
        return null;
    }

    const form = dialog.querySelector('form');
    const { machine_group_id: group, default_machine_type_id: type, default_machine_id: machine } = form.elements;
    const saveButton = form.querySelector('button:not([type="button"])');
    const generalError = form.querySelector('[data-modal-error]');
    const machineTypes = JSON.parse(dialog.querySelector('[data-machine-catalog]').textContent);
    let isSaving = false;

    const fill = (select, placeholder, records) => {
        select.replaceChildren(new Option(placeholder, ''), ...records.map((record) => new Option(record.label, record.id)));
    };

    const fillMachines = () => {
        const machines = machineTypes.find((record) => String(record.id) === type.value)?.machines ?? [];
        fill(machine, type.value === '' ? 'Select a machine type first' : machines.length ? 'No default machine' : 'No machines registered', machines);
        machine.disabled = machines.length === 0;
    };

    const fillTypes = () => {
        const types = machineTypes.filter((record) => String(record.machine_group_id) === group.value);
        fill(type, group.value === '' ? 'Select a machine group first' : 'Select', types);
        type.disabled = types.length === 0;

        if (types.length === 1) {
            type.value = types[0].id;
        }

        fillMachines();
    };

    const showConditionalFields = () => {
        form.querySelectorAll('[data-shown-by]').forEach((field) => {
            const isShown = form.querySelector(`[data-shows="${field.dataset.shownBy}"]`).checked;
            field.hidden = !isShown;
            field.querySelector('input, textarea').disabled = !isShown;
        });
    };

    const setError = (name, message) => {
        const error = form.querySelector(`[data-error-for="${name}"]`);
        const control = document.getElementById(`new-process-${name}`);

        if (!error) {
            return false;
        }

        error.textContent = message;

        if (message) {
            control.setAttribute('aria-invalid', 'true');
            control.setAttribute('aria-describedby', error.id);
        } else {
            control.removeAttribute('aria-invalid');
            control.removeAttribute('aria-describedby');
        }

        return true;
    };

    const clearErrors = () => {
        generalError.textContent = '';
        form.querySelectorAll('[data-error-for]').forEach((error) => setError(error.dataset.errorFor, ''));
    };

    const showErrors = (errors) => {
        const others = Object.entries(errors).filter(([name, [message]]) => !setError(name, message)).map(([, [message]]) => message);
        generalError.textContent = others.join(' ');
        (form.querySelector('[aria-invalid="true"]') ?? generalError).scrollIntoView({ block: 'nearest' });
        form.querySelector('[aria-invalid="true"]')?.focus();
    };

    const setSaving = (saving) => {
        isSaving = saving;
        saveButton.disabled = saving;
        saveButton.setAttribute('aria-busy', String(saving));
    };

    const failureMessage = (status) =>
        ({
            401: 'You are signed out. Sign in again in another tab, then reload this page.',
            403: 'You are not allowed to create processes.',
            419: 'This page has expired. Reload it and try again.',
        })[status] ?? 'The process could not be saved. Try again.';

    const save = async () => {
        clearErrors();
        setSaving(true);

        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });

            if (response.status === 422) {
                showErrors((await response.json()).errors);
            } else if (response.ok) {
                const { data } = await response.json();
                dialog.close();
                onCreated(data);
            } else {
                generalError.textContent = failureMessage(response.status);
            }
        } catch {
            generalError.textContent = 'The server could not be reached. Check your connection and try again.';
        } finally {
            setSaving(false);
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();

        if (!isSaving) {
            save();
        }
    });
    form.addEventListener('input', ({ target }) => setError(target.name, ''));
    form.addEventListener('change', ({ target }) => {
        if (target === group) {
            fillTypes();
            setError(type.name, '');
            setError(machine.name, '');
        } else if (target === type) {
            fillMachines();
            setError(machine.name, '');
        }

        showConditionalFields();
    });
    form.querySelectorAll('[data-modal-close]').forEach((button) => button.addEventListener('click', () => isSaving || dialog.close()));
    dialog.addEventListener('cancel', (event) => isSaving && event.preventDefault());

    return {
        open(name) {
            form.reset();
            clearErrors();
            fillTypes();
            showConditionalFields();
            form.elements.name.value = name;
            dialog.showModal();
            (name ? form.elements.code : form.elements.name).focus({ preventScroll: true });
            generalError.parentElement.scrollTop = 0;
        },
    };
}
