/**
 * Dialog with a form that is sent in the background. The server validates everything; its
 * messages are shown at the fields. onSaved receives the "data" of the response.
 */
export function createRecordDialog(dialog, { noun, onSaved }) {
    const form = dialog.querySelector('form');
    const saveButton = form.querySelector('button:not([type="button"])');
    const generalError = form.querySelector('[data-modal-error]');
    let isSaving = false;

    const setError = (name, message) => {
        const error = form.querySelector(`[data-error-for="${name}"]`);

        if (!error) {
            generalError.textContent = message || generalError.textContent;

            return;
        }

        const control = form.elements[name];
        error.textContent = message;

        if (message) {
            control.setAttribute('aria-invalid', 'true');
            control.setAttribute('aria-describedby', error.id);
        } else {
            control.removeAttribute('aria-invalid');
            control.removeAttribute('aria-describedby');
        }
    };

    const clearErrors = () => {
        generalError.textContent = '';
        form.querySelectorAll('[data-error-for]').forEach((error) => setError(error.dataset.errorFor, ''));
    };

    const save = async () => {
        clearErrors();
        isSaving = true;
        saveButton.disabled = true;
        saveButton.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });

            if (response.status === 422) {
                const { errors } = await response.json();
                Object.entries(errors).forEach(([name, [message]]) => setError(name, message));
                form.querySelector('[aria-invalid="true"]')?.focus();
            } else if (response.ok) {
                const { data } = await response.json();
                dialog.close();
                onSaved(data);
            } else {
                generalError.textContent =
                    {
                        401: 'You are signed out. Sign in again in another tab, then reload this page.',
                        403: `You are not allowed to create a ${noun}.`,
                        419: 'This page has expired. Reload it and try again.',
                    }[response.status] ?? `The ${noun} could not be saved. Try again.`;
            }
        } catch {
            generalError.textContent = 'The server could not be reached. Check your connection and try again.';
        } finally {
            isSaving = false;
            saveButton.disabled = false;
            saveButton.removeAttribute('aria-busy');
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();

        if (!isSaving) {
            save();
        }
    });
    form.addEventListener('input', ({ target }) => target.name && form.querySelector(`[data-error-for="${target.name}"]`) && setError(target.name, ''));
    form.querySelectorAll('[data-modal-close]').forEach((button) => button.addEventListener('click', () => isSaving || dialog.close()));
    dialog.addEventListener('cancel', (event) => isSaving && event.preventDefault());

    return {
        form,

        open(firstField) {
            form.reset();
            clearErrors();
            dialog.showModal();
            form.elements[firstField].focus();
        },
    };
}
