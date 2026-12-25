/**
 * Galamaal.online - Professional Consumer Commerce Engine
 */

(function () {
  const storeId = window.STORE_CONFIG?.id || 1;
  const CART_KEY = `galamaal_cart_${storeId}`;
  
  let cart = {};
  try {
    cart = JSON.parse(localStorage.getItem(CART_KEY) || '{}');
  } catch (e) {
    cart = {};
  }

  function saveCart() {
    localStorage.setItem(CART_KEY, JSON.stringify(cart));
    renderUI();
  }

  window.addToCart = function (id) {
    const product = window.STORE_PRODUCTS.find(p => p.id === id);
    if (!product) return;
    if (!cart[id]) {
      cart[id] = { product, qty: 1 };
    } else {
      cart[id].qty++;
    }
    saveCart();
  };

  window.changeQty = function (id, delta) {
    if (!cart[id]) return;
    cart[id].qty += delta;
    if (cart[id].qty <= 0) {
      delete cart[id];
    }
    saveCart();
  };

  window.openCart = function () {
    const bd = document.getElementById('cartBackdrop');
    if (bd) bd.classList.add('open');
  };

  window.closeCart = function () {
    const bd = document.getElementById('cartBackdrop');
    if (bd) bd.classList.remove('open');
  };

  function renderUI() {
    // 1. Header count & Mobile bar
    const totalItems = Object.values(cart).reduce((sum, item) => sum + item.qty, 0);
    const subtotal = Object.values(cart).reduce((sum, item) => sum + (item.product.price * item.qty), 0);

    const badge = document.getElementById('headerCartCount');
    if (badge) badge.textContent = totalItems;

    // Mobile floating cart bar
    const mBar = document.getElementById('mobileCartBar');
    const mCount = document.getElementById('mCartCount');
    const mPrice = document.getElementById('mCartPrice');
    if (mBar) {
      if (totalItems > 0) {
        mBar.classList.add('visible');
        if (mCount) mCount.textContent = `${totalItems} ${totalItems === 1 ? 'item' : 'items'}`;
        if (mPrice) mPrice.textContent = `₹${subtotal.toFixed(2)}`;
      } else {
        mBar.classList.remove('visible');
      }
    }

    // 2. Product card buttons
    window.STORE_PRODUCTS.forEach(p => {
      const slot = document.getElementById(`btnSlot_${p.id}`);
      if (!slot) return;
      const count = cart[p.id]?.qty || 0;
      if (count > 0) {
        slot.innerHTML = `
          <div class="stepper">
            <button onclick="changeQty(${p.id}, -1)">−</button>
            <span class="stepper-val">${count}</span>
            <button onclick="changeQty(${p.id}, 1)">+</button>
          </div>
        `;
      } else {
        slot.innerHTML = `<button class="add-btn" onclick="addToCart(${p.id})">+ Add</button>`;
      }
    });

    // 3. Cart lines in drawer
    const list = document.getElementById('cartItemList');
    const empty = document.getElementById('cartEmpty');
    const footer = document.getElementById('cartFooter');
    const summary = document.getElementById('drawerSummary');
    if (!list) return;

    list.innerHTML = '';
    const keys = Object.keys(cart);
    if (keys.length === 0) {
      if (empty) empty.style.display = 'block';
      if (footer) footer.style.display = 'none';
      if (summary) summary.style.display = 'none';
      return;
    }

    if (empty) empty.style.display = 'none';
    if (footer) footer.style.display = 'block';
    if (summary) summary.style.display = 'block';

    keys.forEach(k => {
      const item = cart[k];
      const el = document.createElement('div');
      el.className = 'cart-item';
      el.innerHTML = `
        <div>
          <div class="cart-item-name">${escapeHtml(item.product.name)}</div>
          <div class="cart-item-price">₹${item.product.price.toFixed(2)} × ${item.qty}</div>
        </div>
        <div class="stepper">
          <button onclick="changeQty(${item.product.id}, -1)">−</button>
          <span class="stepper-val">${item.qty}</span>
          <button onclick="changeQty(${item.product.id}, 1)">+</button>
        </div>
      `;
      list.appendChild(el);
    });

    // 4. Calculate Delivery and Grand Total
    const freeDeliveryThreshold = window.STORE_CONFIG?.free_delivery_above || 800;
    const freeDelBar = document.getElementById('freeDelBar');
    if (freeDelBar) {
      if (subtotal >= freeDeliveryThreshold) {
        freeDelBar.innerHTML = '🎉 <strong>Awesome!</strong> You unlocked FREE Delivery in Guwahati!';
        freeDelBar.style.background = '#dcfce7';
        freeDelBar.style.borderColor = '#86efac';
        freeDelBar.style.color = '#15803d';
      } else {
        const short = freeDeliveryThreshold - subtotal;
        freeDelBar.innerHTML = `🚚 Add <strong>₹${short.toFixed(0)}</strong> more to get <strong>FREE Delivery</strong>!`;
        freeDelBar.style.background = '#ecfdf5';
        freeDelBar.style.borderColor = '#a7f3d0';
        freeDelBar.style.color = '#065f46';
      }
    }

    const areaSelect = document.getElementById('deliveryArea');
    const isDelivery = document.querySelector('.radio-chip[data-mode="delivery"]')?.classList.contains('active') ?? true;
    
    let deliveryFee = 0;
    if (isDelivery && areaSelect) {
      const selectedOption = areaSelect.options[areaSelect.selectedIndex];
      deliveryFee = selectedOption ? parseFloat(selectedOption.dataset.fee || 0) : 25;
      if (subtotal >= freeDeliveryThreshold) {
        deliveryFee = 0;
      }
    }

    const discount = 0;
    const grandTotal = Math.max(0, subtotal - discount + deliveryFee);

    document.getElementById('subtotalVal').textContent = `₹${subtotal.toFixed(2)}`;
    document.getElementById('deliveryVal').textContent = deliveryFee === 0 ? 'FREE' : `₹${deliveryFee.toFixed(2)}`;
    document.getElementById('grandVal').textContent = `₹${grandTotal.toFixed(2)}`;
  }

  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
  }

  // Live Search Filter
  window.filterProducts = function (query) {
    const q = query.toLowerCase().trim();
    document.querySelectorAll('.product-card').forEach(card => {
      const name = card.querySelector('.product-title')?.textContent.toLowerCase() || '';
      const desc = card.querySelector('.product-desc')?.textContent.toLowerCase() || '';
      if (!q || name.includes(q) || desc.includes(q)) {
        card.style.display = 'flex';
      } else {
        card.style.display = 'none';
      }
    });
  };

  // Category Filter
  window.filterCategory = function (catId, btnEl) {
    document.querySelectorAll('.cat-chip').forEach(b => b.classList.remove('active'));
    if (btnEl) btnEl.classList.add('active');
    
    document.querySelectorAll('.product-card').forEach(card => {
      if (catId === 0 || card.dataset.cat == catId) {
        card.style.display = 'flex';
      } else {
        card.style.display = 'none';
      }
    });
  };

  // Fulfillment Mode Selection
  window.setFulfillmentMode = function (mode) {
    document.querySelectorAll('.radio-chip').forEach(c => c.classList.remove('active'));
    const target = document.querySelector(`.radio-chip[data-mode="${mode}"]`);
    if (target) target.classList.add('active');

    const isDel = mode === 'delivery';
    const areaGroup = document.getElementById('deliveryAreaGroup');
    const addrGroup = document.getElementById('addressGroup');
    if (areaGroup) areaGroup.style.display = isDel ? 'block' : 'none';
    if (addrGroup) addrGroup.style.display = isDel ? 'block' : 'none';
    renderUI();
  };

  // Checkout submission
  window.placeOrder = async function () {
    const name = document.getElementById('custName')?.value.trim();
    const phone = document.getElementById('custPhone')?.value.trim();
    const address = document.getElementById('custAddress')?.value.trim();
    const areaId = document.getElementById('deliveryArea')?.value;
    const slotId = document.getElementById('deliverySlot')?.value;
    const isDelivery = document.querySelector('.radio-chip[data-mode="delivery"]')?.classList.contains('active') ?? true;
    const mode = isDelivery ? 'delivery' : 'pickup';
    const paymentMethod = document.getElementById('paymentMethod')?.value || 'upi';

    if (!name || !phone) {
      alert('Please enter your Name and WhatsApp phone number.');
      return;
    }
    if (mode === 'delivery' && !address) {
      alert('Please enter your Delivery Address in Guwahati.');
      return;
    }

    const items = Object.values(cart).map(i => ({
      product_id: i.product.id,
      quantity: i.qty
    }));

    if (items.length === 0) {
      alert('Your basket is empty!');
      return;
    }

    const btn = document.getElementById('placeOrderBtn');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span>⚡ Processing Order...</span>';

    try {
      const res = await fetch('/api/place_order.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          tenant_id: storeId,
          customer_name: name,
          customer_phone: phone,
          delivery_address: address,
          area_id: areaId,
          slot_id: slotId,
          fulfillment_type: mode,
          payment_method: paymentMethod,
          items: items
        })
      });

      const data = await res.json();
      if (!data.ok) {
        throw new Error(data.error || 'Failed to place order');
      }

      // Success
      cart = {};
      localStorage.removeItem(CART_KEY);
      renderUI();

      if (data.whatsapp_link) {
        window.open(data.whatsapp_link, '_blank');
      }
      window.location.href = `/order.php?code=${encodeURIComponent(data.order_code)}`;
    } catch (e) {
      alert('Error: ' + e.message);
      btn.disabled = false;
      btn.innerHTML = originalText;
    }
  };

  document.addEventListener('DOMContentLoaded', () => {
    renderUI();
    const openBtn = document.getElementById('openCartBtn');
    if (openBtn) openBtn.addEventListener('click', openCart);
    const mBar = document.getElementById('mobileCartBar');
    if (mBar) mBar.addEventListener('click', openCart);
    const closeBtn = document.getElementById('closeCartBtn');
    if (closeBtn) closeBtn.addEventListener('click', closeCart);
    const areaSel = document.getElementById('deliveryArea');
    if (areaSel) areaSel.addEventListener('change', renderUI);

    // Search input listeners
    const searchInputs = document.querySelectorAll('.search-input');
    searchInputs.forEach(input => {
      input.addEventListener('input', e => filterProducts(e.target.value));
    });
  });
})();
