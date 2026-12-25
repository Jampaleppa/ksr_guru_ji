/**
 * assets/js/ksr-cart.js — Shared Client Cart Coordinator
 * Unifies Add-to-Cart locking, CSRF headers, server badge hydration,
 * drawer sync, and legacy localStorage pruning across all KSR GURU JI pages.
 */
(function (window, document) {
  'use strict';

  if (window.KSRCart && window.KSRCart.__initialized) {
    return;
  }

  const LOCAL_CART_KEYS = [
    'ksr_air_freshener_cart',
    'karavalliCartWeightExtended',
    'glowCartNew',
    'breakfastCart',
    'dryfruits_cart_variants',
    'graincompactCart',
    'grainCompactCart',
    'cleanHomeCart',
    'coldHomeCart',
    'suggestionCart',
    'dishwashCart',
    'healthCart',
    'hairCart',
    'homeCareCart',
    'frozenCart',
    'spicesCartWeight',
    'stationeryCart',
    'petCart',
    'snacksCart',
    'poojaCart',
    'picklesCart',
    'plasticsCart',
    'pulsesCart',
    'pureOilsCart',
    'freshdairy_cart2',
    'kitchenwareCart',
    'ksrCart'
  ];

  const BADGE_SELECTOR =
    '#cartCount, .cart-count, .cart-badge, #cartBadgeCount, #cartBadge, #cartCountSpan, .cart-item-count, #cartCountHeader, #bottomNavCartBadge';

  const _inFlight = new Set();
  const _recentLocks = new Map();
  let _idempotencySeq = 0;
  let _hydratePromise = null;
  let _hydratedOnce = false;

  function shortHash(str) {
    let h = 2166136261;
    const s = String(str || '');
    for (let i = 0; i < s.length; i++) {
      h ^= s.charCodeAt(i);
      h = Math.imul(h, 16777619);
    }
    return (h >>> 0).toString(36);
  }

  function stripVariantSuffix(name) {
    return String(name || '')
      .replace(/\s*\([^)]*\)\s*$/g, '')
      .trim()
      .toLowerCase();
  }

  function parseJsonSafely(text) {
    if (!text) return null;
    try {
      return JSON.parse(text);
    } catch (_) {
      try {
        const jsonStart = text.indexOf('{');
        const arrayStart = text.indexOf('[');
        const start =
          jsonStart !== -1 && arrayStart !== -1
            ? Math.min(jsonStart, arrayStart)
            : jsonStart !== -1
              ? jsonStart
              : arrayStart;
        if (start !== -1) {
          return JSON.parse(text.substring(start));
        }
      } catch (e) {
        console.warn('[KSRCart] JSON parse error:', e);
      }
    }
    return null;
  }

  function getCsrfToken() {
    if (typeof window.KSR_CSRF_TOKEN === 'string' && window.KSR_CSRF_TOKEN !== '') {
      return window.KSR_CSRF_TOKEN;
    }
    const meta = document.querySelector('meta[name="ksr-csrf-token"]');
    if (meta) {
      const content = (meta.getAttribute('content') || '').trim();
      if (content !== '') {
        window.KSR_CSRF_TOKEN = content;
        return content;
      }
    }
    if (typeof window.globalCartCsrfToken === 'string' && window.globalCartCsrfToken !== '') {
      return window.globalCartCsrfToken;
    }
    return '';
  }

  function setCsrfToken(token) {
    if (typeof token !== 'string' || token === '') return;
    window.KSR_CSRF_TOKEN = token;
    const meta = document.querySelector('meta[name="ksr-csrf-token"]');
    if (meta) {
      meta.setAttribute('content', token);
    }
    try {
      if (typeof globalCartCsrfToken !== 'undefined') {
        globalCartCsrfToken = token;
      }
    } catch (_) {}
  }

  function computeCartCount(serverCount, cartItems) {
    if (typeof serverCount === 'number' && Number.isFinite(serverCount)) {
      return Math.max(0, Math.floor(serverCount));
    }
    const arr = Array.isArray(cartItems)
      ? cartItems
      : cartItems && typeof cartItems === 'object'
        ? Object.values(cartItems)
        : [];
    return arr.reduce(function (sum, item) {
      return sum + (parseInt(item && item.qty, 10) || 0);
    }, 0);
  }

  function syncBadges(serverCount, cartItems) {
    const totalQty = computeCartCount(serverCount, cartItems);
    const badges = document.querySelectorAll(BADGE_SELECTOR);
    badges.forEach(function (el) {
      if (el.id === 'bottomNavCartBadge') {
        el.textContent = String(totalQty);
        el.style.display = totalQty > 0 ? 'flex' : 'none';
      } else if (el.tagName === 'INPUT') {
        el.value = String(totalQty);
      } else {
        el.textContent = String(totalQty);
      }
    });
    return totalQty;
  }

  function pruneLocalStores(removedId, removedName) {
    if (typeof window.localStorage === 'undefined') return;
    const rawRemoved = String(removedId || '').trim();
    const baseRemoved = rawRemoved.split(':')[0];
    const cleanRemovedName = stripVariantSuffix(removedName);
    const fullRemovedName = String(removedName || '').trim().toLowerCase();

    LOCAL_CART_KEYS.forEach(function (key) {
      try {
        const raw = window.localStorage.getItem(key);
        if (!raw) return;
        const parsed = JSON.parse(raw);
        if (!Array.isArray(parsed)) return;

        const next = parsed.filter(function (entry) {
          if (!entry || typeof entry !== 'object') return false;
          const eid = String(
            entry.id ?? entry.product_id ?? entry.productId ?? entry.variantId ?? ''
          ).trim();
          const eBase = eid.split(':')[0];

          if (rawRemoved !== '' && (eid === rawRemoved || (baseRemoved !== '' && eBase === baseRemoved))) {
            return false;
          }

          const entryName = String(
            entry.name || entry.name_en || entry.displayName || entry.nameEn || ''
          ).trim();
          if (entryName !== '') {
            const lowerEntry = entryName.toLowerCase();
            const cleanEntry = stripVariantSuffix(entryName);
            if (
              (fullRemovedName !== '' && lowerEntry === fullRemovedName) ||
              (cleanRemovedName !== '' && cleanEntry === cleanRemovedName)
            ) {
              return false;
            }
          }
          return true;
        });

        if (next.length !== parsed.length) {
          if (next.length === 0) {
            window.localStorage.removeItem(key);
          } else {
            window.localStorage.setItem(key, JSON.stringify(next));
          }
        }
      } catch (e) {
        console.warn('[KSRCart] pruneLocalStores warning for key ' + key + ':', e);
      }
    });
  }

  function clearLocalStores() {
    if (typeof window.localStorage === 'undefined') return;
    LOCAL_CART_KEYS.forEach(function (key) {
      try {
        window.localStorage.removeItem(key);
      } catch (_) {}
    });
  }

  function buildLockKey(id, variant, store) {
    return (
      String(id || '').trim() +
      '|' +
      String(variant || '').trim().toLowerCase() +
      '|' +
      String(store || '').trim().toLowerCase()
    );
  }

  function buildClickIdempotencyKey(lockKey, payload) {
    if (payload && payload.idempotency_key) {
      return String(payload.idempotency_key).trim().slice(0, 64);
    }
    const ev = (payload && payload.event) || (typeof window !== 'undefined' ? window.event : null);
    if (ev && typeof ev.timeStamp === 'number' && ev.timeStamp > 0) {
      return 'kc_' + shortHash(lockKey) + '_' + Math.round(ev.timeStamp).toString(36);
    }
    _idempotencySeq = (_idempotencySeq + 1) % 46656;
    return 'kc_' + shortHash(lockKey) + '_' + Date.now().toString(36) + _idempotencySeq.toString(36);
  }

  function syncSharedState(data) {
    if (!data || typeof data !== 'object') return;
    if (data.csrf_token) {
      setCsrfToken(data.csrf_token);
    }
    const cartArr = Array.isArray(data.cart)
      ? data.cart
      : data.cart && typeof data.cart === 'object'
        ? Object.values(data.cart)
        : null;

    if (cartArr !== null) {
      window.__ksrLastCartState = data;
      window.__ksrCartHydrated = true;
      _hydratedOnce = true;
      if (typeof window.cart !== 'undefined') {
        window.cart = cartArr;
      }
      try {
        if (typeof globalCart !== 'undefined') {
          globalCart = cartArr;
        }
      } catch (_) {}
      syncBadges(data.cartCount, cartArr);
    } else if (typeof data.cartCount === 'number') {
      syncBadges(data.cartCount, []);
    }

    try {
      document.dispatchEvent(new CustomEvent('ksr:cart-updated', { detail: data }));
    } catch (_) {}
  }

  function add(rawPayload) {
    const payload = rawPayload && typeof rawPayload === 'object' ? rawPayload : { id: rawPayload };
    const id = String(payload.id ?? payload.product_id ?? '').trim();
    if (!id) {
      return Promise.resolve({ success: false, error: 'Invalid product ID.' });
    }

    const qtyNum = parseInt(payload.qty ?? payload.quantity ?? 1, 10);
    const qty = Number.isFinite(qtyNum) && qtyNum > 0 ? Math.min(999, qtyNum) : 1;
    const variant = payload.variant !== undefined && payload.variant !== null ? String(payload.variant).trim() : '';
    const store = String(payload.store ?? payload.storeName ?? payload.sourceKey ?? '').trim();
    const lockKey = buildLockKey(id, variant, store);
    const btn = payload.button || payload.btn || null;

    // In-flight lock & same-click duplicate protection
    if (_inFlight.has(lockKey) || (btn && btn.dataset && btn.dataset.ksrAddBusy === '1')) {
      return Promise.resolve({
        success: false,
        in_flight: true,
        duplicate: true
      });
    }

    const ev = payload.event || (typeof window !== 'undefined' ? window.event : null);
    const evStamp = ev && typeof ev.timeStamp === 'number' && ev.timeStamp > 0 ? Math.round(ev.timeStamp) : 0;
    if (evStamp > 0) {
      const prev = _recentLocks.get(lockKey);
      if (prev && prev.stamp === evStamp) {
        return Promise.resolve({
          success: false,
          in_flight: true,
          duplicate: true
        });
      }
      _recentLocks.set(lockKey, { stamp: evStamp, ts: Date.now() });
      if (_recentLocks.size > 40) {
        const cutoff = Date.now() - 5000;
        _recentLocks.forEach(function (val, k) {
          if (val.ts < cutoff) _recentLocks.delete(k);
        });
      }
    }

    const idempotencyKey = buildClickIdempotencyKey(lockKey, payload);
    const startedAt = Date.now();
    _inFlight.add(lockKey);

    let wasDisabled = false;
    if (btn && btn.dataset) {
      wasDisabled = !!btn.disabled;
      btn.dataset.ksrAddBusy = '1';
      btn.disabled = true;
    }

    const formData = new FormData();
    formData.append('id', id);
    formData.append('qty', String(qty));
    if (variant !== '') formData.append('variant', variant);
    if (payload.name !== undefined && payload.name !== null && String(payload.name).trim() !== '') {
      formData.append('name', String(payload.name).trim());
    }
    if (payload.kn !== undefined && payload.kn !== null && String(payload.kn).trim() !== '') {
      formData.append('kn', String(payload.kn).trim());
    }
    if (payload.image !== undefined && payload.image !== null && String(payload.image).trim() !== '') {
      formData.append('image', String(payload.image).trim());
    }
    if (payload.price !== undefined && payload.price !== null && payload.price !== '') {
      const priceNum = Number(payload.price);
      if (Number.isFinite(priceNum) && priceNum > 0) {
        formData.append('price', String(priceNum));
      }
    }
    if (store !== '') formData.append('store', store);
    formData.append('idempotency_key', idempotencyKey);

    const csrf = getCsrfToken();
    if (csrf !== '') {
      formData.append('csrf_token', csrf);
    }

    const headers = {
      'X-Requested-With': 'XMLHttpRequest',
      'X-Idempotency-Key': idempotencyKey
    };
    if (csrf !== '') {
      headers['X-CSRF-Token'] = csrf;
    }

    return fetch('/add_cart.php', {
      method: 'POST',
      body: formData,
      credentials: 'same-origin',
      headers: headers
    })
      .then(function (res) {
        return res.text().then(function (text) {
          const data = parseJsonSafely(text);
          if (data && typeof data === 'object') {
            return data;
          }
          return {
            success: false,
            error: res.ok ? 'Invalid server response.' : 'Request failed (' + res.status + ').'
          };
        });
      })
      .then(function (data) {
        if (data && data.csrf_token) {
          setCsrfToken(data.csrf_token);
        }
        if (data && data.success) {
          syncSharedState(data);
          if (payload.openDrawer === true && typeof window.openCartDrawer === 'function') {
            window.openCartDrawer();
          } else if (!payload.skipGlobalRefresh && typeof window.loadGlobalCart === 'function') {
            window.loadGlobalCart();
          }
        }
        return data;
      })
      .catch(function (err) {
        console.error('[KSRCart] add error:', err);
        return { success: false, error: 'Could not reach the cart. Please try again.' };
      })
      .finally(function () {
        _inFlight.delete(lockKey);
        if (btn && btn.dataset) {
          const elapsed = Date.now() - startedAt;
          const remainingCooldown = Math.max(0, 320 - elapsed);
          setTimeout(function () {
            btn.disabled = wasDisabled;
            delete btn.dataset.ksrAddBusy;
          }, remainingCooldown);
        }
      });
  }

  function update(action, id, qty) {
    const act = String(action || 'update').trim().toLowerCase();
    const itemId = String(id || '').trim();
    const formData = new FormData();
    formData.append('action', act);
    if (itemId !== '') formData.append('id', itemId);
    if (qty !== undefined && qty !== null) formData.append('qty', String(qty));

    const csrf = getCsrfToken();
    if (csrf !== '') formData.append('csrf_token', csrf);

    const headers = { 'X-Requested-With': 'XMLHttpRequest' };
    if (csrf !== '') headers['X-CSRF-Token'] = csrf;

    return fetch('/update_cart.php', {
      method: 'POST',
      body: formData,
      credentials: 'same-origin',
      headers: headers
    })
      .then(function (res) {
        return res.text().then(function (text) {
          return parseJsonSafely(text) || { success: false, error: 'Invalid server response.' };
        });
      })
      .then(function (data) {
        if (data && data.csrf_token) setCsrfToken(data.csrf_token);
        if (data && data.success) {
          if (act === 'clear' || act === 'empty' || act === 'clear_cart') {
            clearLocalStores();
          } else if (act === 'remove' || act === 'delete' || (qty !== undefined && Number(qty) <= 0)) {
            pruneLocalStores(itemId, '');
          }
          syncSharedState(data);
          if (typeof window.loadGlobalCart === 'function') {
            window.loadGlobalCart();
          }
        }
        return data;
      })
      .catch(function (err) {
        console.error('[KSRCart] update error:', err);
        return { success: false, error: 'Could not update cart.' };
      });
  }

  function badgesLookStaleOrOutOfSync() {
    const badges = Array.from(document.querySelectorAll(BADGE_SELECTOR));
    if (badges.length === 0) return false;
    const values = new Set();
    for (let i = 0; i < badges.length; i++) {
      const txt = (badges[i].textContent || '').trim();
      if (txt === '' || Number.isNaN(parseInt(txt, 10))) {
        return true;
      }
      values.add(String(parseInt(txt, 10)));
    }
    return values.size > 1;
  }

  function hydrateFromServer(force) {
    const badges = document.querySelectorAll(BADGE_SELECTOR);
    if (!force && badges.length === 0) {
      return Promise.resolve(null);
    }
    if (!force && _hydratedOnce && !badgesLookStaleOrOutOfSync()) {
      return Promise.resolve(window.__ksrLastCartState || null);
    }
    if (_hydratePromise) {
      return _hydratePromise;
    }

    _hydratePromise = fetch('/update_cart.php?action=get', {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(function (res) {
        return res.text();
      })
      .then(function (text) {
        const data = parseJsonSafely(text);
        if (data && data.success) {
          syncSharedState(data);
        }
        return data;
      })
      .catch(function (err) {
        console.warn('[KSRCart] hydrateFromServer error:', err);
        return null;
      })
      .finally(function () {
        _hydratePromise = null;
      });

    return _hydratePromise;
  }

  function isBusy(id, variant, store) {
    if (id === undefined) {
      return _inFlight.size > 0;
    }
    return _inFlight.has(buildLockKey(id, variant, store));
  }

  document.addEventListener('DOMContentLoaded', function () {
    const badges = document.querySelectorAll(BADGE_SELECTOR);
    if (badges.length === 0) return;

    // Avoid firing duplicate GET when cart-drawer.php already loads globalCart on DOMContentLoaded,
    // unless badges are stale/disagreeing.
    const hasGlobalDrawer = !!document.getElementById('globalCartSidebar');
    if (hasGlobalDrawer && !badgesLookStaleOrOutOfSync()) {
      return;
    }
    hydrateFromServer(false);
  });

  window.addEventListener('pageshow', function (event) {
    if (event && event.persisted && document.querySelectorAll(BADGE_SELECTOR).length > 0) {
      hydrateFromServer(true);
    }
  });

  window.KSRCart = {
    __initialized: true,
    LOCAL_CART_KEYS: LOCAL_CART_KEYS,
    add: add,
    update: update,
    remove: function (id) {
      return update('remove', id, 0);
    },
    clear: function () {
      return update('clear', '', 0);
    },
    hydrateFromServer: hydrateFromServer,
    syncBadges: syncBadges,
    pruneLocalStores: pruneLocalStores,
    clearLocalStores: clearLocalStores,
    getCsrfToken: getCsrfToken,
    setCsrfToken: setCsrfToken,
    isBusy: isBusy
  };

  // Fallback shim usable by index.php and Wave 3 category pages
  window.ksrUnifiedAddToCart = function (payloadOrId, name, price, image, kn, extra) {
    if (payloadOrId && typeof payloadOrId === 'object') {
      return window.KSRCart.add(payloadOrId);
    }
    const payload = Object.assign(
      {
        id: payloadOrId,
        name: name || '',
        price: price,
        image: image || '',
        kn: kn || ''
      },
      extra && typeof extra === 'object' ? extra : {}
    );
    return window.KSRCart.add(payload);
  };
})(window, document);
