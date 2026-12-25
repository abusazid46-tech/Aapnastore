document.addEventListener('click', (e) => {
  const sidebar = document.getElementById('sidebar');
  if (!sidebar) return;
  if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && !e.target.classList.contains('menu-toggle')) {
    sidebar.classList.remove('open');
  }
});

/* ---- Super-Admin Impersonation Banner ---- */
(function() {
  if (document.cookie.split(';').some(c => c.trim().startsWith('is_superadmin=1'))) {
    window.addEventListener('DOMContentLoaded', () => {
      if (document.getElementById('superadminMasterBar')) return;
      const banner = document.createElement('div');
      banner.id = 'superadminMasterBar';
      banner.style.cssText = 'background:linear-gradient(90deg, #0f172a 0%, #1e293b 100%);color:#f8fafc;padding:7px 16px;display:flex;align-items:center;justify-content:space-between;font-size:0.80rem;font-weight:600;border-bottom:2px solid #38bdf8;box-shadow:0 2px 10px rgba(0,0,0,0.3);position:sticky;top:0;z-index:99999;font-family:"Work Sans",sans-serif;';
      const storeName = document.title.includes('—') ? document.title.split('—')[1].trim() : (document.querySelector('.sidebar .brand')?.textContent?.replace('🛒', '').trim() || 'Store');
      banner.innerHTML = `
        <div style="display:flex;align-items:center;gap:8px;">
          <span style="background:#38bdf8;color:#0f172a;font-size:0.68rem;font-weight:800;padding:2px 7px;border-radius:4px;text-transform:uppercase;letter-spacing:0.5px;">👑 Super-Admin Mode</span>
          <span style="color:#cbd5e1;">Store: <strong style="color:#fff;">${storeName}</strong></span>
        </div>
        <div style="display:flex;align-items:center;gap:12px;">
          <a href="/superadmin/" style="background:#2563eb;color:#fff;text-decoration:none;padding:4px 10px;border-radius:6px;font-size:0.75rem;font-weight:700;display:inline-flex;align-items:center;gap:4px;">
            ← Return to Master Console
          </a>
        </div>
      `;
      document.body.prepend(banner);
    });
  }
})();

/* ---- Notification sound + live badge polling (admin & agent) ---- */
(function () {
  const cfg = window.NOTIFY_CONFIG;
  if (!cfg) return;

  const SOUND_KEY = 'notify_sound_enabled';
  let soundEnabled = localStorage.getItem(SOUND_KEY) !== 'off'; // on by default
  let lastCount = cfg.initialNew || 0;
  const isDns365 = (
    location.hostname.toLowerCase().includes('dns365') ||
    /(?:^|[?&])store=dns365(?:&|$)/i.test(location.search) ||
    /(?:^|;\s*)active_store=dns365(?:;|$)/i.test(document.cookie) ||
    /dns365|365 daily needs/i.test(document.title)
  );
  const resolvedSoundUrl = isDns365 ? '/assets/sounds/old_phone_ring.wav?v=1' : cfg.soundUrl;
  let audio = null;
  let audioUnlocked = false;
  let audioCtx = null;
  try { audio = new Audio(resolvedSoundUrl); audio.preload = 'auto'; } catch (e) {}

  function unlockAudioAndPerms() {
    if (!audioUnlocked && audio) {
      audioUnlocked = true;
      const prevVol = audio.volume;
      audio.volume = 0;
      audio.play().then(() => {
        audio.pause();
        audio.currentTime = 0;
        audio.volume = prevVol;
      }).catch(() => {
        audio.volume = prevVol;
      });
    }
    try {
      if (!audioCtx && (window.AudioContext || window.webkitAudioContext)) {
        audioCtx = new (window.AudioContext || window.webkitAudioContext)();
      }
      if (audioCtx && audioCtx.state === 'suspended') {
        audioCtx.resume().catch(() => {});
      }
    } catch (e) {}
    if (soundEnabled && 'Notification' in window && Notification.permission === 'default') {
      Notification.requestPermission().catch(() => {});
    }
  }
  ['pointerdown', 'keydown'].forEach(ev => {
    document.addEventListener(ev, unlockAudioAndPerms, { once: true, passive: true });
  });

  function playFallbackTone() {
    try {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      if (!audioCtx) audioCtx = new Ctx();
      if (audioCtx.state === 'suspended') audioCtx.resume().catch(() => {});
      const now = audioCtx.currentTime;
      // 3-second classic old-telephone ring cadence (4 bursts over 3.0s)
      const bursts = [[0.0, 0.45], [0.65, 1.15], [1.75, 2.20], [2.40, 2.95]];
      bursts.forEach(([start, end]) => {
        const dur = end - start;
        const o1 = audioCtx.createOscillator();
        const o2 = audioCtx.createOscillator();
        const lfo = audioCtx.createOscillator();
        const lfoGain = audioCtx.createGain();
        const master = audioCtx.createGain();

        o1.type = 'sine'; o1.frequency.setValueAtTime(1380, now + start);
        o2.type = 'sine'; o2.frequency.setValueAtTime(1840, now + start);
        lfo.type = 'sine'; lfo.frequency.setValueAtTime(22, now + start);
        lfoGain.gain.setValueAtTime(0.12, now + start);
        master.gain.setValueAtTime(0.14, now + start);

        lfo.connect(lfoGain);
        lfoGain.connect(master.gain);
        o1.connect(master);
        o2.connect(master);
        master.connect(audioCtx.destination);

        o1.start(now + start); o2.start(now + start); lfo.start(now + start);
        o1.stop(now + end); o2.stop(now + end); lfo.stop(now + end);
      });
    } catch (e) {}
  }

  function playAlertSound() {
    if (!soundEnabled) return;
    if (audio) {
      audio.currentTime = 0;
      audio.play().catch(() => playFallbackTone());
    } else {
      playFallbackTone();
    }
  }

  function showNewOrderBanner(newCount, mode) {
    if (navigator.vibrate) {
      try { navigator.vibrate([300, 150, 300]); } catch (e) {}
    }
    const isAgent = mode === 'agent';
    const title = isAgent ? 'New Delivery Assigned!' : 'New Order Received!';
    const body = isAgent ? `You have ${newCount} new order(s) waiting for pickup.` : `You have ${newCount} new order(s) waiting.`;
    if ('Notification' in window && Notification.permission === 'granted') {
      try {
        new Notification(title, {
          body,
          icon: isAgent ? '/icon.php?size=192&role=rider' : '/icon.php?size=192',
          tag: isAgent ? 'rider-new-order' : 'admin-new-order'
        });
      } catch (e) {}
    }
    const bannerId = isAgent ? 'agentNewOrderBanner' : 'adminNewOrderBanner';
    let banner = document.getElementById(bannerId);
    if (!banner) {
      banner = document.createElement('div');
      banner.id = bannerId;
      banner.style.cssText = 'position:fixed;top:14px;left:50%;transform:translateX(-50%);z-index:9999;background:#1B7A2E;color:#fff;padding:12px 18px;border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,0.28);display:flex;align-items:center;gap:12px;font-weight:700;font-size:0.9rem;max-width:92vw;';
      document.body.appendChild(banner);
    }
    const label = isAgent ? `🛵 New delivery assigned (${newCount})!` : `🛒 New order received (${newCount})!`;
    banner.innerHTML = `<span>${label}</span><button type="button" onclick="location.reload()" style="background:#FFD000;color:#111;border:none;border-radius:8px;padding:6px 12px;font-weight:800;cursor:pointer;">Refresh</button><button type="button" onclick="this.parentElement.style.display='none'" style="background:transparent;color:#fff;border:none;font-size:1.1rem;cursor:pointer;line-height:1;">✕</button>`;
    banner.style.display = 'flex';
  }

  const toggleBtn = document.getElementById('soundToggle');
  function paintToggle() {
    if (!toggleBtn) return;
    toggleBtn.classList.toggle('on', soundEnabled);
    toggleBtn.textContent = soundEnabled ? '🔊' : '🔇';
    toggleBtn.title = soundEnabled ? 'Sound alerts on — click to mute' : 'Sound alerts muted — click to enable';
  }
  paintToggle();
  if (toggleBtn) {
    toggleBtn.addEventListener('click', () => {
      soundEnabled = !soundEnabled;
      localStorage.setItem(SOUND_KEY, soundEnabled ? 'on' : 'off');
      paintToggle();
      if (soundEnabled) {
        unlockAudioAndPerms();
        playAlertSound();
      }
    });
  }

  function setBadge(id, count) {
    const el = document.getElementById(id);
    if (!el) return;
    if (count > 0) { el.textContent = count; el.style.display = 'inline-flex'; }
    else { el.style.display = 'none'; }
  }

  async function poll() {
    try {
      const res = await fetch(cfg.countsUrl, { cache: 'no-store' });
      const data = await res.json();
      if (!data.ok) return;

      let newCount = 0;
      if (cfg.mode === 'admin') {
        const c = data.counts;
        newCount = c.new;
        setBadge('sidebarOrdersBadge', c.new);
        setBadge('bottomNavOrdersBadge', c.new);
        setBadge('tabcount-new', c.new);
        setBadge('tabcount-accepted', c.accepted);
        setBadge('tabcount-ready', c.ready);
        setBadge('tabcount-out_for_delivery', c.out_for_delivery);
      } else if (cfg.mode === 'agent') {
        newCount = data.count || 0;
        const totalBadge = newCount + (data.active || 0);
        setBadge('sidebarAgentBadge', totalBadge);
        setBadge('bottomNavAgentBadge', totalBadge);
      }

      if (newCount > lastCount) {
        playAlertSound();
        showNewOrderBanner(newCount, cfg.mode);
      }
      lastCount = newCount;
    } catch (e) { /* silent — network hiccup, try again next interval */ }
  }

  poll();
  setInterval(poll, 15000);
})();

/* ---- Notification bell (admin) ---- */
(function () {
  const bell = document.getElementById('notifBell');
  const panel = document.getElementById('notifPanel');
  const list = document.getElementById('notifList');
  const badge = document.getElementById('notifBadge');
  const markAllBtn = document.getElementById('notifMarkAll');
  if (!bell || !panel || !list || !badge) return;

  const ENDPOINT = (window.NOTIFY_CONFIG && window.NOTIFY_CONFIG.notificationsUrl) || 'notifications_ajax.php';

  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
  }

  function setBadge(count) {
    if (count > 0) { badge.textContent = count > 99 ? '99+' : count; badge.style.display = 'inline-flex'; }
    else { badge.style.display = 'none'; }
  }

  function renderList(notifications) {
    if (!notifications.length) {
      list.innerHTML = '<div class="notif-empty">No notifications yet.</div>';
      return;
    }
    list.innerHTML = notifications.map(n => `
      <button type="button" class="notif-item${n.unread ? ' unread' : ''}" data-id="${n.id}" data-order-code="${n.order_code ?? ''}">
        <span class="notif-dot"></span>
        <span class="notif-item-body">
          <span class="notif-item-msg">${escapeHtml(n.message)}</span>
          <span class="notif-item-time">${escapeHtml(n.time_ago)}</span>
        </span>
      </button>
    `).join('');
    list.querySelectorAll('.notif-item').forEach(el => {
      el.addEventListener('click', () => {
        const id = el.dataset.id;
        const orderCode = el.dataset.orderCode;
        fetch(ENDPOINT, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: 'action=mark_read&id=' + encodeURIComponent(id),
        }).then(() => { load(); });
        if (orderCode) {
          const billBase = (window.NOTIFY_CONFIG && window.NOTIFY_CONFIG.billUrl) || 'bill.php';
          window.location.href = billBase + '?code=' + encodeURIComponent(orderCode);
        }
      });
    });
  }

  async function load() {
    try {
      const res = await fetch(ENDPOINT + '?action=list');
      const data = await res.json();
      if (!data.ok) return;
      setBadge(data.unread);
      renderList(data.notifications || []);
    } catch (e) { /* silent — try again next interval */ }
  }

  function openPanel() {
    panel.classList.add('open');
    load();
  }
  function closePanel() {
    panel.classList.remove('open');
  }

  bell.addEventListener('click', (e) => {
    e.stopPropagation();
    if (panel.classList.contains('open')) closePanel(); else openPanel();
  });
  document.addEventListener('click', (e) => {
    if (panel.classList.contains('open') && !panel.contains(e.target) && e.target !== bell) closePanel();
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closePanel(); });

  if (markAllBtn) {
    markAllBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      fetch(ENDPOINT, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=mark_read',
      }).then(load);
    });
  }

  load();
  setInterval(load, 15000);
})();

/* ---- Generic modal helpers: <div class="modal-backdrop" id="x"> opened with openModal('x') ---- */
function openModal(id) {
  const m = document.getElementById(id);
  if (!m) return;
  m.classList.add('open');
  document.body.style.overflow = 'hidden';
  const first = m.querySelector('input[type=text],input[type=search],select');
  if (first) setTimeout(() => first.focus(), 30);
}
function closeModal(id) {
  const m = id ? document.getElementById(id) : document.querySelector('.modal-backdrop.open');
  if (m) m.classList.remove('open');
  if (!document.querySelector('.modal-backdrop.open')) document.body.style.overflow = '';
}
document.addEventListener('click', (e) => {
  if (e.target.classList && e.target.classList.contains('modal-backdrop')) closeModal(e.target.id);
  const closer = e.target.closest && e.target.closest('[data-close-modal]');
  if (closer) closeModal();
});
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeModal(); });

/* ---- Instant Client-Side Image Pre-Compressor (Hybrid WebP Pipeline) ---- */
(function() {
  function formatBytes(bytes) {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / 1048576).toFixed(1) + ' MB';
  }

  function getFolderLimits(input) {
    const name = (input.name || '').toLowerCase();
    const id = (input.id || '').toLowerCase();
    if (name.includes('logo') || id.includes('logo')) {
      return { maxW: 400, maxH: 400, quality: 0.85 };
    }
    if (name.includes('banner') || id.includes('banner')) {
      return { maxW: 1200, maxH: 600, quality: 0.82 };
    }
    if (name.includes('group') || name.includes('cat') || id.includes('cat')) {
      return { maxW: 600, maxH: 600, quality: 0.82 };
    }
    return { maxW: 800, maxH: 800, quality: 0.80 }; // default products
  }

  async function compressImageFile(file, limits) {
    // Skip SVGs or non-images
    if (!file.type.startsWith('image/') || file.type === 'image/svg+xml') {
      return file;
    }

    return new Promise((resolve) => {
      const img = new Image();
      const url = URL.createObjectURL(file);
      img.onload = () => {
        URL.revokeObjectURL(url);
        let { width, height } = img;
        const ratio = Math.min(limits.maxW / width, limits.maxH / height);

        // If image is already smaller than max bounds and under 150KB, keep as is
        if (ratio >= 1.0 && file.size <= 150 * 1024 && file.type === 'image/webp') {
          return resolve(file);
        }

        if (ratio < 1.0) {
          width = Math.round(width * ratio);
          height = Math.round(height * ratio);
        }

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(img, 0, 0, width, height);

        canvas.toBlob((blob) => {
          if (!blob || blob.size >= file.size) {
            return resolve(file);
          }
          const baseName = file.name.substring(0, file.name.lastIndexOf('.')) || file.name;
          const compressedFile = new File([blob], baseName + '.webp', {
            type: 'image/webp',
            lastModified: Date.now()
          });
          resolve(compressedFile);
        }, 'image/webp', limits.quality);
      };
      img.onerror = () => {
        URL.revokeObjectURL(url);
        resolve(file);
      };
      img.src = url;
    });
  }

  document.addEventListener('change', async (e) => {
    const input = e.target;
    if (!input || input.type !== 'file' || !input.files || !input.files.length) return;
    
    // Check if input accepts images
    const accept = (input.accept || '').toLowerCase();
    const isImageInput = accept.includes('image') || Array.from(input.files).some(f => f.type.startsWith('image/'));
    if (!isImageInput) return;

    const limits = getFolderLimits(input);
    let hasCompressed = false;
    let oldTotalSize = 0;
    let newTotalSize = 0;

    // Show status indicator
    let badge = input.parentElement ? input.parentElement.querySelector('.img-opt-badge') : null;
    if (!badge && input.parentElement) {
      badge = document.createElement('div');
      badge.className = 'img-opt-badge';
      badge.style.cssText = 'font-size:0.75rem;margin-top:5px;font-weight:600;display:inline-flex;align-items:center;gap:4px;';
      input.parentElement.appendChild(badge);
    }
    if (badge) {
      badge.style.color = '#38bdf8';
      badge.textContent = '⚡ Optimizing photo...';
    }

    try {
      const dt = new DataTransfer();
      for (let i = 0; i < input.files.length; i++) {
        const origFile = input.files[i];
        oldTotalSize += origFile.size;
        const compressed = await compressImageFile(origFile, limits);
        newTotalSize += compressed.size;
        if (compressed !== origFile) hasCompressed = true;
        dt.items.add(compressed);
      }

      input.files = dt.files;

      if (badge) {
        if (hasCompressed && oldTotalSize > newTotalSize) {
          badge.style.color = '#22c55e';
          badge.innerHTML = `✓ Auto-optimized: <span style="text-decoration:line-through;opacity:0.65">${formatBytes(oldTotalSize)}</span> ➔ <strong>${formatBytes(newTotalSize)}</strong> (WebP)`;
        } else {
          badge.style.color = '#94a3b8';
          badge.textContent = `✓ Ready (${formatBytes(newTotalSize)})`;
        }
      }
    } catch (err) {
      if (badge) badge.remove();
    }
  });
})();
