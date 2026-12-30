/** A product has at most one active BOM, so both selects use the BOM id and stay in step. */
export function initCalculator(form) {
    const product = form.querySelector('[data-calculator-product]');
    const bom = form.querySelector('[data-calculator-bom]');

    product.addEventListener('change', () => {
        bom.value = product.value;
    });
    bom.addEventListener('change', () => {
        product.value = bom.value;
    });
}
