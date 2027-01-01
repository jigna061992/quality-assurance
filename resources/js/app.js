import { initBomForm } from './bom-form';
import { initCalculator } from './calculator';
import { initDashboardShell } from './dashboard-shell';
import { initInspectionForm } from './inspection-form';
import { initInspectionPlanForm } from './inspection-plan-form';
import { initScheduleBoard } from './schedule-board';
import { initOutwardForm } from './stock-outward';
import { initReceiptForm } from './stock-receipt';
import { initWorkOrderForm } from './work-order-form';

document.querySelectorAll('[data-bom-form]').forEach(initBomForm);
document.querySelectorAll('[data-calculator]').forEach(initCalculator);
document.querySelectorAll('[data-receipt-form]').forEach(initReceiptForm);
document.querySelectorAll('[data-outward-form]').forEach(initOutwardForm);
document.querySelectorAll('[data-submit-on-change]').forEach((select) => select.addEventListener('change', () => select.value && select.form.requestSubmit()));
document.querySelectorAll('[data-work-order-form]').forEach(initWorkOrderForm);
document.querySelectorAll('[data-inspection-form]').forEach(initInspectionForm);
document.querySelectorAll('[data-plan-lines]').forEach(initInspectionPlanForm);
document.querySelectorAll('[data-schedule]').forEach(initScheduleBoard);
document.querySelectorAll('#sidebar').forEach(initDashboardShell);
document.querySelectorAll('[data-print]').forEach((button) => button.addEventListener('click', () => window.print()));

document.addEventListener('submit', (event) => {
    const message = event.target.dataset.confirm;

    if (message && !window.confirm(message)) {
        event.preventDefault();
    }

    const button = event.submitter;

    if (event.defaultPrevented || !button) {
        return;
    }

    // Show progress and block a second click while the server responds.
    button.setAttribute('aria-busy', 'true');
    setTimeout(() => (button.disabled = true));
});

// The browser's back button can restore a page with its submitted button still busy.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        document.querySelectorAll('button[aria-busy]').forEach((button) => {
            button.removeAttribute('aria-busy');
            button.disabled = false;
        });
    }
});

// Shop floor times start at the current time of the device.
document.querySelectorAll('[data-local-now]').forEach((input) => {
    if (input.value === '') {
        const now = new Date();
        input.value = new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    }
});

// A new machine starts with the default availability of its type.
document.querySelector('[data-machine-type-defaults]')?.addEventListener('change', (event) => {
    const { availability } = event.target.selectedOptions[0].dataset;

    if (availability) {
        event.target.form.elements.availability.value = availability;
    }
});

document.querySelectorAll('[data-password-toggle]').forEach((button) => button.addEventListener('click', () => {
    const input = document.getElementById(button.dataset.passwordToggle);
    const isShown = input.type === 'text';
    input.type = isShown ? 'password' : 'text';
    button.textContent = isShown ? 'Show' : 'Hide';
    button.setAttribute('aria-pressed', String(!isShown));
}));

// Show the module access of the role that is selected.
document.querySelector('[data-role-select]')?.addEventListener('change', (event) => {
    document.querySelectorAll('[data-role-access]').forEach((panel) => {
        panel.hidden = panel.dataset.roleAccess !== event.target.value;
    });
});
