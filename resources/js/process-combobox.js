/**
 * Searchable process dropdown (WAI-ARIA combobox). Calls onSubmit when Enter confirms a chosen
 * process, and onNew with the search text when "Add New Process" is chosen.
 */
export function createProcessCombobox(root, { onSubmit, onNew }) {
    const input = root.querySelector('[role="combobox"]');
    const list = root.querySelector('[role="listbox"]');
    const options = [...list.querySelectorAll('[role="option"][data-value]')];
    const newProcess = list.querySelector('[data-new-process]');
    const noMatch = list.querySelector('[data-no-match]');
    const matches = () => options.filter((option) => !option.hidden);
    const visible = () => [...matches(), ...(newProcess ? [newProcess] : [])];
    let active = null;
    let chosen = null;

    const highlight = (option) => {
        active?.setAttribute('aria-selected', 'false');
        active = option ?? null;
        active?.setAttribute('aria-selected', 'true');
        active?.scrollIntoView({ block: 'nearest' });
        active ? input.setAttribute('aria-activedescendant', active.id) : input.removeAttribute('aria-activedescendant');
    };

    const toggle = (isOpen) => {
        list.hidden = !isOpen;
        input.setAttribute('aria-expanded', String(isOpen));

        if (!isOpen) {
            highlight(null);
        }
    };

    const filter = (text) => {
        const words = text.toLowerCase().split(/\s+/).filter(Boolean);

        options.forEach((option) => {
            option.hidden = !words.every((word) => option.dataset.label.toLowerCase().includes(word));
        });
        noMatch.hidden = matches().length > 0;
    };

    const choose = (option) => {
        if (option === newProcess) {
            const searched = chosen ? '' : input.value.trim();
            toggle(false);
            onNew(searched);

            return;
        }

        chosen = option;
        input.value = option.dataset.label;
        toggle(false);
    };

    const openAll = () => {
        if (list.hidden) {
            filter(chosen ? '' : input.value);
            toggle(true);
            highlight(chosen);
        }
    };

    input.addEventListener('input', () => {
        chosen = null;
        filter(input.value);
        toggle(true);
        highlight(input.value.trim() === '' ? null : visible()[0]);
    });
    input.addEventListener('click', openAll);
    input.addEventListener('blur', () => toggle(false));
    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();

            if (list.hidden) {
                openAll();
            } else {
                const items = visible();
                const step = event.key === 'ArrowDown' ? 1 : -1;
                const start = active ? items.indexOf(active) : step === 1 ? -1 : 0;
                highlight(items[(start + step + items.length) % items.length]);
            }
        } else if (event.key === 'Enter') {
            // Enter never submits the BOM from here.
            event.preventDefault();

            if (!list.hidden && active) {
                choose(active);
            } else {
                onSubmit();
            }
        } else if (event.key === 'Escape') {
            toggle(false);
        }
    });

    // Keep the focus in the input, so that blur does not close the list before the click arrives.
    list.addEventListener('mousedown', (event) => event.preventDefault());
    list.addEventListener('click', (event) => {
        const option = event.target.closest('[role="option"]');

        if (option) {
            choose(option);
        }
    });

    return {
        input,
        value: () => chosen?.dataset.value ?? '',
        label: () => chosen?.dataset.label ?? '',

        clear() {
            chosen = null;
            input.value = '';
            filter('');
        },

        /** Add a process at its place in the list, which is sorted by code. */
        addOption(option) {
            const next = options.findIndex((other) => other.dataset.label.localeCompare(option.dataset.label) > 0);
            const position = next === -1 ? options.length : next;
            (options[position] ?? noMatch).before(option);
            options.splice(position, 0, option);
        },

        choose,

        /** @param {string[]} processIds Processes that are already in the routing. */
        markAdded(processIds) {
            options.forEach((option) => option.toggleAttribute('data-added', processIds.includes(option.dataset.value)));
        },
    };
}
