/**
 * Tutor Monthly Plans page controller (/tutor/plans):
 * - Computes live "= ৳X per class" helper under each monthly price input
 * - Client-side validation (at least one active plan, 500..50000 BDT, valid trial price if enabled)
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', () => {
        const form = document.getElementById('tutorPlansForm');
        if (!form) return;

        const currSym = document.querySelector('meta[name="currency-symbol"]')?.getAttribute('content') || '৳';
        const errorBox = document.getElementById('plansClientError');
        const trialToggle = document.getElementById('trial_active');
        const trialPriceInput = document.getElementById('trial_price');
        const trialPriceWrap = document.getElementById('trialPriceWrap');

        function formatPerClass(price, classesCount) {
            const num = parseFloat(String(price || ''));
            if (!Number.isFinite(num) || num <= 0 || !classesCount) {
                return '= — per class';
            }
            const per = Math.round((num / classesCount) * 100) / 100;
            const formatted = Number.isInteger(per)
                ? per.toLocaleString(undefined)
                : per.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            return `= ${currSym}${formatted} per class`;
        }

        document.querySelectorAll('.js-plan-price-input').forEach((input) => {
            const cpm = parseInt(input.dataset.planClasses || '12', 10);
            const helper = document.getElementById(`perClassHelper${cpm}`);
            const sync = () => {
                if (helper) {
                    helper.textContent = formatPerClass(input.value, cpm);
                }
                input.classList.remove('is-invalid');
            };
            input.addEventListener('input', sync);
            sync();
        });

        function syncTrialVisibility() {
            if (!trialToggle || !trialPriceWrap) return;
            const enabled = trialToggle.checked;
            trialPriceWrap.classList.toggle('opacity-50', !enabled);
            if (trialPriceInput && !trialToggle.disabled) {
                trialPriceInput.readOnly = !enabled;
            }
        }
        trialToggle?.addEventListener('change', syncTrialVisibility);
        syncTrialVisibility();

        form.addEventListener('submit', (e) => {
            if (errorBox) {
                errorBox.textContent = '';
                errorBox.classList.add('d-none');
            }

            let activeCount = 0;
            let firstError = '';

            [12, 15].forEach((cpm) => {
                const toggle = document.getElementById(`plan_${cpm}_active`);
                const priceInput = document.getElementById(`plan_${cpm}_price`);
                const isOn = Boolean(toggle?.checked);
                const rawVal = (priceInput?.value || '').trim();

                if (isOn) activeCount++;

                if (isOn && rawVal === '') {
                    priceInput?.classList.add('is-invalid');
                    if (!firstError) firstError = `Please enter a monthly price for the ${cpm}-class plan.`;
                } else if (rawVal !== '') {
                    const num = Number(rawVal);
                    if (!Number.isFinite(num) || num < 500 || num > 50000) {
                        priceInput?.classList.add('is-invalid');
                        if (!firstError) firstError = `${cpm}-class monthly price must be between ${currSym}500 and ${currSym}50,000.`;
                    }
                }
            });

            if (activeCount < 1 && !firstError) {
                firstError = 'At least one monthly plan (12 or 15 classes/month) must be enabled.';
            }

            if (trialToggle?.checked && trialPriceInput) {
                const tVal = Number((trialPriceInput.value || '').trim());
                const minT = Number(trialPriceInput.min || 100);
                const maxT = Number(trialPriceInput.max || 20000);
                if (!Number.isFinite(tVal) || tVal < minT || tVal > maxT) {
                    trialPriceInput.classList.add('is-invalid');
                    if (!firstError) firstError = `Trial price must be between ${currSym}${minT} and ${currSym}${maxT}.`;
                }
            }

            if (firstError) {
                e.preventDefault();
                if (errorBox) {
                    errorBox.textContent = firstError;
                    errorBox.classList.remove('d-none');
                }
                form.querySelector('.is-invalid')?.focus();
            }
        });
    });
})();
