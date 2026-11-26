document.addEventListener('DOMContentLoaded', () => {
    const CART_KEY = 'grocery_cart_v1';

    const getCart = () => {
        try {
            const parsed = JSON.parse(localStorage.getItem(CART_KEY));
            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    };

    const saveCart = (cart) => {
        localStorage.setItem(CART_KEY, JSON.stringify(cart));
        renderCart();
    };

    const flashButtonLabel = (btn, text = 'Added!') => {
        if (!btn) return;
        if (!btn.dataset.origLabel) {
            btn.dataset.origLabel = btn.textContent.trim();
        }
        btn.textContent = text;
        clearTimeout(btn._resetTimer);
        btn._resetTimer = setTimeout(() => {
            btn.textContent = btn.dataset.origLabel;
        }, 900);
    };

    // Cart add/remove actions
    document.addEventListener('click', (e) => {
        const addBtn = e.target.closest('[data-add-cart]');
        if (addBtn) {
            const id = parseInt(addBtn.dataset.id, 10);
            const stock = parseInt(addBtn.dataset.stock, 10);
            const price = parseFloat(addBtn.dataset.price);
            if (!Number.isInteger(id) || id <= 0 || !Number.isInteger(stock) || stock <= 0 || !Number.isFinite(price)) {
                return;
            }

            const cart = getCart();
            const existing = cart.find((item) => item.product_id === id);

            if (existing) {
                existing.stock = stock;
                existing.price = price;
                if (existing.quantity < stock) {
                    existing.quantity += 1;
                }
            } else {
                cart.push({
                    product_id: id,
                    name: addBtn.dataset.name || 'Item',
                    price,
                    unit: addBtn.dataset.unit || 'unit',
                    stock,
                    quantity: 1,
                });
            }
            saveCart(cart);
            flashButtonLabel(addBtn, 'Added!');
            return;
        }

        const removeBtn = e.target.closest('[data-remove-cart]');
        if (removeBtn) {
            const id = parseInt(removeBtn.dataset.removeCart, 10);
            saveCart(getCart().filter((item) => item.product_id !== id));
        }
    });

    // Update cart item quantity
    document.addEventListener('change', (e) => {
        const qtyInput = e.target.closest('[data-cart-qty]');
        if (!qtyInput) return;

        const id = parseInt(qtyInput.dataset.cartQty, 10);
        const cart = getCart();
        const item = cart.find((i) => i.product_id === id);
        if (!item) return;

        const maxStock = Math.max(1, parseInt(item.stock, 10) || 1);
        const parsedQty = parseInt(qtyInput.value, 10);
        const qty = Math.max(1, Math.min(maxStock, Number.isFinite(parsedQty) ? parsedQty : 1));
        item.quantity = qty;
        saveCart(cart);
    });

    function renderCart() {
        const countEl = document.getElementById('cart-count');
        const listEl = document.getElementById('cart-items');
        const totalEl = document.getElementById('cart-total');
        const inputEl = document.getElementById('cart-payload');
        const cart = getCart();

        if (countEl) {
            countEl.textContent = cart.reduce((sum, i) => sum + (parseInt(i.quantity, 10) || 0), 0);
        }

        if (listEl) {
            if (cart.length === 0) {
                listEl.innerHTML = '<p class="muted">Your cart is empty.</p>';
            } else {
                listEl.innerHTML = cart.map((item) => {
                    const price = parseFloat(item.price) || 0;
                    const qty = parseInt(item.quantity, 10) || 1;
                    const max = Math.max(1, parseInt(item.stock, 10) || 1);
                    return `
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:0.75rem;padding:0.55rem 0;border-bottom:1px solid var(--border, #e2e8f0);">
                            <div>
                                <strong>${escapeHtml(item.name)}</strong><br>
                                <small class="muted">${price.toFixed(2)} / ${escapeHtml(item.unit)}</small>
                            </div>
                            <div style="display:flex;gap:0.4rem;align-items:center;">
                                <input type="number" class="form-control" style="width:72px;" min="1" max="${max}"
                                       value="${qty}" data-cart-qty="${item.product_id}" aria-label="Quantity for ${escapeHtml(item.name)}">
                                <button type="button" class="btn btn-danger btn-sm" data-remove-cart="${item.product_id}" aria-label="Remove ${escapeHtml(item.name)}">&times;</button>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        const total = cart.reduce((sum, i) => sum + (parseFloat(i.price) || 0) * (parseInt(i.quantity, 10) || 0), 0);
        if (totalEl) totalEl.textContent = total.toFixed(2);
        if (inputEl) inputEl.value = JSON.stringify(cart);
    }

    // Live Product Search & Category Filter
    const searchInput = document.getElementById('product-search');
    const categorySelect = document.getElementById('product-category');
    const productGrid = document.getElementById('product-grid');
    let noMatchEl = document.getElementById('product-no-match');

    if (productGrid && !noMatchEl) {
        noMatchEl = document.createElement('div');
        noMatchEl.id = 'product-no-match';
        noMatchEl.className = 'card muted';
        noMatchEl.style.display = 'none';
        noMatchEl.textContent = 'No products match your search or category filter.';
        productGrid.insertAdjacentElement('afterend', noMatchEl);
    }

    const filterProducts = () => {
        const term = (searchInput?.value || '').toLowerCase().trim();
        const cat = (categorySelect?.value || '').toLowerCase().trim();
        let visibleCount = 0;

        document.querySelectorAll('[data-product-card]').forEach((card) => {
            const name = (card.dataset.name || '').toLowerCase();
            const cardCat = (card.dataset.category || '').toLowerCase();
            const matches = (!term || name.includes(term)) && (!cat || cardCat === cat);
            card.style.display = matches ? '' : 'none';
            if (matches) visibleCount += 1;
        });

        if (noMatchEl) {
            noMatchEl.style.display = visibleCount === 0 ? '' : 'none';
        }
    };

    searchInput?.addEventListener('input', filterProducts);
    categorySelect?.addEventListener('change', filterProducts);

    // Confirm destructive actions & prevent empty checkout
    document.addEventListener('submit', (e) => {
        const form = e.target.closest('form[data-confirm]');
        if (form && !window.confirm(form.dataset.confirm)) {
            e.preventDefault();
            return;
        }
        if (e.target.id === 'checkout-form') {
            const cart = getCart();
            if (cart.length === 0) {
                e.preventDefault();
                window.alert('Your cart is empty.');
            }
        }
    });

    // Left Sidebar Navigation Modal
    const openSidebarBtn = document.getElementById('open-sidebar-btn');
    const closeSidebarBtn = document.getElementById('close-sidebar-btn');
    const sidebarModal = document.getElementById('left-sidebar-modal');
    const sidebarBackdrop = document.getElementById('sidebar-backdrop');

    if (openSidebarBtn && closeSidebarBtn && sidebarModal && sidebarBackdrop) {
        const setSidebarOpen = (open) => {
            sidebarModal.classList.toggle('is-open', open);
            sidebarBackdrop.classList.toggle('is-open', open);
            sidebarModal.setAttribute('aria-hidden', open ? 'false' : 'true');
            sidebarBackdrop.setAttribute('aria-hidden', open ? 'false' : 'true');
            openSidebarBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                closeSidebarBtn.focus();
            } else {
                openSidebarBtn.focus();
            }
        };

        openSidebarBtn.addEventListener('click', () => setSidebarOpen(true));
        closeSidebarBtn.addEventListener('click', () => setSidebarOpen(false));
        sidebarBackdrop.addEventListener('click', () => setSidebarOpen(false));

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && sidebarModal.classList.contains('is-open')) {
                setSidebarOpen(false);
            }
        });
    }

    // Clear cart after successful order flag
    if (document.body.dataset.clearCart === '1') {
        localStorage.removeItem(CART_KEY);
    }

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, (m) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        }[m]));
    }

    renderCart();
});