const posPage = document.querySelector('[data-pos-root]');
const cartKey = document.querySelector('[data-checkout-form]')?.dataset.cartKey
    || (posPage ? 'snap-pos-cart' : 'snap-online-cart');

function readCart() {
    try {
        return JSON.parse(localStorage.getItem(cartKey) || '{}');
    } catch {
        return {};
    }
}

function writeCart(cart) {
    localStorage.setItem(cartKey, JSON.stringify(cart));
    renderCart(cart);
}

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    })[character]);
}

function formatAmount(amount) {
    return Number(amount).toLocaleString('en-PK', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

function renderCart(cart = readCart()) {
    const items = Object.values(cart);
    const count = items.reduce((total, item) => total + Number(item.quantity), 0);
    const subtotal = items.reduce((total, item) => total + Number(item.quantity) * Number(item.price), 0);

    document.querySelectorAll('[data-cart-count]').forEach((element) => {
        element.textContent = count;
    });
    document.querySelectorAll('[data-cart-total]').forEach((element) => {
        element.textContent = `Rs ${formatAmount(subtotal)}`;
    });
    document.querySelectorAll('[data-cart-items]').forEach((container) => {
        if (items.length === 0) {
            container.innerHTML = `<div class="basket-empty">${escapeHtml(container.dataset.emptyMessage || 'Your bag is waiting for something good.')}</div>`;
            return;
        }

        container.innerHTML = items.map((item) => `
            <div class="cart-item">
                <div class="cart-item-main">
                    <strong>${escapeHtml(item.productName)}</strong>
                    <small>${escapeHtml(item.variantName)} · ${escapeHtml(item.unitName)}${item.sku ? ` · ${escapeHtml(item.sku)}` : ''}</small>
                </div>
                <div class="cart-item-side">
                    <strong>Rs ${formatAmount(Number(item.quantity) * Number(item.price))}</strong>
                    <div class="cart-qty-controls">
                        <button type="button" data-cart-action="decrease" data-cart-item="${escapeHtml(item.key)}" aria-label="Decrease quantity">−</button>
                        <span>${Number(item.quantity).toLocaleString('en-PK')}</span>
                        <button type="button" data-cart-action="increase" data-cart-item="${escapeHtml(item.key)}" aria-label="Increase quantity">+</button>
                    </div>
                </div>
            </div>
        `).join('');
    });
    document.querySelectorAll('[data-cart-inputs]').forEach((container) => {
        container.innerHTML = items.map((item, index) => `
            <input type="hidden" name="items[${index}][variant_id]" value="${Number(item.variantId)}">
            <input type="hidden" name="items[${index}][unit_id]" value="${Number(item.unitId)}">
            <input type="hidden" name="items[${index}][quantity]" value="${Number(item.quantity)}">
        `).join('');
    });

    const discount = Number(document.querySelector('[data-cart-discount]')?.value || 0);
    const outletCredit = Number(document.querySelector('[data-pos-root] [data-checkout-form]')?.dataset.creditBalance || 0);
    const due = Math.max(0, subtotal - discount - outletCredit);
    document.querySelectorAll('[data-pos-root] [data-cart-total]').forEach((element) => {
        element.textContent = `Rs ${formatAmount(due)}`;
    });
    document.querySelectorAll('[data-checkout-submit]').forEach((button) => {
        button.disabled = items.length === 0;
    });
    document.querySelectorAll('[data-cart-checkout]').forEach((link) => {
        link.hidden = items.length === 0;
    });
}

function addItem(button) {
    const card = button.closest('article');
    const selector = card?.querySelector('.product-unit');
    const selectedOption = selector?.selectedOptions[0];
    const variantId = Number(button.dataset.variantId);
    const unitId = Number(selectedOption?.value || 0);
    const factor = Number(selectedOption?.dataset.factor || 1);
    const price = Number(selectedOption?.dataset.price || 0);
    const stock = Number(button.dataset.stock || 0);
    const key = `${variantId}:${unitId}`;
    const cart = readCart();
    const reservedBaseQuantity = Object.values(cart)
        .filter((item) => Number(item.variantId) === variantId)
        .reduce((total, item) => total + Number(item.quantity) * Number(item.factor), 0);

    if (reservedBaseQuantity + factor > stock + 0.0005) {
        window.alert('There is not enough stock for another unit.');
        return;
    }

    const item = cart[key] || {
        key,
        variantId,
        unitId,
        productName: button.dataset.productName,
        variantName: button.dataset.variantName,
        sku: button.dataset.sku || '',
        unitName: selectedOption?.textContent?.trim() || 'ea',
        factor,
        price,
        defaultPrice: price,
        stock,
        quantity: 0,
    };

    item.defaultPrice ??= item.price;
    item.quantity = Number(item.quantity) + 1;
    cart[key] = item;
    writeCart(cart);
}

document.querySelectorAll('.add-to-cart').forEach((button) => {
    button.addEventListener('click', () => addItem(button));
});

document.querySelectorAll('.product-unit').forEach((selector) => {
    selector.addEventListener('change', () => {
        const price = Number(selector.selectedOptions[0]?.dataset.price || 0);
        const priceElement = selector.closest('.store-product-info')?.querySelector('.product-buy-row strong');
        const posPriceElement = selector.closest('[data-product-card]')?.querySelector('.pos-customer-rate');

        if (priceElement) {
            priceElement.textContent = `Rs ${formatAmount(price)}`;
        }
        if (posPriceElement) {
            posPriceElement.textContent = `Rs ${formatAmount(price)} / unit`;
        }
    });
});

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-cart-action]');

    if (!button) {
        return;
    }

    const cart = readCart();
    const key = button.dataset.cartItem;
    const item = cart[key];

    if (!item) {
        return;
    }

    if (button.dataset.cartAction === 'increase') {
        const reservedBaseQuantity = Object.values(cart)
            .filter((cartItem) => Number(cartItem.variantId) === Number(item.variantId))
            .reduce((total, cartItem) => total + Number(cartItem.quantity) * Number(cartItem.factor), 0);

        if (reservedBaseQuantity + Number(item.factor) > Number(item.stock) + 0.0005) {
            window.alert('There is not enough stock for another unit.');
            return;
        }

        item.quantity = Number(item.quantity) + 1;
    } else {
        item.quantity = Number(item.quantity) - 1;
    }

    if (item.quantity <= 0) {
        delete cart[key];
    } else {
        cart[key] = item;
    }

    writeCart(cart);
});

document.querySelectorAll('[data-checkout-form]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (Object.keys(readCart()).length === 0) {
            event.preventDefault();
            window.alert('Add at least one item before checking out.');
        }
    });
});

document.querySelectorAll('[data-category-filter]').forEach((button) => {
    button.addEventListener('click', () => {
        document.querySelectorAll('[data-category-filter]').forEach((filter) => filter.classList.remove('active'));
        button.classList.add('active');

        document.querySelectorAll('[data-product-card]').forEach((card) => {
            card.hidden = button.dataset.categoryFilter !== 'all'
                && card.dataset.category !== button.dataset.categoryFilter;
        });
    });
});

const searchInput = document.querySelector('[data-product-search]');
searchInput?.addEventListener('input', () => {
    const query = searchInput.value.trim().toLowerCase();
    let visibleCount = 0;

    document.querySelectorAll('[data-product-card]').forEach((card) => {
        const matches = card.dataset.search.includes(query);
        card.hidden = !matches;
        visibleCount += Number(matches);
    });
    document.querySelectorAll('[data-category-filter]').forEach((filter) => filter.classList.toggle('active', filter.dataset.categoryFilter === 'all'));
    const emptyState = document.querySelector('[data-no-products]');

    if (emptyState) {
        emptyState.hidden = visibleCount > 0;
    }
});

document.querySelector('[data-cart-discount]')?.addEventListener('input', () => renderCart());

const storeCustomerSelect = document.querySelector('[data-store-customer]');
function applyStoreOutletPrices() {
    if (!storeCustomerSelect) {
        return;
    }

    const form = storeCustomerSelect.closest('[data-checkout-form]');
    const outletPrices = JSON.parse(form?.dataset.customerPrices || '{}');
    const cart = readCart();

    Object.values(cart).forEach((item) => {
        item.defaultPrice ??= item.price;
        item.price = Number(outletPrices[`${item.variantId}:${item.unitId}`] ?? item.defaultPrice);
    });

    writeCart(cart);
}
storeCustomerSelect?.addEventListener('change', () => {
    applyStoreOutletPrices();

    const form = document.querySelector('[data-store-outlet-form]');
    const customerInput = form?.querySelector('[name="customer_id"]');

    if (form && customerInput) {
        customerInput.value = storeCustomerSelect.value;
        form.requestSubmit();
    }
});
applyStoreOutletPrices();

const receiptLines = document.querySelector('[data-receipt-items]');
const receiptTemplate = document.querySelector('[data-receipt-line-template]');
const addReceiptLineButton = document.querySelector('[data-add-receipt-line]');

function refreshReceiptLines() {
    if (!receiptLines) {
        return;
    }

    receiptLines.querySelectorAll('[data-remove-receipt-line]').forEach((button) => {
        button.disabled = receiptLines.querySelectorAll('.receipt-line').length === 1;
    });
}

addReceiptLineButton?.addEventListener('click', () => {
    if (!receiptLines || !receiptTemplate) {
        return;
    }

    const index = receiptLines.querySelectorAll('.receipt-line').length;
    const line = receiptTemplate.innerHTML.replaceAll('__INDEX__', String(index)).trim();
    receiptLines.insertAdjacentHTML('beforeend', line);
    refreshReceiptLines();
});

receiptLines?.addEventListener('click', (event) => {
    const removeButton = event.target.closest('[data-remove-receipt-line]');

    if (removeButton && receiptLines.querySelectorAll('.receipt-line').length > 1) {
        removeButton.closest('.receipt-line').remove();
        refreshReceiptLines();
    }
});

refreshReceiptLines();

document.querySelectorAll('[data-customer-price-form]').forEach((form) => {
    const unitSelect = form.querySelector('[data-customer-price-unit]');
    const variantInput = form.querySelector('[data-customer-price-variant]');
    const syncVariant = () => {
        variantInput.value = unitSelect.selectedOptions[0]?.dataset.variantId || '';
    };

    unitSelect?.addEventListener('change', syncVariant);
    syncVariant();
});

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) {
        return;
    }

    if (!window.confirm(form.dataset.confirm)) {
        event.preventDefault();
    }
});

if (document.querySelector('[data-order-confirmation]')) {
    localStorage.removeItem('snap-online-cart');
}

renderCart();
