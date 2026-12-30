/**
 * Fills a routing step from the process catalog: default times, and only the machine
 * groups, types and machines that are compatible with the chosen process.
 */
export function createRoutingSteps(form) {
    const catalog = new Map(
        JSON.parse(form.querySelector('[data-process-catalog]').textContent).map((process) => [String(process.id), process]),
    );
    const label = (record) => `${record.code} – ${record.name}`;
    const parts = (row) => ({
        process: row.querySelector('[data-process-select]'),
        group: row.querySelector('[data-machine-group]'),
        type: row.querySelector('[data-machine-type]'),
        machine: row.querySelector('[data-machine]'),
        batch: row.querySelector('[data-minutes="batch_minutes"]'),
    });

    const fill = (select, placeholder, records, selected) => {
        select.replaceChildren(
            new Option(placeholder, ''),
            ...records.map((record) => new Option(record.label ?? label(record), record.id, false, String(record.id) === String(selected))),
        );
    };

    const fillMachines = (row, { group: groupId, type: typeId, machine: machineId }) => {
        const { process: processSelect, group, type, machine, batch } = parts(row);
        const process = catalog.get(processSelect.value);
        const groups = process?.machine_groups ?? [];

        fill(group, 'Select', groups, groupId || (groups.length === 1 ? groups[0].id : ''));

        const types = (process?.machine_types ?? []).filter((record) => String(record.machine_group_id) === group.value);
        fill(type, 'Any compatible type', types, typeId);

        const machines = types
            .filter((record) => type.value === '' || String(record.id) === type.value)
            .flatMap((record) => record.machines)
            .map((record) => ({
                ...record,
                label: record.availability === 'available' ? label(record) : `${label(record)} (${record.availability})`,
            }));
        fill(machine, machines.length ? 'Any machine' : 'No machines registered', machines, machineId);

        row.querySelector('[data-no-groups]').hidden = !process || groups.length > 0;
        row.querySelector('[data-no-machines]').hidden = group.value === '' || machines.length > 0;

        batch.required = process?.is_batch_process ?? false;
        batch.placeholder = batch.required ? 'Required' : '0';
    };

    const applyDefaults = (row) => {
        const process = catalog.get(parts(row).process.value);

        row.querySelectorAll('[data-minutes]').forEach((input) => {
            const value = process?.[`default_${input.dataset.minutes}`] ?? '';
            input.value = value.includes('.') ? value.replace(/\.?0+$/, '') : value;
        });
        row.querySelector('[data-inspection]').checked = process?.inspection_required ?? false;
        fillMachines(row, {
            group: process?.default_machine_group_id,
            type: process?.default_machine_type_id,
            machine: process?.default_machine_id,
        });
    };

    return {
        applyDefaults,

        /** Make a process that was created on this page available. */
        addProcess(process) {
            catalog.set(String(process.id), process);
        },

        /** Restore the saved or resubmitted choice of a server-rendered row. */
        hydrate(row) {
            const { group, type, machine } = parts(row);
            fillMachines(row, { group: group.dataset.selected, type: type.dataset.selected, machine: machine.dataset.selected });
        },

        handleChange(target) {
            const row = target.closest('[data-step]');

            if (target.matches('[data-process-select]')) {
                applyDefaults(row);
            } else if (target.matches('[data-machine-group]')) {
                fillMachines(row, { group: target.value });
            } else if (target.matches('[data-machine-type]')) {
                fillMachines(row, { group: parts(row).group.value, type: target.value });
            } else if (target.matches('[data-machine]') && target.value !== '') {
                const { process, group } = parts(row);
                const type = catalog.get(process.value).machine_types.find((record) => record.machines.some((machine) => String(machine.id) === target.value));
                fillMachines(row, { group: group.value, type: type.id, machine: target.value });
            }
        },
    };
}
