/* ---- Cart persistence (localStorage) ----
   The shop is a multi-page app (index.php / categories.php / group.php all
   do full page loads), so the cart can't live only in a JS variable — it
   must be saved to localStorage and reloaded on every page, otherwise it
   appears to "empty out" whenever the customer browses to another page.
   In a multi-tenant platform, the cart storage key MUST be scoped per store/tenant
   so that switching stores or opening a newly provisioned store starts with an empty cart
   and never inherits products added on another tenant. */

function getStoreTenantKey() {
  if (window.TENANT_SUBDOMAIN) return String(window.TENANT_SUBDOMAIN).toLowerCase().trim();
  if (window.KITCHEN && window.KITCHEN.subdomain) return String(window.KITCHEN.subdomain).toLowerCase().trim();
  try {
    const p = new URLSearchParams(window.location.search);
    const slug = p.get('store');
    if (slug) return slug.toLowerCase().trim();
  } catch (e) { }
  const host = window.location.hostname || 'default';
  return host.replace(/[^a-z0-9_-]/gi, '_');
}

const TENANT_KEY = getStoreTenantKey();
const CART_STORAGE_KEY = 'galamaal_cart_' + TENANT_KEY;
const CART_ITEM_CACHE_KEY = 'galamaal_cart_cache_' + TENANT_KEY;

// Purge legacy non-namespaced keys so previous tests/carts never pollute stores
try {
  localStorage.removeItem('dabbaCart_v1');
  localStorage.removeItem('dabbaCartItemCache_v1');
} catch (e) { }

function loadCart() {
  try {
    const raw = localStorage.getItem(CART_STORAGE_KEY);
    const parsed = raw ? JSON.parse(raw) : {};
    return (parsed && typeof parsed === 'object') ? parsed : {};
  } catch (e) { return {}; }
}
function saveCart() {
  try { localStorage.setItem(CART_STORAGE_KEY, JSON.stringify(cart)); } catch (e) { }
}
function clearCart() {
  cart = {};
  try {
    localStorage.removeItem(CART_STORAGE_KEY);
    localStorage.removeItem(CART_ITEM_CACHE_KEY);
  } catch (e) { }
}

let cart = loadCart();
let orderType = 'delivery';
let capturedLocation = null;
let appliedCoupon = null; // { code, discount, message }
let currentPopupId = null;

/* Not every page loads the full catalog (e.g. a category page only sends
   items in that group), so an item added on one page may be missing from
   itemById on the next. We cache item details (name/price/image/etc.) in
   localStorage so the cart can still render correctly for items that
   aren't part of the current page's menu. */
const itemById = {};
let itemCache = {};
try { itemCache = JSON.parse(localStorage.getItem(CART_ITEM_CACHE_KEY) || '{}') || {}; } catch (e) { itemCache = {}; }
Object.assign(itemById, itemCache);
(window.MENU_ITEMS || []).forEach(it => itemById[it.id] = it);
try {
  // Keep the cached copy limited to items still relevant (current page + whatever's in cart)
  const keepIds = new Set([...Object.keys(itemById), ...Object.keys(cart)]);
  const prunedCache = {};
  keepIds.forEach(id => { if (itemById[id]) prunedCache[id] = itemById[id]; });
  localStorage.setItem(CART_ITEM_CACHE_KEY, JSON.stringify(prunedCache));
} catch (e) { }

const OFFERS = window.OFFERS || [];
const BOGO_ITEM_IDS = new Set(OFFERS.filter(o => o.type === 'bogo' && o.bogo_item_id).map(o => String(o.bogo_item_id)));

function stepFor(id) { return BOGO_ITEM_IDS.has(String(id)) ? 2 : 1; }


/* ---- Order rules: per-item quantity limit + minimum order ---- */
function maxFor(id) {
  const it = itemById[id]; if (!it) return Infinity;
  let m = Infinity;
  if (it.trackInventory && it.stockQty != null) m = Math.min(m, it.stockQty);
  if (it.maxQty) m = Math.min(m, it.maxQty);
  return m;
}
function minOrderShortfall(subtotal) {
  const min = (window.KITCHEN && window.KITCHEN.minOrder) || 0;
  return (min > 0 && subtotal < min) ? (min - subtotal) : 0;
}
function paintMinOrderNotice(subtotal) {
  const K = window.KITCHEN, btn = document.getElementById('sendWaBtn');
  if (!btn) return;
  let box = document.getElementById('minOrderNotice');
  if (!box) {
    box = document.createElement('div'); box.id = 'minOrderNotice'; box.className = 'min-order-notice'; box.setAttribute('role', 'alert');
    btn.parentNode.insertBefore(box, btn);
  }
  const short = minOrderShortfall(subtotal);
  if (short > 0) {
    box.style.display = 'block';
    box.innerHTML = `🛒 Minimum order is <strong>${K.currency}${K.minOrder.toFixed(0)}</strong>. Add <strong>${K.currency}${Math.ceil(short)}</strong> more to place your order.`;
    btn.disabled = true; btn.classList.add('is-blocked');
  } else {
    box.style.display = 'none';
    if (btn.classList.contains('is-blocked')) { btn.disabled = false; btn.classList.remove('is-blocked'); }
  }
}

function controlHtml(id) {
  const it = itemById[id];
  if (!it) return '';
  if (it.outOfStock) {
    return `<button class="add-btn out" disabled>Out of stock</button>`;
  }
  const qty = cart[id] || 0;
  const step = stepFor(id);
  const atMax = (qty + step) > maxFor(id);
  const limitNote = (it.maxQty && qty >= it.maxQty) ? `<div class="max-note">Max ${it.maxQty} per order</div>` : '';
  if (qty === 0) {
    return `<button class="add-btn" onclick="changeQty('${id}',${step})">Add</button>`;
  }
  return `<div class="qty-stepper">
    <button onclick="changeQty('${id}',-${step})">−</button>
    <span class="qty-val">${qty}</span>
    <button onclick="changeQty('${id}',${step})" ${atMax ? 'disabled' : ''}>+</button>
  </div>${limitNote}`;
}

function renderControl(id) {
  const html = controlHtml(id);
  document.querySelectorAll('.item-ctrl[data-item-id="' + id + '"]').forEach(holder => { holder.innerHTML = html; });
  const legacyHolder = document.getElementById('ctrl-' + id);
  if (legacyHolder && !legacyHolder.hasAttribute('data-item-id')) legacyHolder.innerHTML = html;
  if (currentPopupId === id) {
    const pmHolder = document.getElementById('pmCtrl');
    if (pmHolder) pmHolder.innerHTML = html;
  }
}
Object.keys(itemById).forEach(renderControl);

function changeQty(id, delta) {
  const it = itemById[id];
  let next = (cart[id] || 0) + delta;
  if (next > maxFor(id)) {
    next = cart[id] || 0; // ignore attempts to add past available stock / the per-order limit
  }
  if (next <= 0) delete cart[id]; else cart[id] = next;
  saveCart();
  renderControl(id);
  appliedCoupon = null; // cart changed — coupon needs re-validating
  renderCart();
}

/* ---- Product quick-view popup ---- */
function openProductPopup(id) {
  const it = itemById[id];
  if (!it) return;
  currentPopupId = id;
  const K = window.KITCHEN || { currency: '₹' };
  const pmImg = document.getElementById('pmImg') || document.getElementById('popupMedia');
  if (pmImg) pmImg.innerHTML = renderProductMedia(it);
  const pmName = document.getElementById('pmName') || document.getElementById('popupTitle');
  if (pmName) pmName.textContent = it.name;
  const pmDesc = document.getElementById('pmDesc') || document.getElementById('popupDesc');
  if (pmDesc) {
    pmDesc.textContent = it.description || '';
    pmDesc.style.display = it.description ? 'block' : 'none';
  }
  const pmPrice = document.getElementById('pmPrice') || document.getElementById('popupPrice');
  if (pmPrice) pmPrice.innerHTML = K.currency + it.price
    + (it.mrp && it.mrp > it.price ? ` <span class="item-mrp">${K.currency}${it.mrp}</span>` : '');
  const stockEl = document.getElementById('pmStock');
  if (stockEl) {
    if (it.outOfStock) { stockEl.textContent = 'Out of stock'; stockEl.className = 'pm-stock oos'; }
    else if (it.stockNote) { stockEl.textContent = it.stockNote; stockEl.className = 'pm-stock low'; }
    else { stockEl.textContent = ''; stockEl.className = 'pm-stock'; }
  }
  const pmCtrl = document.getElementById('pmCtrl') || document.getElementById('popupCtrl');
  if (pmCtrl) pmCtrl.innerHTML = controlHtml(id);
  const pOverlay = document.getElementById('productOverlay') || document.getElementById('productPopupOverlay');
  if (pOverlay) pOverlay.classList.add('open');
  const pModal = document.getElementById('productModal') || document.getElementById('productPopup');
  if (pModal) {
    pModal.classList.add('open');
    document.body.style.overflow = 'hidden';
  }
}
function closeProductPopup() {
  const vb = document.getElementById('pmVideoBox'); if (vb) { vb.innerHTML = ''; vb.hidden = true; }
  currentPopupId = null;
  const pOverlay = document.getElementById('productOverlay') || document.getElementById('productPopupOverlay');
  if (pOverlay) pOverlay.classList.remove('open');
  const pModal = document.getElementById('productModal') || document.getElementById('productPopup');
  if (pModal) pModal.classList.remove('open');
  const d = document.getElementById('drawer') || document.getElementById('cartDrawer');
  document.body.style.overflow = (d && d.classList.contains('open')) ? 'hidden' : '';
}
document.addEventListener('click', function (e) {
  if (e.target.closest('#productOverlay') || e.target.closest('#productPopupOverlay') || e.target.closest('.pm-close') || e.target.closest('.popup-close')) {
    closeProductPopup();
  }
});
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') {
    closeProductPopup();
  }
});


function openDrawer() {
  const ov = document.getElementById('overlay') || document.getElementById('cartBackdrop');
  const dr = document.getElementById('drawer') || document.getElementById('cartDrawer');
  if (ov) ov.classList.add('open');
  if (dr) dr.classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeDrawer() {
  const ov = document.getElementById('overlay') || document.getElementById('cartBackdrop');
  const dr = document.getElementById('drawer') || document.getElementById('cartDrawer');
  if (ov) ov.classList.remove('open');
  if (dr) dr.classList.remove('open');
  const pModal = document.getElementById('productModal') || document.getElementById('productPopup');
  document.body.style.overflow = (pModal && pModal.classList.contains('open')) ? 'hidden' : '';
}
const openCartBtn = document.getElementById('openCartBtn');
if (openCartBtn) openCartBtn.onclick = openDrawer;
const stickyOpenBtn = document.getElementById('stickyOpenBtn');
if (stickyOpenBtn) stickyOpenBtn.onclick = openDrawer;
const closeCartBtn = document.getElementById('closeCartBtn');
if (closeCartBtn) closeCartBtn.onclick = closeDrawer;
const overlay = document.getElementById('overlay') || document.getElementById('cartBackdrop');
if (overlay) overlay.onclick = closeDrawer;

const orderTypeButtons = document.querySelectorAll('.order-type-btn');
const enabledModes = (window.KITCHEN && window.KITCHEN.enabledModes) || ['delivery'];
if (orderTypeButtons.length <= 1) {
  const toggleWrap = document.getElementById('orderTypeToggle');
  if (toggleWrap) toggleWrap.style.display = 'none';
}
orderTypeButtons.forEach(btn => btn.addEventListener('click', () => setOrderType(btn.dataset.type)));

function setOrderType(type) {
  orderType = type;
  orderTypeButtons.forEach(btn => btn.classList.toggle('active', btn.dataset.type === type));
  const deliveryFieldsEl = document.getElementById('deliveryFields');
  const pickupFieldsEl = document.getElementById('pickupFields');
  const ecomFieldsEl = document.getElementById('ecomFields');
  if (deliveryFieldsEl) deliveryFieldsEl.style.display = type === 'delivery' ? 'block' : 'none';
  if (pickupFieldsEl) pickupFieldsEl.style.display = type === 'pickup' ? 'block' : 'none';
  if (ecomFieldsEl) ecomFieldsEl.style.display = type === 'ecom' ? 'block' : 'none';
  const dRow = document.getElementById('tDeliveryRow');
  if (dRow) {
    dRow.style.display = (type === 'delivery' || type === 'ecom') ? 'flex' : 'none';
    const lbl = dRow.firstElementChild; if (lbl) lbl.textContent = type === 'ecom' ? 'Courier charge' : 'Delivery fee';
  }
  renderCart();
}
setOrderType(enabledModes[0] || 'delivery');

const deliveryAreaEl = document.getElementById('deliveryArea');
if (deliveryAreaEl) deliveryAreaEl.addEventListener('change', renderCart);

/* ---- Shop hours: block checkout (browsing still works) ---- */
(function () {
  const shopOpen = window.KITCHEN && window.KITCHEN.shopOpen;
  if (!shopOpen || shopOpen.open) return;
  const sendBtn = document.getElementById('sendWaBtn');
  if (sendBtn) {
    sendBtn.disabled = true;
    sendBtn.style.opacity = '0.6';
    sendBtn.style.cursor = 'not-allowed';
  }
  const drawerFoot = document.getElementById('drawerFoot');
  if (drawerFoot) {
    const notice = document.createElement('p');
    notice.className = 'fine-print';
    notice.style.color = 'var(--chili)';
    notice.style.fontWeight = '600';
    notice.textContent = shopOpen.message || "We're closed right now.";
    drawerFoot.prepend(notice);
  }
})();

function getSubtotal() {
  return Object.entries(cart).reduce((sum, [id, qty]) => sum + itemById[id].price * qty, 0);
}

/** Mirrors calcCartOffers() server-side logic for BOGO + free-item offers (deterministic, no AJAX needed). */
function computeOffers(subtotal) {
  const qtyByItem = {};
  Object.entries(cart).forEach(([id, qty]) => { qtyByItem[id] = (qtyByItem[id] || 0) + qty; });

  let bogoDiscount = 0;
  const freeItems = [];
  const teasers = [];
  const bogoFreeCountByItem = {};
  OFFERS.forEach(offer => {
    if (offer.type === 'bogo' && offer.bogo_item_id && qtyByItem[offer.bogo_item_id]) {
      const pairs = Math.floor(qtyByItem[offer.bogo_item_id] / 2);
      if (pairs > 0) {
        bogoDiscount += pairs * offer.bogo_item_price;
        bogoFreeCountByItem[offer.bogo_item_id] = pairs;
      }
    } else if (offer.type === 'free_item' && offer.free_item_id) {
      const minAmt = offer.min_order_amount || 0;
      if (subtotal >= minAmt) {
        freeItems.push({ name: offer.free_item_name, price: offer.free_item_price });
      } else if (minAmt > 0) {
        teasers.push({ name: offer.free_item_name, remaining: +(minAmt - subtotal).toFixed(2) });
      }
    }
  });
  return { bogoDiscount, freeItems, teasers, bogoFreeCountByItem };
}

/** Mirrors calcBill() server-side logic: GST rate can vary per item's category, discount is spread pro-rata. */
function computeGst(cartSubtotal, totalDiscount, deliveryFeeApplied) {
  const K = window.KITCHEN;
  if (K.gstMode !== 'exclusive' && K.gstMode !== 'inclusive') return { gst: 0, netTaxableTotal: Math.max(0, cartSubtotal - totalDiscount) };

  const buckets = {}; // rate -> raw taxable
  Object.entries(cart).forEach(([id, qty]) => {
    const it = itemById[id];
    if (!it) return;
    const rate = (it.gstRate !== null && it.gstRate !== undefined) ? it.gstRate : K.gstPercent;
    buckets[rate] = (buckets[rate] || 0) + it.price * qty;
  });

  const discountRatio = cartSubtotal > 0 ? Math.min(1, totalDiscount / cartSubtotal) : 0;
  let gst = 0, netTaxableTotal = 0;
  Object.entries(buckets).forEach(([rateStr, rawTaxable]) => {
    const rate = parseFloat(rateStr);
    const netTaxable = rawTaxable * (1 - discountRatio);
    netTaxableTotal += netTaxable;
    if (rate > 0) {
      if (K.gstMode === 'exclusive') gst += netTaxable * rate / 100;
      else gst += netTaxable - (netTaxable / (1 + rate / 100));
    }
  });

  if (deliveryFeeApplied > 0 && K.gstPercent > 0) {
    if (K.gstMode === 'exclusive') gst += deliveryFeeApplied * K.gstPercent / 100;
    else gst += deliveryFeeApplied - (deliveryFeeApplied / (1 + K.gstPercent / 100));
  }

  return { gst: +gst.toFixed(2), netTaxableTotal };
}

function computeTotals() {
  const subtotal = getSubtotal();
  const K = window.KITCHEN;
  const { bogoDiscount, freeItems, teasers, bogoFreeCountByItem } = computeOffers(subtotal);
  const couponDiscount = appliedCoupon ? appliedCoupon.discount : 0;
  const totalDiscount = bogoDiscount + couponDiscount;

  let deliveryFeeApplied = 0;
  let deliveryAreaPending = false;
  if (orderType === 'delivery') {
    const areaEl = document.getElementById('deliveryArea');
    const areaList = K.deliveryAreas || [];
    const hasAreas = areaEl && areaList.length > 0;
    const selectedArea = (hasAreas && areaEl.value) ? areaList.find(a => a.name === areaEl.value) : null;
    const selectedType = selectedArea ? (selectedArea.chargeType || 'fixed') : '';

    if (selectedArea && selectedType === 'fixed') {
      // Fixed-charge area — applies on its own, never combined with
      // or waived by the general free-delivery-above threshold.
      deliveryFeeApplied = Number(selectedArea.charge) || 0;
    } else if (!hasAreas || (selectedArea && selectedType === 'standard')) {
      // No areas configured, or the picked area is "Standard" — follow the
      // general delivery-fee / free-delivery-above rule.
      const freeAbove = Number(K.freeDeliveryAbove) || 0;
      const baseFee = Number(K.deliveryFee) || 0;
      deliveryFeeApplied = (freeAbove === 0 || subtotal < freeAbove) ? baseFee : 0;
    } else if (hasAreas && !selectedArea) {
      // Areas are required but none picked yet — fee stays 0 until one is chosen.
      deliveryAreaPending = true;
    }
  } else if (orderType === 'ecom') {
    // Ship-by-courier: flat courier charge from Settings.
    deliveryFeeApplied = Number(K.courierCharge) || 0;
  }
  const { gst, netTaxableTotal } = computeGst(subtotal, totalDiscount, deliveryFeeApplied);
  const grand = K.gstMode === 'exclusive' ? netTaxableTotal + deliveryFeeApplied + gst : netTaxableTotal + deliveryFeeApplied;
  return { subtotal, deliveryFee: deliveryFeeApplied, deliveryAreaPending, gst, grand, bogoDiscount, freeItems, teasers, bogoFreeCountByItem, couponDiscount, totalDiscount };
}

function renderCart() {
  const ids = Object.keys(cart);
  const count = ids.reduce((s, id) => s + cart[id], 0);
  const t = computeTotals();
  const K = window.KITCHEN || { currency: '₹' };

  const headerCountEl = document.getElementById('headerCount');
  if (headerCountEl) headerCountEl.textContent = count;
  const sbCountEl = document.getElementById('sbCount');
  if (sbCountEl) sbCountEl.textContent = count;
  const sbTotalEl = document.getElementById('sbTotal');
  if (sbTotalEl) sbTotalEl.textContent = K.currency + t.grand.toFixed(0);
  const stickyBarEl = document.getElementById('stickyBar');
  if (stickyBarEl) stickyBarEl.classList.toggle('show', count > 0);

  // Phase B: Dynamic Free-Delivery Progress Tracker
  const progressWrap = document.getElementById('sbProgressWrap');
  const progressBar = document.getElementById('sbProgressBar');
  const progressText = document.getElementById('sbProgressText');
  if (progressWrap && progressBar && progressText) {
    const freeAbove = (K && K.freeDeliveryAbove) ? Number(K.freeDeliveryAbove) : 0;
    if (freeAbove > 0 && count > 0) {
      progressWrap.style.display = 'flex';
      const remaining = Math.max(0, freeAbove - t.subtotal);
      const pct = Math.min(100, Math.round((t.subtotal / freeAbove) * 100));
      progressBar.style.width = pct + '%';
      if (remaining > 0) {
        progressText.innerHTML = `🚚 Add <strong>${K.currency}${Math.ceil(remaining)}</strong> more for <strong>FREE Delivery</strong>`;
        progressBar.classList.remove('is-free');
      } else {
        progressText.innerHTML = `🎉 <strong>Free Delivery unlocked!</strong>`;
        progressBar.classList.add('is-free');
      }
    } else {
      progressWrap.style.display = 'none';
    }
  }

  const cartLines = document.getElementById('cartLines') || document.getElementById('cartItems');
  const emptyCart = document.getElementById('emptyCart');
  const detailsForm = document.getElementById('detailsForm');
  const totalsBlock = document.getElementById('totalsBlock') || document.getElementById('totalsBox');
  const drawerFoot = document.getElementById('drawerFoot');
  const freeItemsBlock = document.getElementById('freeItemsBlock');

  if (count === 0) {
    if (cartLines) cartLines.innerHTML = '';
    if (emptyCart) emptyCart.style.display = 'block';
    if (detailsForm) detailsForm.style.display = 'none';
    if (totalsBlock) totalsBlock.style.display = 'none';
    if (drawerFoot) drawerFoot.style.display = 'none';
    if (freeItemsBlock) freeItemsBlock.style.display = 'none';
    return;
  }
  if (emptyCart) emptyCart.style.display = 'none';
  if (detailsForm) detailsForm.style.display = 'block';
  if (totalsBlock) totalsBlock.style.display = 'block';
  if (drawerFoot) drawerFoot.style.display = 'block';

  if (cartLines) {
    cartLines.innerHTML = ids.map(id => {
      const it = itemById[id] || { name: 'Item #' + id, price: 0 };
      const qty = cart[id];
      const freeCount = t.bogoFreeCountByItem[id] || 0;
      const bogoNote = freeCount > 0 ? `<div class="cl-bogo">🎉 ${freeCount} free (Buy 1 Get 1)</div>` : '';
      const thumb = it.image ? `<img src="${it.image}" alt="">` : '🛍️';
      return `<div class="cart-line">
        <div class="cl-thumb">${thumb}</div>
        <div class="cl-info"><div class="cl-name">${it.name}</div>
        <div class="cl-price">${K.currency}${it.price} × ${qty} = ${K.currency}${(it.price * qty).toFixed(0)}</div>
        ${bogoNote}</div>
        <div class="cl-controls">
          <div class="qty-stepper"><button onclick="changeQty('${id}',-${stepFor(id)})">−</button><span class="qty-val">${qty}</span><button onclick="changeQty('${id}',${stepFor(id)})" ${(qty + stepFor(id)) > maxFor(id) ? 'disabled' : ''}>+</button></div>${it.maxQty && qty >= it.maxQty ? `<div class="max-note">Max ${it.maxQty} per order</div>` : ''}
          <button class="cl-remove" onclick="removeItem('${id}')">Remove</button>
        </div></div>`;
    }).join('');
  }

  const teaserBlock = document.getElementById('teaserBlock');
  if (teaserBlock) {
    if (t.teasers && t.teasers.length) {
      teaserBlock.style.display = 'block';
      teaserBlock.innerHTML = t.teasers.map(te => `<div class="teaser-line">✨ Add ${K.currency}${te.remaining.toFixed(0)} more to get a free ${te.name}!</div>`).join('');
    } else {
      teaserBlock.style.display = 'none';
    }
  }

  if (freeItemsBlock) {
    if (t.freeItems && t.freeItems.length) {
      freeItemsBlock.style.display = 'block';
      freeItemsBlock.innerHTML = t.freeItems.map(fi => `<div class="fi-line"><span>🎁 ${fi.name} (free)</span><span>${K.currency}0</span></div>`).join('');
    } else {
      freeItemsBlock.style.display = 'none';
    }
  }

  const tSub = document.getElementById('tSubtotal');
  if (tSub) tSub.textContent = K.currency + t.subtotal.toFixed(0);
  const discRow = document.getElementById('tDiscountRow') || document.getElementById('discountLine');
  if (discRow) {
    if (t.totalDiscount > 0) {
      discRow.style.display = 'flex';
      const label = appliedCoupon ? `Discount (${appliedCoupon.code})` : 'Discount (offer)';
      const tDiscLabel = document.getElementById('tDiscountLabel');
      if (tDiscLabel) tDiscLabel.textContent = label;
      const tDisc = document.getElementById('tDiscount');
      if (tDisc) tDisc.textContent = '−' + K.currency + t.totalDiscount.toFixed(2);
    } else {
      discRow.style.display = 'none';
    }
  }
  const dRow = document.getElementById('tDelivery') || document.getElementById('tFee');
  if (dRow) dRow.textContent = t.deliveryAreaPending ? 'Select area' : (t.deliveryFee === 0 ? 'Free' : K.currency + t.deliveryFee.toFixed(0));
  const gRow = document.getElementById('tGst');
  if (gRow) gRow.textContent = K.currency + t.gst.toFixed(2);
  const tGr = document.getElementById('tGrand') || document.getElementById('checkoutBtnTotal');
  if (tGr) tGr.textContent = K.currency + t.grand.toFixed(2);
  paintMinOrderNotice(t.subtotal);
}
function removeItem(id) { delete cart[id]; saveCart(); appliedCoupon = null; renderControl(id); renderCart(); }

/* ---- Coupon apply ---- */
const couponInput = document.getElementById('couponInput');
const applyCouponBtn = document.getElementById('applyCouponBtn');
const couponMsg = document.getElementById('couponMsg');
if (applyCouponBtn) {
  applyCouponBtn.addEventListener('click', async () => {
    const code = couponInput.value.trim().toUpperCase();
    if (!code) { return; }
    if (Object.keys(cart).length === 0) {
      couponMsg.className = 'coupon-msg err'; couponMsg.textContent = 'Add items to your cart first.'; return;
    }
    applyCouponBtn.disabled = true; const orig = applyCouponBtn.textContent; applyCouponBtn.textContent = 'Checking…';
    try {
      const res = await fetch((window.BASE_PATH || '') + '/apply_coupon.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          coupon_code: code,
          phone: document.getElementById('custPhone') ? ('91' + document.getElementById('custPhone').value.replace(/\D/g, '')) : '',
          items: Object.entries(cart).map(([id, qty]) => ({ id, qty }))
        })
      });
      const data = await res.json();
      if (data.ok && data.coupon_valid) {
        appliedCoupon = { code, discount: data.coupon_discount };
        couponMsg.className = 'coupon-msg ok';
        couponMsg.textContent = `✅ Coupon applied — you saved ${window.KITCHEN.currency}${data.coupon_discount.toFixed(2)}`;
      } else {
        appliedCoupon = null;
        couponMsg.className = 'coupon-msg err';
        couponMsg.textContent = (data.coupon_message) || 'This coupon could not be applied.';
      }
    } catch (e) {
      appliedCoupon = null;
      couponMsg.className = 'coupon-msg err';
      couponMsg.textContent = 'Could not check coupon — try again.';
    }
    applyCouponBtn.disabled = false; applyCouponBtn.textContent = orig;
    renderCart();
  });
}

/* ---- Share current location ---- */
const locBtn = document.getElementById('locBtn');
const locStatus = document.getElementById('locStatus');
if (locBtn) {
  locBtn.addEventListener('click', () => {
    if (!('geolocation' in navigator)) {
      locStatus.className = 'loc-status err';
      locStatus.textContent = "Your browser doesn't support location sharing — please describe the location in the address box.";
      return;
    }
    locBtn.disabled = true; locBtn.textContent = 'Finding your location…';
    locStatus.className = 'loc-status'; locStatus.textContent = '';
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        capturedLocation = { lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: Math.round(pos.coords.accuracy) };
        const mapsUrl = `https://www.google.com/maps?q=${capturedLocation.lat},${capturedLocation.lng}`;
        locBtn.disabled = false; locBtn.classList.add('located');
        locBtn.textContent = '📍 Location captured — tap to update';
        locStatus.className = 'loc-status ok';
        locStatus.innerHTML = `Pinned (±${capturedLocation.accuracy}m). <a href="${mapsUrl}" target="_blank" rel="noopener">Preview on Google Maps</a><button type="button" class="loc-clear" id="locClear">Remove</button>`;
        document.getElementById('locClear').onclick = (e) => {
          e.preventDefault(); capturedLocation = null;
          locBtn.classList.remove('located'); locBtn.textContent = '📍 Share current location for maps directions';
          locStatus.textContent = '';
        };
      },
      (err) => {
        capturedLocation = null; locBtn.disabled = false; locBtn.classList.remove('located');
        locBtn.textContent = '📍 Share current location for maps directions';
        locStatus.className = 'loc-status err';
        locStatus.textContent = err.code === 1
          ? "Location permission denied — you can enable it in browser settings, or add a landmark to the address."
          : "Couldn't get your location right now — please add a landmark to the address.";
      },
      { enableHighAccuracy: true, timeout: 10000 }
    );
  });
}

/* ---- Submit order ---- */
const sendWaBtn = document.getElementById('sendWaBtn') || document.getElementById('checkoutBtn');
if (sendWaBtn) {
  sendWaBtn.onclick = async () => {
    if (minOrderShortfall(getSubtotal()) > 0) { paintMinOrderNotice(getSubtotal()); return; }
    const nameEl = document.getElementById('custName') || document.getElementById('customerName');
    const name = nameEl ? nameEl.value.trim() : '';
    const phoneEl = document.getElementById('custPhone') || document.getElementById('customerPhone');
    const phoneDigits = phoneEl ? phoneEl.value.replace(/\D/g, '') : '';
    const deliveryAddressEl = document.getElementById('custAddress') || document.getElementById('customerAddress');
    const ecomAddressEl = document.getElementById('ecomAddress');
    const ecomPincodeEl = document.getElementById('ecomPincode');
    let address = '';
    if (orderType === 'delivery') address = deliveryAddressEl ? deliveryAddressEl.value.trim() : '';
    else if (orderType === 'ecom') {
      const shipAddr = ecomAddressEl ? ecomAddressEl.value.trim() : '';
      const pin = ecomPincodeEl ? ecomPincodeEl.value.trim() : '';
      address = pin ? (shipAddr + ' — Pincode: ' + pin) : shipAddr;
    }
    const areaEl = document.getElementById('deliveryArea') || document.getElementById('deliveryAreaSelect');
    const deliveryArea = (orderType === 'delivery' && areaEl) ? areaEl.value : '';
    const slotEl = document.getElementById('deliverySlot');
    const deliverySlot = (orderType === 'delivery' && slotEl) ? slotEl.value : '';
    const pickupTimeEl = document.getElementById('pickupTime');
    const pickupTime = pickupTimeEl ? pickupTimeEl.value : '';
    const noteEl = document.getElementById('custNote') || document.getElementById('orderNotes');
    const note = noteEl ? noteEl.value.trim() : '';
    const errorEl = document.getElementById('formError') || document.getElementById('couponMessage');

    const shopOpen = window.KITCHEN && window.KITCHEN.shopOpen;
    if (shopOpen && !shopOpen.open) {
      if (errorEl) {
        errorEl.textContent = shopOpen.message || "We're closed right now.";
        errorEl.classList.add('show');
      } else {
        alert(shopOpen.message || "We're closed right now.");
      }
      return;
    }

    const needsAddress = orderType === 'delivery' || orderType === 'ecom';
    const needsPincode = orderType === 'ecom' && ecomPincodeEl && ecomPincodeEl.value.trim().length !== 6;
    if (!name || phoneDigits.length !== 10 || (needsAddress && !address) || (orderType === 'delivery' && areaEl && !deliveryArea) || (orderType === 'delivery' && slotEl && !deliverySlot) || needsPincode) {
      const msg = phoneDigits.length !== 10
        ? 'Please enter a valid 10-digit mobile number.'
        : (orderType === 'delivery' && areaEl && !deliveryArea)
          ? 'Please select your delivery area.'
          : (orderType === 'delivery' && slotEl && !deliverySlot)
            ? 'Please select a delivery time slot.'
            : needsPincode
              ? 'Please enter a valid 6-digit pincode.'
              : (needsAddress ? 'Please add your name, phone number, and address.' : 'Please add your name and phone number.');
      if (errorEl) {
        errorEl.textContent = msg;
        errorEl.classList.add('show');
      } else {
        alert(msg);
      }
      return;
    }
    if (errorEl) errorEl.classList.remove('show');
    const phone = '91' + phoneDigits;

    sendWaBtn.disabled = true; const originalText = sendWaBtn.innerHTML; sendWaBtn.innerHTML = 'Placing order…';

    const payload = {
      order_type: orderType,
      customer_name: name,
      phone, address,
      delivery_area: deliveryArea,
      delivery_slot: deliverySlot,
      lat: capturedLocation ? capturedLocation.lat : null,
      lng: capturedLocation ? capturedLocation.lng : null,
      pickup_time: pickupTime,
      note,
      coupon_code: appliedCoupon ? appliedCoupon.code : '',
      items: Object.entries(cart).map(([id, qty]) => ({ id, qty }))
    };

    try {
      const res = await fetch((window.BASE_PATH || '') + '/place_order.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload)
      });
      const data = await res.json();
      if (!data.ok) { throw new Error(data.error || 'Something went wrong'); }

      clearCart();
      window.open(data.wa_link, '_blank');
      window.location.href = (window.BASE_PATH || '') + '/order.php?code=' + encodeURIComponent(data.order_code);
    } catch (e) {
      if (errorEl) {
        errorEl.textContent = 'Could not place order: ' + e.message;
        errorEl.classList.add('show');
      } else {
        alert('Could not place order: ' + e.message);
      }
      sendWaBtn.disabled = false; sendWaBtn.innerHTML = originalText;
    }
  };
}

renderCart();

/* ---- Product gallery (up to 3 photos + optional YouTube/Instagram video) ---- */
function renderProductMedia(it) {
  const imgs = (it.images && it.images.length) ? it.images : (it.image ? [it.image] : []);
  if (!imgs.length && !it.video) return `<div class="item-img-placeholder">🛍️</div>`;
  const slides = imgs.map((src, i) => `<img src="${src}" alt="" class="pm-slide${i === 0 ? ' active' : ''}" data-i="${i}">`).join('');
  const thumbs = (imgs.length > 1 || it.video) ? `<div class="pm-thumbs">`
    + imgs.map((src, i) => `<button type="button" class="pm-thumb${i === 0 ? ' active' : ''}" data-pm-thumb="${i}" aria-label="Photo ${i + 1}"><img src="${src}" alt=""></button>`).join('')
    + (it.video ? `<button type="button" class="pm-thumb pm-thumb-video" data-pm-video="1" aria-label="Play video">▶<span>Video</span></button>` : '')
    + `</div>` : '';
  return `<div class="pm-stage">${slides || '<div class="item-img-placeholder">🎬</div>'}<div class="pm-video" id="pmVideoBox" hidden></div></div>${thumbs}`;
}
document.addEventListener('click', function (e) {
  const t = e.target.closest('[data-pm-thumb]'), v = e.target.closest('[data-pm-video]');
  if (!t && !v) return;
  const root = document.getElementById('pmImg'), box = document.getElementById('pmVideoBox');
  if (!root) return;
  const it = itemById[currentPopupId];
  root.querySelectorAll('.pm-thumb').forEach(b => b.classList.remove('active'));
  if (t) {
    t.classList.add('active');
    if (box) { box.hidden = true; box.innerHTML = ''; }
    root.querySelectorAll('.pm-slide').forEach(im => im.classList.toggle('active', im.dataset.i === t.dataset.pmThumb));
  } else if (v && it && it.video && box) {
    v.classList.add('active');
    box.innerHTML = '<iframe src="' + it.video + '" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin" title="Product video"></iframe>';
    box.classList.toggle('insta', it.video.indexOf('instagram.com') > -1);
    box.hidden = false;
  }
});

/* ---- Phase A: Typewriter Search Placeholder & Category Story Interactions ---- */
(function initStorefrontEnhancements() {
  // 1. Typewriter Search Placeholder
  const searchInput = document.getElementById('siteSearchInput');
  if (searchInput) {
    let placeholders = [
      "Search for Joha rice, Purabi milk, Assam tea…",
      "Search fresh local fruits & vegetables…",
      "Search daily dairy, bread & farm eggs…",
      "Search spices, mustard oil & pulses…",
      "Search snacks, biscuits & beverages…"
    ];

    if (window.SEARCH_PLACEHOLDERS && Array.isArray(window.SEARCH_PLACEHOLDERS) && window.SEARCH_PLACEHOLDERS.length > 0) {
      const dynamicList = window.SEARCH_PLACEHOLDERS.filter(p => typeof p === 'string' && p.trim().length > 0);
      if (dynamicList.length > 0) placeholders = dynamicList;
    } else if (searchInput.dataset.placeholders) {
      try {
        const parsed = JSON.parse(searchInput.dataset.placeholders);
        if (Array.isArray(parsed) && parsed.length > 0) {
          const dynamicList = parsed.filter(p => typeof p === 'string' && p.trim().length > 0);
          if (dynamicList.length > 0) placeholders = dynamicList;
        }
      } catch (e) { }
    }
    let phraseIdx = 0;
    let charIdx = 0;
    let isDeleting = false;
    let isPaused = false;
    let timer = null;

    function typeLoop() {
      if (isPaused || document.activeElement === searchInput || searchInput.value.length > 0) {
        timer = setTimeout(typeLoop, 800);
        return;
      }
      const currentPhrase = placeholders[phraseIdx];
      if (isDeleting) {
        charIdx--;
        searchInput.setAttribute('placeholder', currentPhrase.substring(0, charIdx));
        if (charIdx === 0) {
          isDeleting = false;
          phraseIdx = (phraseIdx + 1) % placeholders.length;
          timer = setTimeout(typeLoop, 400);
          return;
        }
        timer = setTimeout(typeLoop, 35);
      } else {
        charIdx++;
        searchInput.setAttribute('placeholder', currentPhrase.substring(0, charIdx));
        if (charIdx === currentPhrase.length) {
          isDeleting = true;
          timer = setTimeout(typeLoop, 2200); // Pause on full phrase
          return;
        }
        timer = setTimeout(typeLoop, 70);
      }
    }

    searchInput.addEventListener('focus', () => { isPaused = true; });
    searchInput.addEventListener('blur', () => {
      if (!searchInput.value) {
        isPaused = false;
      }
    });

    // Start typewriter after brief delay
    setTimeout(typeLoop, 1000);
  }

  // 2. Smooth Scroll for Category Story Chips
  document.querySelectorAll('.cat-story-item').forEach(el => {
    el.addEventListener('click', e => {
      const gid = el.getAttribute('data-group-id');
      const targetShelf = document.getElementById('group-' + gid);
      if (targetShelf) {
        e.preventDefault();
        targetShelf.scrollIntoView({ behavior: 'smooth', block: 'start' });
        targetShelf.classList.add('shelf-highlight-pulse');
        setTimeout(() => targetShelf.classList.remove('shelf-highlight-pulse'), 1400);
      }
    });
  });
})();

