const SNAP_MINUTES = 15;
const DRAG_THRESHOLD = 5;

/**
 * Schedule board: drag steps onto a machine and time, stretch them, or enter both in a dialog.
 * The script only proposes a time. The server checks every rule and its answer is shown.
 */
export function initScheduleBoard(root) {
    const isEditable = root.dataset.editable === '1';
    const dialog = root.querySelector('[data-job-dialog]');
    const form = dialog.querySelector('form');
    const capacityDialog = root.querySelector('[data-capacity-dialog]');
    const message = root.querySelector('[data-message]');
    let drag = null;
    let suppressClick = false;
    let isSaving = false;
    let openJob = null;
    let pendingChange = null;

    const show = (type, text) => {
        message.dataset.type = type;
        message.querySelector('[data-message-text]').textContent = text;
        message.hidden = false;
    };

    const refresh = async () => {
        const response = await fetch(window.location.href, { headers: { Accept: 'text/html' } });
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const content = root.querySelector('[data-schedule-content]');
        const scrollLeft = content.querySelector('[data-scroller]')?.scrollLeft;
        content.replaceWith(document.adoptNode(page.querySelector('[data-schedule-content]')));

        if (scrollLeft) {
            root.querySelector('[data-scroller]').scrollLeft = scrollLeft;
        }
    };

    /** Sends one change. Returns true when it was saved. */
    const send = async (method, url, body, onError) => {
        if (isSaving) {
            return false;
        }

        isSaving = true;
        message.hidden = true;
        root.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(url, {
                method,
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf },
                body: body && JSON.stringify(body),
            });

            if (response.ok) {
                const { message: text } = await response.json();
                dialog.close();
                show('success', text);
                await refresh();

                return true;
            }

            if (response.status === 422) {
                const { errors } = await response.json();

                if (errors.allow_carry_over) {
                    pendingChange = { url, body };
                    capacityDialog.querySelector('[data-capacity-text]').textContent = errors.allow_carry_over[0];
                    capacityDialog.showModal();
                } else {
                    onError(Object.values(errors).flat().join(' '));
                }
            } else {
                onError(
                    {
                        401: 'You are signed out. Reload the page and sign in again.',
                        403: 'You are not allowed to change the schedule.',
                        404: 'This step no longer exists. Reload the page.',
                        419: 'This page has expired. Reload it and try again.',
                    }[response.status] ?? 'The schedule could not be saved. Try again.',
                );
            }
        } catch {
            onError('The server could not be reached. Check your connection and try again.');
        } finally {
            isSaving = false;
            root.removeAttribute('aria-busy');
        }

        return false;
    };

    const showError = (text) => {
        const error = dialog.open && form.querySelector('[data-job-error]');

        if (error) {
            error.textContent = text;
        } else {
            show('error', text);
        }
    };

    const place = (job, change) => send('PUT', job.url, change, showError);

    /* Dialog */

    const openDialog = (job) => {
        openJob = job;
        form.reset();
        dialog.querySelector('[data-job-title]').textContent = job.title;
        dialog.querySelector('[data-job-details]').replaceChildren(
            ...Object.entries(job.details).map(([label, value]) => {
                const row = document.createElement('div');
                const term = document.createElement('dt');
                const description = document.createElement('dd');
                term.className = 'text-xs text-muted';
                term.textContent = label;
                description.textContent = value;
                row.append(term, description);

                return row;
            }),
        );
        const reason = dialog.querySelector('[data-job-reason]');
        reason.textContent = job.reason ?? '';
        reason.hidden = !job.reason;

        if (isEditable) {
            const canPlace = job.canPlace && job.machineIds.length > 0;
            form.querySelector('[data-job-fields]').hidden = !canPlace;
            form.querySelector('[data-job-save]').hidden = !canPlace;
            form.querySelector('[data-job-remove]').hidden = !job.isScheduled;
            form.querySelector('[data-job-error]').textContent = '';
            form.elements.machine_id.replaceChildren(
                ...[...root.querySelectorAll('[data-lane]')]
                    .filter((lane) => job.machineIds.includes(Number(lane.dataset.lane)))
                    .map((lane) => new Option(lane.dataset.machineLabel, lane.dataset.lane, false, Number(lane.dataset.lane) === job.machineId)),
            );
            form.elements.start_at.value = job.start ?? '';
        }

        dialog.showModal();
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();

        if (!isEditable || !openJob.canPlace) {
            return;
        }

        if (!form.elements.start_at.value) {
            showError('Enter the start.');

            return;
        }

        place(openJob, { machine_id: form.elements.machine_id.value, start_at: form.elements.start_at.value, end_at: form.elements.end_at.value || null });
    });
    form.querySelector('[data-job-remove]')?.addEventListener('click', () => {
        if (window.confirm(`Remove ${openJob.title} from the schedule?`)) {
            send('DELETE', openJob.url, null, showError);
        }
    });
    root.querySelectorAll('[data-dialog-close]').forEach((button) => button.addEventListener('click', () => button.closest('dialog').close()));
    capacityDialog.querySelector('[data-capacity-accept]').addEventListener('click', () => {
        const { url, body } = pendingChange;
        capacityDialog.close();
        send('PUT', url, { ...body, allow_carry_over: true }, showError);
    });
    message.querySelector('[data-message-close]').addEventListener('click', () => (message.hidden = true));

    root.addEventListener('click', (event) => {
        const element = event.target.closest('[data-job]');

        if (element && !suppressClick) {
            openDialog(JSON.parse(element.dataset.job));
        }

        suppressClick = false;
    });

    if (!isEditable) {
        return;
    }

    /* Drag and drop */

    const axis = () => {
        const { firstMinute, pixelsPerMinute, dayWidth, days } = root.querySelector('[data-axis]').dataset;

        return { firstMinute: Number(firstMinute), pixelsPerMinute: Number(pixelsPerMinute), dayWidth: Number(dayWidth), days: JSON.parse(days) };
    };

    /** "2027-01-04T08:15" at a horizontal position of a lane, rounded to a quarter of an hour. */
    const timeAt = (x) => {
        const { firstMinute, pixelsPerMinute, dayWidth, days } = axis();
        const day = Math.min(Math.max(Math.floor(x / dayWidth), 0), days.length - 1);
        const offset = Math.min(Math.max(x - day * dayWidth, 0), dayWidth);
        const minute = Math.round((firstMinute + offset / pixelsPerMinute) / SNAP_MINUTES) * SNAP_MINUTES;

        // Midnight at the end of the axis belongs to the next day.
        if (minute >= 1440) {
            return `${new Date(Date.parse(`${days[day]}T00:00Z`) + 86400000).toISOString().slice(0, 10)}T00:00`;
        }

        return `${days[day]}T${String(Math.floor(minute / 60)).padStart(2, '0')}:${String(minute % 60).padStart(2, '0')}`;
    };

    const laneAt = (x, y) => document.elementsFromPoint(x, y).find((element) => element.matches('[data-lane]'));

    const markLanes = (job) => {
        root.querySelectorAll('[data-lane-row]').forEach((row) => {
            const isSuitable = !job || job.machineIds.includes(Number(row.querySelector('[data-lane]').dataset.lane));
            row.style.opacity = isSuitable ? '' : '0.35';
        });
    };

    const start = () => {
        drag.isMoving = true;

        if (!drag.isResize) {
            drag.ghost = document.createElement('div');
            drag.ghost.className = 'pointer-events-none fixed z-50 max-w-64 rounded-md bg-accent px-2 py-1 text-xs font-medium text-white shadow-lg';
            document.body.append(drag.ghost);
            markLanes(drag.job);
        }

        document.body.style.userSelect = 'none';
    };

    const target = (event) => {
        const lane = drag.isResize ? drag.element.closest('[data-lane]') : laneAt(event.clientX, event.clientY);

        return lane && { lane, time: timeAt(event.clientX - drag.grabOffset - lane.getBoundingClientRect().left) };
    };

    const stop = () => {
        drag?.ghost?.remove();
        markLanes(null);
        document.body.style.userSelect = '';
        drag = null;
    };

    root.addEventListener('pointerdown', (event) => {
        const grip = event.target.closest('[data-grip]');
        const element = grip ? grip.parentElement.querySelector('[data-job]') : event.target.closest('[data-job]');
        suppressClick = false;

        if (!element || element.hasAttribute('data-no-drag') || event.button !== 0 || isSaving || (event.pointerType === 'touch' && !grip)) {
            return;
        }

        const job = JSON.parse(element.dataset.job);

        if (!job.canPlace) {
            return;
        }

        const isOnBoard = element.closest('[data-lane]') !== null;
        const isResize = event.target.closest('[data-resize]') !== null;
        // Dragging the later part of an interrupted job sets the start where that part is dropped.
        const grabOffset = isOnBoard && !isResize ? event.clientX - element.getBoundingClientRect().left : 0;
        drag = { element, job, isResize, grabOffset, x: event.clientX, y: event.clientY, isMoving: false };
        event.preventDefault();
        element.focus({ preventScroll: true });
    });

    window.addEventListener('pointermove', (event) => {
        if (!drag) {
            return;
        }

        if (!drag.isMoving && Math.hypot(event.clientX - drag.x, event.clientY - drag.y) < DRAG_THRESHOLD) {
            return;
        }

        if (!drag.isMoving) {
            start();
        }

        const scroller = root.querySelector('[data-scroller]');
        const { left, right, top, bottom } = scroller.getBoundingClientRect();

        if (event.clientY > top && event.clientY < bottom) {
            scroller.scrollLeft += event.clientX > right - 40 ? 20 : event.clientX < left + 200 && event.clientX > left ? -20 : 0;
        }

        // The list of steps and the machines may not fit on the screen together.
        if (!drag.isResize) {
            window.scrollBy(0, event.clientY > window.innerHeight - 40 ? 20 : event.clientY < 100 ? -20 : 0);
        }

        if (drag.isResize) {
            drag.element.style.width = `${Math.max(event.clientX - drag.element.getBoundingClientRect().left, 6)}px`;

            return;
        }

        const drop = target(event);
        drag.ghost.style.left = `${event.clientX + 12}px`;
        drag.ghost.style.top = `${event.clientY + 12}px`;
        drag.ghost.textContent = drop ? `${drag.job.title}: ${drop.lane.dataset.machineLabel}, ${drop.time.replace('T', ' ')}` : `${drag.job.title}: drop on a machine`;
    });

    window.addEventListener('pointerup', async (event) => {
        if (!drag?.isMoving) {
            drag = null;

            return;
        }

        const { job, isResize, element } = drag;
        const drop = target(event);
        // The click that follows a drag must not open the dialog.
        suppressClick = true;
        setTimeout(() => (suppressClick = false));
        stop();

        if (!drop) {
            return;
        }

        const change = isResize ? { machine_id: job.machineId, start_at: job.start, end_at: drop.time } : { machine_id: Number(drop.lane.dataset.lane), start_at: drop.time };
        const isSaved = await place(job, change);

        if (isResize && !isSaved && element.isConnected) {
            await refresh();
        }
    });

    window.addEventListener('pointercancel', stop);
    window.addEventListener('keydown', (event) => event.key === 'Escape' && drag?.isMoving && stop());
}
