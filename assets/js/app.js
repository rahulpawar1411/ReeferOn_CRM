/**
 * ReeferON CRM – shared front-end helpers
 *
 * Loaded on every page (see includes/footer.php).
 * Handles:
 * - Full-page loading overlay
 * - India +91 phone inputs (10 digits only)
 * - Right-side Filters drawer
 * - Dashboard Global Search live suggestions
 * - Inactive / Active confirm popup (type the confirm word)
 * - Click-to-open option popup (Vehicle Type)
 * - Top-right success toasts
 *
 * List pages use server-side Prev / Next pagination (PHP).
 * Optional data-lazy tables can still append rows via AJAX.
 */
(function () {
  var loaderEl = null;
  var lazyBusy = false;

  // --- Loading overlay ---
  function loader() {
    if (!loaderEl) {
      loaderEl = document.getElementById('app-loader');
    }
    return loaderEl;
  }

  function showLoader(message) {
    var el = loader();
    if (!el) return;
    var text = el.querySelector('.app-loader-text');
    if (text) {
      text.textContent = message || 'Loading…';
    }
    el.hidden = false;
    document.body.classList.add('is-loading');
  }

  function hideLoader() {
    var el = loader();
    if (!el) return;
    el.hidden = true;
    document.body.classList.remove('is-loading');
  }

  window.CRM = window.CRM || {};
  window.CRM.showLoader = showLoader;
  window.CRM.hideLoader = hideLoader;

  // Ask "Are you sure?" when a link/button has data-confirm="..."
  function bindConfirm() {
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
      el.addEventListener('click', function (e) {
        var msg = el.getAttribute('data-confirm') || 'Are you sure?';
        if (!window.confirm(msg)) {
          e.preventDefault();
        }
      });
    });
  }

  // Show loader when user clicks a sidebar link or submits a normal form
  function bindNavLoader() {
    document.querySelectorAll('.sidebar nav a, a.brand').forEach(function (a) {
      a.addEventListener('click', function (e) {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || a.target === '_blank') {
          return;
        }
        showLoader('Loading…');
      });
    });

    document.querySelectorAll('form').forEach(function (form) {
      form.addEventListener('submit', function () {
        // Skip if already handled as lazy; still show loader for normal submits
        if (form.classList.contains('js-no-loader')) return;
        // Don't show loader when required-field validation blocked submit
        if (form.hasAttribute('novalidate') && typeof form.checkValidity === 'function' && !form.checkValidity()) {
          return;
        }
        if (form.querySelector('.field-invalid')) return;
        showLoader(form.getAttribute('data-loading-text') || 'Loading…');
      });
    });
  }

  // --- Optional lazy tables (data-lazy="1"); most lists use Prev / Next ---
  function updatePager(pager, data) {
    pager.dataset.page = String(data.page);
    pager.dataset.pages = String(data.pages);
    pager.dataset.total = String(data.total);
    var fromEl = pager.querySelector('.js-lazy-from');
    var toEl = pager.querySelector('.js-lazy-to');
    var totalEl = pager.querySelector('.js-lazy-total');
    if (fromEl) fromEl.textContent = '1';
    if (toEl) toEl.textContent = String(data.to);
    if (totalEl) totalEl.textContent = String(data.total);

    if (!data.has_more) {
      pager.dataset.nextUrl = '';
      var btn = pager.querySelector('.js-lazy-more');
      var sentinel = pager.querySelector('.js-lazy-sentinel');
      var links = pager.querySelector('.pagination-links');
      if (btn) btn.remove();
      if (sentinel) sentinel.remove();
      if (links) links.remove();
      var info = pager.querySelector('.js-lazy-info');
      if (info) {
        info.textContent =
          'Showing 1–' + data.to + ' of ' + data.total + ' (' + data.per_page + ' per page)';
      }
    } else {
      pager.dataset.nextUrl = data.next_url || '';
    }
  }

  function loadMore(table, pager, manual) {
    if (lazyBusy) return;
    var nextUrl = pager.getAttribute('data-next-url');
    if (!nextUrl) return;

    lazyBusy = true;
    table.classList.add('is-lazy-loading');
    showLoader(manual ? 'Loading more…' : 'Loading…');

    fetch(nextUrl, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
      .then(function (res) {
        if (!res.ok) throw new Error('Load failed');
        return res.json();
      })
      .then(function (data) {
        if (!data || !data.ok) throw new Error((data && data.error) || 'Load failed');
        var tbody = table.tBodies[0] || table.querySelector('tbody');
        if (tbody && data.rows_html) {
          tbody.insertAdjacentHTML('beforeend', data.rows_html);
        }
        updatePager(pager, data);
      })
      .catch(function () {
        // Keep UI usable so the user can retry
        alert('Could not load more rows. Please try again.');
      })
      .finally(function () {
        lazyBusy = false;
        table.classList.remove('is-lazy-loading');
        hideLoader();
      });
  }

  function bindLazyTables() {
    document.querySelectorAll('table.data[data-lazy="1"]').forEach(function (table) {
      var wrap = table.closest('.card') || table.parentElement;
      if (!wrap) return;
      var pager = wrap.querySelector('.js-lazy-pager');
      if (!pager) return;

      var btn = pager.querySelector('.js-lazy-more');
      if (btn) {
        btn.addEventListener('click', function () {
          loadMore(table, pager, true);
        });
      }

      var sentinel = pager.querySelector('.js-lazy-sentinel');
      if (sentinel && 'IntersectionObserver' in window) {
        var io = new IntersectionObserver(
          function (entries) {
            entries.forEach(function (entry) {
              if (entry.isIntersecting && pager.getAttribute('data-next-url')) {
                loadMore(table, pager, false);
              }
            });
          },
          { root: null, rootMargin: '120px', threshold: 0 }
        );
        io.observe(sentinel);
      }
    });
  }

  // --- Phone fields: force exactly 10 digits (ignore +91 / leading 0) ---
  function bindPhoneInputs() {
    document.querySelectorAll('input.js-phone-10').forEach(function (input) {
      input.setAttribute('maxlength', '10');
      input.setAttribute('inputmode', 'numeric');
      input.addEventListener('input', function () {
        var digits = (input.value || '').replace(/\D+/g, '').slice(0, 10);
        if (input.value !== digits) {
          input.value = digits;
        }
      });
      input.addEventListener('paste', function (e) {
        e.preventDefault();
        var text = (e.clipboardData || window.clipboardData).getData('text') || '';
        var digits = text.replace(/\D+/g, '');
        if (digits.indexOf('91') === 0 && digits.length >= 12) {
          digits = digits.slice(2);
        }
        if (digits.charAt(0) === '0' && digits.length === 11) {
          digits = digits.slice(1);
        }
        input.value = digits.slice(0, 10);
      });
      input.addEventListener('keypress', function (e) {
        if (e.ctrlKey || e.metaKey || e.altKey || e.key.length !== 1) return;
        if (!/[0-9]/.test(e.key)) {
          e.preventDefault();
        }
      });
    });
  }

  // --- GSTIN / PAN: letter slots = A–Z only, digit slots = 0–9 only ---
  // PAN mask:  AAAAA9999A
  // GSTIN mask: 99AAAAA9999A*Z*  (* = letter or digit; 13th char fixed Z)
  function bindTaxIdInputs() {
    function applyTaxMask(raw, mask) {
      var src = String(raw || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
      var out = '';
      var si = 0;
      for (var mi = 0; mi < mask.length && si < src.length; mi++) {
        var rule = mask.charAt(mi);
        var ch = src.charAt(si);
        if (rule === 'A') {
          if (/[A-Z]/.test(ch)) {
            out += ch;
            si++;
          } else {
            si++;
            mi--;
          }
        } else if (rule === '9') {
          if (/[0-9]/.test(ch)) {
            out += ch;
            si++;
          } else {
            si++;
            mi--;
          }
        } else if (rule === '*') {
          out += ch;
          si++;
        } else if (rule === 'Z') {
          if (ch === 'Z') {
            out += 'Z';
            si++;
          } else {
            out += 'Z';
          }
        }
      }
      // Auto-fill fixed Z when user reaches that slot
      if (mask.charAt(out.length) === 'Z') {
        out += 'Z';
      }
      return out.slice(0, mask.length);
    }

    function charAllowedAt(mask, pos, ch) {
      var rule = mask.charAt(pos);
      if (!rule) return false;
      ch = String(ch).toUpperCase();
      if (rule === 'A') return /[A-Z]/.test(ch);
      if (rule === '9') return /[0-9]/.test(ch);
      if (rule === '*') return /[A-Z0-9]/.test(ch);
      if (rule === 'Z') return ch === 'Z';
      return false;
    }

    function bindTax(selector, mask) {
      document.querySelectorAll(selector).forEach(function (input) {
        input.setAttribute('maxlength', String(mask.length));
        input.addEventListener('input', function () {
          var cleaned = applyTaxMask(input.value, mask);
          if (input.value !== cleaned) {
            input.value = cleaned;
          }
        });
        input.addEventListener('paste', function (e) {
          e.preventDefault();
          var text = (e.clipboardData || window.clipboardData).getData('text') || '';
          input.value = applyTaxMask(text, mask);
        });
        input.addEventListener('keypress', function (e) {
          if (e.ctrlKey || e.metaKey || e.altKey || e.key.length !== 1) return;
          var pos = input.selectionStart != null ? input.selectionStart : (input.value || '').length;
          if (!charAllowedAt(mask, pos, e.key)) {
            e.preventDefault();
          }
        });
      });
    }
    bindTax('input.js-gstin', '99AAAAA9999A*Z*');
    bindTax('input.js-pan', 'AAAAA9999A');
  }

  // --- Filters drawer (slides in from the right) ---
  function openFilterFlip(id) {
    var panel = document.getElementById(id);
    if (!panel) return;
    document.querySelectorAll('.filter-flip.open').forEach(function (p) {
      p.classList.remove('open');
      p.setAttribute('aria-hidden', 'true');
    });
    document.querySelectorAll('.filter-flip-backdrop').forEach(function (b) {
      b.hidden = true;
    });
    panel.classList.add('open');
    panel.setAttribute('aria-hidden', 'false');
    document.querySelectorAll('.filter-flip-backdrop[data-filter-target="' + id + '"]').forEach(function (b) {
      b.hidden = false;
    });
    document.body.classList.add('filter-flip-open');
  }

  function closeFilterFlip(id) {
    var panel = id ? document.getElementById(id) : null;
    if (panel) {
      panel.classList.remove('open');
      panel.setAttribute('aria-hidden', 'true');
      document.querySelectorAll('.filter-flip-backdrop[data-filter-target="' + id + '"]').forEach(function (b) {
        b.hidden = true;
      });
    } else {
      document.querySelectorAll('.filter-flip.open').forEach(function (p) {
        p.classList.remove('open');
        p.setAttribute('aria-hidden', 'true');
      });
      document.querySelectorAll('.filter-flip-backdrop').forEach(function (b) {
        b.hidden = true;
      });
    }
    if (!document.querySelector('.filter-flip.open')) {
      document.body.classList.remove('filter-flip-open');
    }
  }

  function bindFilterFlip() {
    document.querySelectorAll('.js-filter-open').forEach(function (btn) {
      btn.addEventListener('click', function () {
        openFilterFlip(btn.getAttribute('data-filter-target'));
      });
    });
    document.querySelectorAll('.js-filter-close, .js-filter-backdrop').forEach(function (el) {
      el.addEventListener('click', function () {
        closeFilterFlip(el.getAttribute('data-filter-target'));
      });
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeFilterFlip();
    });
  }

  // Excel: require From + To dates in the export URL (set via Filters → Apply)
  function bindExportExcel() {
    document.querySelectorAll('.js-export-excel').forEach(function (a) {
      a.addEventListener('click', function (e) {
        var fromParam = a.getAttribute('data-from-param') || 'date_from';
        var toParam = a.getAttribute('data-to-param') || 'date_to';
        var href;
        try {
          href = new URL(a.href, window.location.origin);
        } catch (err) {
          return;
        }
        var from = (href.searchParams.get(fromParam) || '').trim();
        var to = (href.searchParams.get(toParam) || '').trim();
        if (!from || !to) {
          e.preventDefault();
          alert('Select From and To dates in Filters, click Apply Filters, then click Excel (CSV).');
          var openBtn = document.querySelector('.js-filter-open');
          if (openBtn) {
            openFilterFlip(openBtn.getAttribute('data-filter-target'));
          }
        }
      });
    });
  }

  // Live search beside Filters button — typing updates ?q= and reloads list
  function bindLiveSearch() {
    var FOCUS_KEY = 'crmLiveSearchFocus';

    // After reload: put cursor back in the search box
    try {
      var saved = sessionStorage.getItem(FOCUS_KEY);
      if (saved) {
        sessionStorage.removeItem(FOCUS_KEY);
        var info = JSON.parse(saved);
        var restore = document.querySelector(
          '.js-live-search[data-param="' + (info.param || 'q') + '"]'
        );
        if (restore) {
          // Keep what user typed if server echoed a trimmed value
          if (typeof info.value === 'string') {
            restore.value = info.value;
          }
          restore.focus();
          var pos = typeof info.caret === 'number' ? info.caret : restore.value.length;
          try {
            restore.setSelectionRange(pos, pos);
          } catch (err) {
            // some input types may not support selection
          }
        }
      }
    } catch (e) {
      // ignore storage errors
    }

    document.querySelectorAll('.js-live-search').forEach(function (input) {
      var timer = null;
      var param = input.getAttribute('data-param') || 'q';
      var lastSent = (input.value || '').trim();

      function applySearch() {
        var raw = input.value || '';
        var val = raw.trim();
        // Skip reload if search text did not change
        if (val === lastSent) {
          return;
        }
        lastSent = val;

        var url = new URL(window.location.href);
        if (val === '') {
          url.searchParams.delete(param);
        } else {
          url.searchParams.set(param, val);
        }
        url.searchParams.delete('page'); // reset to first page on new search

        try {
          sessionStorage.setItem(
            FOCUS_KEY,
            JSON.stringify({
              param: param,
              value: raw,
              caret: input.selectionStart != null ? input.selectionStart : raw.length,
            })
          );
        } catch (err) {
          // ignore
        }

        showLoader('Searching…');
        window.location.href = url.toString();
      }

      input.addEventListener('input', function () {
        if (timer) clearTimeout(timer);
        timer = setTimeout(applySearch, 400);
      });

      input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          if (timer) clearTimeout(timer);
          applySearch();
        }
      });
    });
  }

  // --- Dashboard Global Search: suggestions while typing ---
  function escapeHtml(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function bindGlobalSearchSuggest() {
    var wrap = document.querySelector('.global-search-wrap');
    if (!wrap) return;
    var input = wrap.querySelector('.global-search-input');
    var box = wrap.querySelector('.global-search-suggest');
    var url = wrap.getAttribute('data-suggest-url');
    if (!input || !box || !url) return;

    var timer = null;
    var seq = 0;
    var active = -1;
    var items = [];

    function setExpanded(open) {
      input.setAttribute('aria-expanded', open ? 'true' : 'false');
      box.hidden = !open;
    }

    function hide() {
      active = -1;
      items = [];
      box.innerHTML = '';
      setExpanded(false);
    }

    function markActive(idx) {
      active = idx;
      var nodes = box.querySelectorAll('.gs-item');
      nodes.forEach(function (n, i) {
        n.classList.toggle('is-active', i === active);
      });
    }

    function render(list, q, moreUrl) {
      items = list || [];
      active = -1;
      if (!q || q.length < 2) {
        hide();
        return;
      }
      if (!items.length) {
        box.innerHTML = '<div class="gs-empty">No matches for “' + escapeHtml(q) + '”</div>';
        setExpanded(true);
        return;
      }
      var html = items
        .map(function (it, i) {
          return (
            '<a class="gs-item" role="option" href="' +
            escapeHtml(it.url) +
            '" data-idx="' +
            i +
            '">' +
            '<div class="gs-item-top">' +
            '<span class="gs-type">' +
            escapeHtml(it.type) +
            '</span>' +
            '<span class="gs-label">' +
            escapeHtml(it.label) +
            '</span>' +
            '</div>' +
            (it.sub
              ? '<div class="gs-sub">' + escapeHtml(it.sub) + '</div>'
              : '') +
            '</a>'
          );
        })
        .join('');
      if (moreUrl) {
        html +=
          '<div class="gs-footer"><a href="' +
          escapeHtml(moreUrl) +
          '">See all results →</a></div>';
      }
      box.innerHTML = html;
      setExpanded(true);
    }

    function fetchSuggest(q) {
      var my = ++seq;
      fetch(url + '?q=' + encodeURIComponent(q), {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      })
        .then(function (res) {
          if (!res.ok) throw new Error('fail');
          return res.json();
        })
        .then(function (data) {
          if (my !== seq) return;
          if (!data || !data.ok) {
            hide();
            return;
          }
          render(data.items || [], data.q || q, data.more_url || '');
        })
        .catch(function () {
          if (my === seq) hide();
        });
    }

    input.addEventListener('input', function () {
      var q = (input.value || '').trim();
      if (timer) clearTimeout(timer);
      if (q.length < 2) {
        hide();
        return;
      }
      timer = setTimeout(function () {
        fetchSuggest(q);
      }, 180);
    });

    input.addEventListener('keydown', function (e) {
      if (box.hidden) return;
      var nodes = box.querySelectorAll('.gs-item');
      if (!nodes.length) {
        if (e.key === 'Escape') hide();
        return;
      }
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        markActive(active < nodes.length - 1 ? active + 1 : 0);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        markActive(active > 0 ? active - 1 : nodes.length - 1);
      } else if (e.key === 'Enter' && active >= 0 && nodes[active]) {
        e.preventDefault();
        showLoader('Opening…');
        window.location.href = nodes[active].getAttribute('href');
      } else if (e.key === 'Escape') {
        e.preventDefault();
        hide();
      }
    });

    box.addEventListener('mousedown', function (e) {
      var a = e.target.closest('.gs-item');
      if (a) {
        e.preventDefault();
        showLoader('Opening…');
        window.location.href = a.getAttribute('href');
      }
    });

    input.addEventListener('blur', function () {
      setTimeout(hide, 140);
    });

    input.addEventListener('focus', function () {
      var q = (input.value || '').trim();
      if (q.length >= 2) fetchSuggest(q);
    });
  }

  // --- Top-right success toast (auto-closes in 5s) ---
  // Undo button appears only when flash() included an undo token (Inactive ↔ Active).
  function toastTitles(action) {
    if (action === 'create') return 'Created';
    if (action === 'edit') return 'Updated';
    if (action === 'delete') return 'Inactive'; // soft status; action key remains "delete"
    if (action === 'activate') return 'Active';
    if (action === 'login') return 'Welcome';
    return 'Saved';
  }

  function showToast(opts) {
    var host = document.getElementById('toast-host');
    if (!host) return;

    var action = (opts && opts.action) || '';
    var message = (opts && opts.message) || '';
    var undoInfo = opts && opts.undo && opts.undo.token && opts.undo.api ? opts.undo : null;
    var showUndo = !!undoInfo;

    var el = document.createElement('div');
    el.className = 'toast' + (action ? ' toast-action-' + action : '');
    el.innerHTML =
      '<div class="toast-body">' +
      '<div class="toast-icon">' + (action === 'delete' ? '!' : '✓') + '</div>' +
      '<div class="toast-text">' +
      '<p class="toast-title">' + escapeHtml(toastTitles(action)) + '</p>' +
      '<p class="toast-msg">' + escapeHtml(message) + '</p>' +
      '</div>' +
      '<div class="toast-actions">' +
      (showUndo ? '<button type="button" class="toast-undo" data-toast-undo>Undo</button>' : '') +
      '<button type="button" class="toast-close" data-toast-close aria-label="Close">&times;</button>' +
      '</div>' +
      '</div>' +
      '<div class="toast-timer"><span></span></div>';

    host.appendChild(el);

    var closed = false;
    function closeToast() {
      if (closed) return;
      closed = true;
      el.classList.add('is-leaving');
      setTimeout(function () {
        if (el.parentNode) el.parentNode.removeChild(el);
      }, 180);
    }

    var timer = setTimeout(function () {
      closeToast();
    }, 5000);

    el.querySelector('[data-toast-close]').addEventListener('click', function () {
      clearTimeout(timer);
      closeToast();
    });
    var undoBtn = el.querySelector('[data-toast-undo]');
    if (undoBtn && undoInfo) {
      undoBtn.addEventListener('click', function () {
        clearTimeout(timer);
        undoBtn.disabled = true;
        undoBtn.textContent = '…';
        fetch(undoInfo.api, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
          body: JSON.stringify({ token: undoInfo.token })
        }).then(function (r) { return r.json().then(function (data) { return { okHttp: r.ok, data: data }; }); })
          .then(function (res) {
            if (!res.data || !res.data.ok) {
              undoBtn.disabled = false;
              undoBtn.textContent = 'Undo';
              var msg = el.querySelector('.toast-msg');
              if (msg) msg.textContent = (res.data && res.data.error) || 'Undo failed.';
              return;
            }
            var title = el.querySelector('.toast-title');
            var msg = el.querySelector('.toast-msg');
            if (title) title.textContent = 'Undone';
            if (msg) msg.textContent = res.data.message || 'Restored.';
            undoBtn.remove();
            setTimeout(function () {
              if (res.data.redirect) {
                window.location.href = res.data.redirect;
              } else {
                window.location.reload();
              }
            }, 450);
          }).catch(function () {
            undoBtn.disabled = false;
            undoBtn.textContent = 'Undo';
            var msg = el.querySelector('.toast-msg');
            if (msg) msg.textContent = 'Undo failed. Try again.';
          });
      });
    }
  }

  function bindToasts() {
    var host = document.getElementById('toast-host');
    if (!host) return;
    var raw = host.getAttribute('data-flash');
    if (!raw || raw === 'null' || raw === '') return;
    try {
      var data = JSON.parse(raw);
      if (data && data.message) {
        showToast(data);
      }
    } catch (e) {
      // ignore bad payload
    }
    host.removeAttribute('data-flash');
  }

  window.CRM = window.CRM || {};
  window.CRM.showToast = showToast;

  // --- Click field to open a small option popup ---
  function bindChoicePopups() {
    function closeAll() {
      document.querySelectorAll('.js-choice-popup').forEach(function (pop) {
        pop.hidden = true;
      });
      document.body.classList.remove('choice-popup-open');
    }

    document.addEventListener('click', function (e) {
      var openBtn = e.target.closest('.js-choice-open');
      if (openBtn) {
        e.preventDefault();
        var field = openBtn.closest('.js-choice-field');
        var pop = field && field.querySelector('.js-choice-popup');
        if (!pop) return;
        var wasOpen = !pop.hidden;
        closeAll();
        if (!wasOpen) {
          pop.hidden = false;
          document.body.classList.add('choice-popup-open');
        }
        return;
      }

      var opt = e.target.closest('.js-choice-option');
      if (opt) {
        e.preventDefault();
        var picked = opt.closest('.js-choice-field');
        if (!picked) return;
        var value = opt.getAttribute('data-value') || '';
        var input = picked.querySelector('input[type="hidden"]');
        var label = picked.querySelector('.js-choice-label');
        if (input) input.value = value;
        if (label) label.textContent = value !== '' ? opt.textContent.trim() : 'Select';
        picked.querySelectorAll('.js-choice-option').forEach(function (btn) {
          btn.classList.toggle('is-selected', btn === opt);
        });
        closeAll();
        return;
      }

      if (e.target.closest('.js-choice-close') || e.target.classList.contains('js-choice-popup')) {
        e.preventDefault();
        closeAll();
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeAll();
    });
  }

  // --- Vehicle section: add or remove Type / Capacity / Qty rows ---
  function resetVehicleRow(row) {
    row.querySelectorAll('input, select').forEach(function (input) {
      input.value = '';
      input.removeAttribute('id');
    });
    row.querySelectorAll('[id]').forEach(function (el) {
      el.removeAttribute('id');
    });
    var label = row.querySelector('.js-choice-label');
    if (label) label.textContent = 'Select';
    row.querySelectorAll('.js-choice-option').forEach(function (btn, index) {
      btn.classList.toggle('is-selected', index === 0);
    });
  }

  function bindCustomerTypeRemark() {
    var select = document.getElementById('customer_type');
    var wrap = document.querySelector('.js-customer-type-remark');
    if (!select || !wrap) return;

    function sync() {
      var isOther = (select.value || '') === 'Other';
      wrap.hidden = !isOther;
      if (!isOther) {
        var input = wrap.querySelector('input[name="customer_type_remark"]');
        if (input) input.value = '';
      }
    }

    select.addEventListener('change', sync);
    sync();
  }

  function bindServiceSubtypeBoxes() {
    var select = document.getElementById('service_required');
    if (!select) return;

    var transportBoxes = document.querySelectorAll('.js-transportation-type-box');
    var storageBoxes = document.querySelectorAll('.js-storage-type-box');
    var fileBoxes = document.querySelectorAll('.js-service-file-box');
    if (!transportBoxes.length && !storageBoxes.length && !fileBoxes.length) return;

    var templateBase = '';
    var sampleLink = document.querySelector('.js-service-template-link');
    if (sampleLink && sampleLink.href) {
      try {
        var u = new URL(sampleLink.href, window.location.href);
        u.search = '';
        templateBase = u.pathname;
      } catch (err) {
        templateBase = '';
      }
    }

    function clearChecks(box, optSelector) {
      box.querySelectorAll(optSelector).forEach(function (cb) {
        cb.checked = false;
      });
    }

    function syncFileInputs() {
      document.querySelectorAll('.service-sub-box').forEach(function (box) {
        var disabled = !!box.hidden;
        box.querySelectorAll('input[type="file"]').forEach(function (inp) {
          inp.disabled = disabled;
        });
      });
    }

    function syncTemplateLink(box, serviceName) {
      var wrap = box.querySelector('.service-file-upload');
      var link = box.querySelector('.js-service-template-link');
      var missing = box.querySelector('.js-service-template-missing');
      var nameEl = box.querySelector('.js-service-template-name');
      if (nameEl) nameEl.textContent = serviceName;
      if (wrap) wrap.setAttribute('data-service', serviceName);

      var available = ((wrap && wrap.getAttribute('data-template-services')) || '')
        .split('|')
        .filter(Boolean);
      var hasTpl = available.indexOf(serviceName) !== -1;

      if (link) {
        if (templateBase) {
          link.href = templateBase + '?service=' + encodeURIComponent(serviceName);
        }
        link.hidden = !hasTpl;
      }
      if (missing) missing.hidden = hasTpl;
    }

    function sync() {
      var value = select.value || '';
      var isTransport = value === 'Transportation';
      var isStorage = value === 'Storage';
      var isOtherService = value !== '' && !isTransport && !isStorage;

      transportBoxes.forEach(function (box) {
        box.hidden = !isTransport;
        if (!isTransport) clearChecks(box, '.js-transportation-type-opt');
      });
      storageBoxes.forEach(function (box) {
        box.hidden = !isStorage;
        if (!isStorage) clearChecks(box, '.js-storage-type-opt');
      });
      fileBoxes.forEach(function (box) {
        box.hidden = !isOtherService;
        if (isOtherService) {
          syncTemplateLink(box, value);
        }
      });
      syncFileInputs();
    }

    select.addEventListener('change', sync);
    sync();

    function bindExclusive(optSelector, boxSelector) {
      document.querySelectorAll(optSelector).forEach(function (cb) {
        cb.addEventListener('change', function () {
          if (!cb.checked) return;
          var box = cb.closest(boxSelector);
          if (!box) return;
          box.querySelectorAll(optSelector).forEach(function (other) {
            if (other !== cb) other.checked = false;
          });
        });
      });
    }

    bindExclusive('.js-transportation-type-opt', '.js-transportation-type-box');
    bindExclusive('.js-storage-type-opt', '.js-storage-type-box');
  }

  function bindRequirementCards(prefix) {
    var list = document.querySelector('.js-' + prefix + '-list');
    var tpl = document.getElementById('js-' + prefix + '-template');
    var addBtn = document.querySelector('.js-' + prefix + '-add');
    if (!list || !tpl || !addBtn) return;

    var nameRe = new RegExp(prefix + '\\[\\d+\\]', 'g');

    function reindex() {
      var cards = list.querySelectorAll('.js-' + prefix + '-card');
      cards.forEach(function (card, index) {
        card.setAttribute('data-index', String(index));
        var title = card.querySelector('.tr-card-head strong');
        if (title) title.textContent = 'Requirement #' + (index + 1);
        card.querySelectorAll('[name]').forEach(function (el) {
          var name = el.getAttribute('name') || '';
          el.setAttribute('name', name.replace(nameRe, prefix + '[' + index + ']'));
        });
        var remove = card.querySelector('.js-' + prefix + '-remove');
        if (remove) remove.style.display = index === 0 && cards.length === 1 ? 'none' : '';
      });
    }

    addBtn.addEventListener('click', function () {
      var node = tpl.content.firstElementChild.cloneNode(true);
      list.appendChild(node);
      reindex();
    });

    list.addEventListener('click', function (e) {
      var btn = e.target.closest('.js-' + prefix + '-remove');
      if (!btn) return;
      var card = btn.closest('.js-' + prefix + '-card');
      if (!card) return;
      var cards = list.querySelectorAll('.js-' + prefix + '-card');
      if (cards.length <= 1) return;
      card.remove();
      reindex();
    });

    reindex();
  }

  function bindTransportationRequirementCards() {
    bindRequirementCards('tr');
  }

  function bindStorageRequirementCards() {
    bindRequirementCards('sr');
  }

  function bindVehicleRows() {
    document.querySelectorAll('.js-vehicle-rows').forEach(function (box) {
      var list = box.querySelector('.js-vehicle-list');
      var tpl = box.querySelector('.js-vehicle-template');
      var add = box.querySelector('.js-vehicle-add');
      if (!list || !tpl || !add) return;

      add.addEventListener('click', function () {
        if (list.querySelectorAll('.js-vehicle-row').length >= 20) return;
        var node = tpl.content.firstElementChild.cloneNode(true);
        resetVehicleRow(node);
        list.appendChild(node);
      });

      list.addEventListener('click', function (e) {
        var btn = e.target.closest('.js-vehicle-remove');
        if (!btn || !list.contains(btn)) return;
        e.preventDefault();
        var row = btn.closest('.js-vehicle-row');
        var rows = list.querySelectorAll('.js-vehicle-row');
        if (!row || rows.length <= 1 || row === rows[0]) return;
        row.remove();
      });
    });
  }

  // --- Inactive popup: must type confirm word (default "inactive") ---
  function bindDeleteConfirm() {
    var modal = document.querySelector('.js-delete-modal');
    if (!modal) return;

    document.body.classList.add('delete-modal-open');
    var confirmWord = (modal.getAttribute('data-confirm-word') || 'inactive').toLowerCase();

    function closeDeleteModal() {
      var url = modal.getAttribute('data-cancel-url') || '';
      document.body.classList.remove('delete-modal-open');
      if (url) {
        window.location.href = url;
      } else if (window.history.length > 1) {
        window.history.back();
      } else {
        modal.remove();
      }
    }

    // Close when clicking outside the white popup (on dark backdrop)
    modal.addEventListener('click', function (e) {
      if (e.target === modal) {
        closeDeleteModal();
      }
    });

    // Close icon (×) and Cancel
    modal.querySelectorAll('.js-delete-modal-close').forEach(function (el) {
      el.addEventListener('click', function (e) {
        // Let real Cancel links navigate normally; buttons / × use JS close
        if (el.tagName === 'A' && el.getAttribute('href')) {
          return;
        }
        e.preventDefault();
        closeDeleteModal();
      });
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        closeDeleteModal();
      }
    });

    document.querySelectorAll('.js-delete-confirm-form').forEach(function (form) {
      var input = form.querySelector('.js-delete-confirm-input');
      var btn = form.querySelector('.js-delete-confirm-btn');
      if (!input || !btn) return;

      function sync() {
        var ok = (input.value || '').trim().toLowerCase() === confirmWord;
        btn.disabled = !ok;
      }

      input.addEventListener('input', sync);
      input.addEventListener('keyup', sync);
      sync();

      form.addEventListener('submit', function (e) {
        if ((input.value || '').trim().toLowerCase() !== confirmWord) {
          e.preventDefault();
          input.focus();
          return;
        }
        showLoader('Saving…');
      });
    });
  }

  // Install app — button shows only when the browser offers install
  var deferredInstall = null;

  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferredInstall = e;
    var btn = document.getElementById('install-app-btn');
    if (btn) btn.hidden = false;
  });

  window.addEventListener('appinstalled', function () {
    deferredInstall = null;
    var btn = document.getElementById('install-app-btn');
    if (btn) btn.hidden = true;
  });

  function bindInstallApp() {
    var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (standalone || document.getElementById('install-app-btn')) return;

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'install-app-btn';
    btn.className = 'install-app-btn';
    btn.textContent = 'Install app';
    btn.hidden = !deferredInstall;
    btn.addEventListener('click', function () {
      if (!deferredInstall) return;
      var promptEvent = deferredInstall;
      deferredInstall = null;
      btn.hidden = true;
      promptEvent.prompt();
      promptEvent.userChoice.then(function () {
        deferredInstall = null;
      });
    });
    document.body.appendChild(btn);
  }

  // Mobile sidebar drawer
  function bindMobileNav() {
    var sidebar = document.getElementById('app-sidebar');
    if (!sidebar) return;
    var backdrop = document.querySelector('.js-nav-backdrop');

    function openNav() {
      sidebar.classList.add('is-open');
      document.body.classList.add('nav-open');
      if (backdrop) backdrop.hidden = false;
    }
    function closeNav() {
      sidebar.classList.remove('is-open');
      document.body.classList.remove('nav-open');
      if (backdrop) backdrop.hidden = true;
    }

    document.querySelectorAll('.js-nav-open').forEach(function (btn) {
      btn.addEventListener('click', openNav);
    });
    document.querySelectorAll('.js-nav-close, .js-nav-backdrop').forEach(function (el) {
      el.addEventListener('click', closeNav);
    });
    sidebar.querySelectorAll('nav a').forEach(function (a) {
      a.addEventListener('click', closeNav);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeNav();
    });
  }

  // --- Required / empty fields: red border + "Required" under the field ---
  function bindRequiredFieldHints() {
    function fieldGroup(el) {
      return el.closest('.form-group') || el.closest('.phone-field') || el.parentElement;
    }

    function clearField(el) {
      if (!el) return;
      el.classList.remove('field-invalid');
      var group = fieldGroup(el);
      if (!group) return;
      group.classList.remove('field-group-invalid');
      var msg = group.querySelector(':scope > .field-error-msg');
      if (msg) msg.remove();
    }

    function markField(el, text) {
      if (!el) return;
      el.classList.add('field-invalid');
      var group = fieldGroup(el);
      if (!group) return;
      group.classList.add('field-group-invalid');
      var msg = group.querySelector(':scope > .field-error-msg');
      if (!msg) {
        msg = document.createElement('div');
        msg.className = 'field-error-msg';
        group.appendChild(msg);
      }
      msg.textContent = text || 'Required';
    }

    function validityMessage(el) {
      if (!el.validity) return 'Required';
      if (el.validity.valueMissing) return 'Required';
      if (el.validity.tooShort) return 'Too short';
      if (el.validity.tooLong) return 'Too long';
      if (el.validity.patternMismatch) return 'Invalid format';
      if (el.validity.typeMismatch) return 'Invalid value';
      if (el.validity.rangeUnderflow || el.validity.rangeOverflow) return 'Out of range';
      if (el.validity.stepMismatch) return 'Invalid value';
      return el.validationMessage || 'Required';
    }

    function isSkipForm(form) {
      if (!form || form.hasAttribute('data-no-field-validate')) return true;
      if (form.classList.contains('filter-form') || form.classList.contains('filters-form')) return true;
      if (form.closest('.filter-flip')) return true;
      return false;
    }

    function isEmptyValue(el) {
      if (!el) return true;
      if (el.type === 'checkbox' || el.type === 'radio') return !el.checked;
      return String(el.value || '').trim() === '';
    }

    function submitActionFromEvent(form, e) {
      if (e && e.submitter && e.submitter.name === 'action') {
        return String(e.submitter.value || 'save');
      }
      if (form && form._crmSubmitAction) {
        return String(form._crmSubmitAction);
      }
      return 'save';
    }

    function needsSubmitRequired(el, form, isFinalSubmit) {
      if (!isFinalSubmit) return false;
      if (el.hasAttribute('data-required-on-submit')) return true;
      var cond = el.getAttribute('data-required-on-submit-if');
      if (!cond) return false;
      // Format: fieldName=Value
      var parts = cond.split('=');
      if (parts.length !== 2) return false;
      var dep = form.querySelector('[name="' + parts[0] + '"]');
      if (!dep) return false;
      return String(dep.value || '') === parts[1];
    }

    function validateForm(form, isFinalSubmit) {
      var invalid = [];
      var seenRadio = {};
      isFinalSubmit = !!isFinalSubmit;
      form.querySelectorAll('input, select, textarea').forEach(function (el) {
        if (el.disabled || el.readOnly) return;
        if (el.type === 'hidden' || el.type === 'submit' || el.type === 'button' || el.type === 'reset' || el.type === 'image' || el.type === 'file') {
          return;
        }
        if (typeof el.checkValidity !== 'function') return;

        if (el.type === 'radio') {
          var rname = el.name || '';
          if (!rname || seenRadio[rname]) return;
          seenRadio[rname] = true;
          var radios = [];
          form.querySelectorAll('input[type="radio"]').forEach(function (r) {
            if (r.name === rname) radios.push(r);
          });
          var groupRequired = radios.some(function (r) {
            return r.required || needsSubmitRequired(r, form, isFinalSubmit);
          });
          if (!groupRequired) return;
          var first = radios[0];
          var checked = radios.some(function (r) { return r.checked; });
          clearField(first);
          if (!checked) {
            markField(first, 'Required');
            invalid.push(first);
          }
          return;
        }

        clearField(el);
        var forceRequired = needsSubmitRequired(el, form, isFinalSubmit);
        if (forceRequired && isEmptyValue(el)) {
          markField(el, 'Required');
          invalid.push(el);
          return;
        }
        // Draft: skip minlength/pattern when empty on submit-only fields
        if (!isFinalSubmit && isEmptyValue(el) && el.hasAttribute('data-required-on-submit')) {
          return;
        }
        if (!el.checkValidity()) {
          markField(el, validityMessage(el));
          invalid.push(el);
        }
      });
      return invalid;
    }

    document.querySelectorAll('form').forEach(function (form) {
      if (isSkipForm(form)) return;
      form.setAttribute('novalidate', 'novalidate');

      form.addEventListener('click', function (e) {
        var t = e.target;
        if (!t || !t.closest) return;
        var btn = t.closest('button[type="submit"], input[type="submit"]');
        if (btn && form.contains(btn)) {
          form._crmSubmitAction = btn.value || 'save';
        }
      }, true);

      form.addEventListener('submit', function (e) {
        var action = submitActionFromEvent(form, e);
        var isFinalSubmit = action === 'submit';
        var invalid = validateForm(form, isFinalSubmit);
        if (invalid.length) {
          e.preventDefault();
          e.stopPropagation();
          if (typeof e.stopImmediatePropagation === 'function') {
            e.stopImmediatePropagation();
          }
          hideLoader();
          try {
            invalid[0].focus({ preventScroll: true });
          } catch (err) {
            invalid[0].focus();
          }
          invalid[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      }, true);

      form.addEventListener('input', function (e) {
        var el = e.target;
        if (!el || !el.classList || !el.classList.contains('field-invalid')) return;
        if (typeof el.checkValidity === 'function' && el.checkValidity()) {
          clearField(el);
        }
      });
      form.addEventListener('change', function (e) {
        var el = e.target;
        if (!el || !el.matches || !el.matches('input, select, textarea')) return;
        if (el.classList.contains('field-invalid') && typeof el.checkValidity === 'function' && el.checkValidity()) {
          clearField(el);
        }
      });
    });

    // After server-side errors: mark currently empty required fields
    if (document.querySelector('.alert-error')) {
      var errText = '';
      document.querySelectorAll('.alert-error').forEach(function (a) {
        errText += ' ' + (a.textContent || '');
      });
      var looksLikeFinalSubmit = /before submit|GSTIN is required|PAN is required|Customer Type is required|POD Requirement|Invoice Requirement|Billing Request is required/i.test(errText);
      document.querySelectorAll('form').forEach(function (form) {
        if (isSkipForm(form)) return;
        validateForm(form, looksLikeFinalSubmit);
      });
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    bindConfirm();
    bindRequiredFieldHints();
    bindNavLoader();
    bindLazyTables();
    bindPhoneInputs();
    bindTaxIdInputs();
    bindFilterFlip();
    bindExportExcel();
    bindLiveSearch();
    bindGlobalSearchSuggest();
    bindChoicePopups();
    bindVehicleRows();
    bindCustomerTypeRemark();
    bindServiceSubtypeBoxes();
    bindTransportationRequirementCards();
    bindStorageRequirementCards();
    bindDeleteConfirm();
    bindToasts();
    bindMobileNav();
    bindInstallApp();
  });

  window.addEventListener('pageshow', function (e) {
    if (e.persisted) hideLoader();
  });
})();
