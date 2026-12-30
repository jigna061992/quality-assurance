/** Adds and removes parameters of an inspection plan. Limits only apply to measured ones. */
export function initInspectionPlanForm(panel) {
    const lines = panel.querySelector('[data-lines]');
    const template = panel.querySelector('template');
    let nextIndex = lines.children.length;

    const update = () => {
        [...lines.children].forEach((line, _, all) => {
            const isMeasured = line.querySelector('[data-type]').value === 'measured';
            line.querySelectorAll('[data-measured-only]').forEach((input) => {
                input.disabled = !isMeasured;
                input.required = isMeasured;
            });
            line.querySelector('[data-remove-line]').disabled = all.length === 1;
        });
    };

    panel.querySelector('[data-add-line]').addEventListener('click', () => {
        lines.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', nextIndex++));
        update();
        lines.lastElementChild.querySelector('input').focus();
    });
    lines.addEventListener('click', ({ target }) => {
        if (target.closest('[data-remove-line]')) {
            target.closest('[data-line]').remove();
            update();
        }
    });
    lines.addEventListener('change', update);
    update();
}
