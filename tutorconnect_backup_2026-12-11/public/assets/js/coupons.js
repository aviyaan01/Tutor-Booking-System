/**
 * Tutor & Admin Coupon Management client script (/tutor/coupons and /admin/coupons).
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', () => {
        const root = document.getElementById('couponsManagerRoot');
        if (!root) return;

        const apiBase = (root.dataset.apiBase || '').replace(/\/$/, '');
        const form = document.getElementById('createCouponForm');
        const typeSelect = document.getElementById('couponTypeSelect');
        const valueInput = document.getElementById('couponValueInput');
        const createBtn = document.getElementById('createCouponBtn');
        const errorBox = document.getElementById('createCouponError');

        if (typeSelect && valueInput) {
            const syncValueLimits = () => {
                if (typeSelect.value === 'percent') {
                    valueInput.max = '100';
                    valueInput.placeholder = '20';
                } else {
                    valueInput.max = '5000';
                    valueInput.placeholder = '250';
                }
            };
            typeSelect.addEventListener('change', syncValueLimits);
            syncValueLimits();
        }

        if (form && createBtn) {
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (errorBox) {
                    errorBox.textContent = '';
                    errorBox.classList.add('d-none');
                }

                const code = (document.getElementById('couponCodeInput')?.value || '').trim().toUpperCase();
                const type = typeSelect?.value || 'percent';
                const value = valueInput?.value || '';
                const courseId = document.getElementById('couponCourseSelect')?.value || '';
                const maxUses = (document.getElementById('couponMaxUsesInput')?.value || '').trim();
                const expiresAt = (document.getElementById('couponExpiresInput')?.value || '').trim();

                window.setButtonLoading?.(createBtn, true, 'Creating...');
                try {
                    const res = await window.apiFetch(apiBase, {
                        method: 'POST',
                        body: JSON.stringify({
                            code,
                            type,
                            value,
                            course_id: courseId === '' ? null : Number(courseId),
                            max_uses: maxUses === '' ? null : Number(maxUses),
                            expires_at: expiresAt === '' ? null : expiresAt,
                        }),
                        suppressErrorToast: true,
                    });
                    window.showToast?.(res?.message || 'Coupon created!', 'success');
                    window.location.reload();
                } catch (err) {
                    if (errorBox) {
                        errorBox.textContent = err?.message || 'Could not create coupon.';
                        errorBox.classList.remove('d-none');
                    }
                } finally {
                    window.setButtonLoading?.(createBtn, false);
                }
            });
        }

        root.addEventListener('click', async (e) => {
            const toggleBtn = e.target.closest('.js-toggle-coupon-btn');
            if (toggleBtn) {
                const id = toggleBtn.getAttribute('data-coupon-id');
                if (!id) return;
                window.setButtonLoading?.(toggleBtn, true, '...');
                try {
                    const res = await window.apiFetch(`${apiBase}/${id}/toggle`, {
                        method: 'POST',
                        body: JSON.stringify({}),
                    });
                    const active = Boolean(res?.data?.active);
                    toggleBtn.setAttribute('data-active', active ? '1' : '0');
                    window.setButtonLoading?.(toggleBtn, false);
                    toggleBtn.textContent = active ? 'Disable' : 'Enable';
                    const row = root.querySelector(`[data-coupon-row="${id}"]`);
                    const statusBadge = row?.querySelector('.js-coupon-status');
                    if (statusBadge && statusBadge.textContent !== 'Expired' && statusBadge.textContent !== 'Limit reached') {
                        statusBadge.textContent = active ? 'Active' : 'Inactive';
                        statusBadge.className = active ? 'badge tc-badge-confirmed js-coupon-status' : 'badge text-bg-secondary js-coupon-status';
                    }
                    window.showToast?.(res?.message || 'Coupon updated.', 'success');
                } catch (_) {
                    window.setButtonLoading?.(toggleBtn, false);
                }
                return;
            }

            const delBtn = e.target.closest('.js-delete-coupon-btn');
            if (delBtn) {
                const id = delBtn.getAttribute('data-coupon-id');
                if (!id) return;
                if (!window.confirm('Delete this coupon permanently?')) return;
                window.setButtonLoading?.(delBtn, true, '');
                try {
                    const res = await window.apiFetch(`${apiBase}/${id}/delete`, {
                        method: 'POST',
                        body: JSON.stringify({}),
                    });
                    const row = root.querySelector(`[data-coupon-row="${id}"]`);
                    row?.remove();
                    const badge = document.getElementById('couponsCountBadge');
                    if (badge) {
                        badge.textContent = String(root.querySelectorAll('[data-coupon-row]').length);
                    }
                    window.showToast?.(res?.message || 'Coupon deleted.', 'success');
                } catch (_) {
                    window.setButtonLoading?.(delBtn, false);
                }
            }
        });
    });
})();
