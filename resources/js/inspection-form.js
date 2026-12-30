const MAX_PHOTO_BYTES = 1_000_000;
const MAX_PHOTO_SIDE = 1600;
const BADGE = 'rounded-full px-2.5 py-0.5 text-xs font-medium';
const OUTCOMES = {
    pass: ['Pass', 'bg-success/10 text-success'],
    fail: ['Fail', 'bg-danger/10 text-danger'],
    open: ['Not checked', 'bg-slate-100 text-muted'],
};

/** Phone photos are often larger than the server accepts; keep them readable but small. */
async function shrink(file) {
    const image = await createImageBitmap(file);
    const scale = Math.min(1, MAX_PHOTO_SIDE / Math.max(image.width, image.height));
    const canvas = document.createElement('canvas');
    [canvas.width, canvas.height] = [Math.round(image.width * scale), Math.round(image.height * scale)];
    canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));

    return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
}

/** Shows pass or fail and the total while typing. The server works out both again. */
export function initInspectionForm(form) {
    const checks = [...form.querySelectorAll('[data-check]')];
    const quantities = [...form.querySelectorAll('[data-quantity]')];
    const total = form.querySelector('[data-total]');

    const outcome = (check) => {
        const values = [...check.querySelectorAll('[data-sample]')].map((input) => input.value.trim());
        const { type, minimum, maximum } = check.dataset;
        const passes = (value) =>
            type === 'measured' ? Number(value) >= Number(minimum) && Number(value) <= Number(maximum) : value === '1';
        const filled = values.filter((value) => value !== '' && !Number.isNaN(Number(value)));

        if (filled.some((value) => !passes(value))) {
            return 'fail';
        }

        return filled.length === values.length ? 'pass' : 'open';
    };

    const update = () => {
        const outcomes = checks.map((check) => {
            const result = outcome(check);
            const badge = check.querySelector('[data-outcome]');
            [badge.textContent, badge.className] = [OUTCOMES[result][0], `${BADGE} ${OUTCOMES[result][1]}`];

            return result;
        });
        const sum = Number(quantities.reduce((sum, input) => sum + (Number(input.value) || 0), 0).toFixed(6));
        const isEntered = quantities.some((input) => input.value.trim() !== '');
        const isRight = sum === Number(form.dataset.expected);
        total.textContent = isEntered ? `Now: ${sum}${isRight ? '. Correct.' : '.'}` : '';
        total.classList.toggle('text-success', isRight);
        total.classList.toggle('text-danger', !isRight);
        form.querySelector('[data-approval-hint]').hidden = !(outcomes.includes('fail') && Number(form.elements.accepted_quantity.value) > 0);
    };

    form.addEventListener('input', update);
    form.querySelector('[data-photo]').addEventListener('change', async ({ target }) => {
        const [file] = target.files;

        if (!file || file.size <= MAX_PHOTO_BYTES) {
            return;
        }

        const submit = form.querySelector('button:not([type="button"])');
        submit.disabled = true;

        try {
            const files = new DataTransfer();
            files.items.add(await shrink(file));
            target.files = files.files;
        } catch {
            // Not a readable image: the server explains what it accepts.
        } finally {
            submit.disabled = false;
        }
    });
    update();
}
