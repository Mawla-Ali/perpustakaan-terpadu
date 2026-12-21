(() => {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
  const el = (tag, cls, text) => {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
  };
  const debounce = (fn, ms) => {
    let t = 0;
    return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
  };

  const get = async (url, signal, accept) => {
    const res = await fetch(url, { signal, credentials: 'same-origin', headers: { Accept: accept, 'X-Requested-With': 'fetch' } });
    if (res.redirected && new URL(res.url).pathname === '/masuk') { location.assign(res.url); throw new DOMException('sesi habis', 'AbortError'); }
    if (!res.ok) throw new Error('HTTP ' + res.status);
    return res;
  };
  const parseHtml = (text) => new DOMParser().parseFromString(text, 'text/html');
  const adopt = (nodes) => [...nodes].map((n) => document.importNode(n, true));

  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (e.defaultPrevented || !(form instanceof HTMLFormElement) || form.hasAttribute('data-live')) return;
    const q = form.dataset.confirm;
    if (q && !window.confirm(q)) { e.preventDefault(); return; }
    const btn = e.submitter instanceof HTMLButtonElement ? e.submitter : form.querySelector('button:not([type])');
    if (btn) setTimeout(() => { btn.dataset.locked = '1'; btn.disabled = true; }, 0);
  });

  window.addEventListener('pageshow', (e) => {
    if (e.persisted) $$('button[data-locked]').forEach((b) => { b.disabled = false; delete b.dataset.locked; });
  });

  document.addEventListener('change', (e) => {
    const t = e.target;
    if (t instanceof HTMLElement && t.hasAttribute('data-autosubmit') && t.form) t.form.requestSubmit();
  });

  const menu = $('details.menu');
  if (menu) {
    document.addEventListener('click', (e) => { if (menu.open && !menu.contains(e.target)) menu.open = false; });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && menu.open) { menu.open = false; $('summary', menu)?.focus(); } });
  }

  $$('form[data-live]').forEach((form) => {
    let ctl = null;
    const run = async () => {
      const sel = form.dataset.live;
      const target = sel ? $(sel) : null;
      if (!target) { form.submit(); return; }
      ctl?.abort();
      const mine = (ctl = new AbortController());
      const url = new URL(form.getAttribute('action') || location.pathname, location.origin);
      for (const [k, v] of new FormData(form)) if (typeof v === 'string' && v !== '') url.searchParams.append(k, v);
      target.setAttribute('aria-busy', 'true');
      try {
        const doc = parseHtml(await (await get(url, mine.signal, 'text/html')).text());
        const fresh = $(sel, doc);
        if (!fresh) throw new Error('bentuk jawaban tidak dikenal');
        target.replaceChildren(...adopt(fresh.childNodes));
        history.replaceState(null, '', url.pathname + url.search);
      } catch (err) {
        if (err.name !== 'AbortError') form.submit();
      } finally {
        if (mine === ctl) target.removeAttribute('aria-busy');
      }
    };
    const later = debounce(run, 250);
    form.addEventListener('input', (e) => { if (e.target instanceof HTMLInputElement && ['search', 'text'].includes(e.target.type)) later(); });
    form.addEventListener('submit', (e) => { e.preventDefault(); run(); });
  });

  const TONES = ['good', 'warn', 'crit', 'neutral'];

  const initCombo = (root) => {
    const value = $('[data-combo-value]', root);
    const picked = $('[data-combo-picked]', root);
    const box = $('[data-combo-search]', root);
    const input = $('input[role=combobox]', box);
    const list = $('[role=listbox]', box);
    const msg = $('[data-combo-msg]', box);
    const endpoint = root.dataset.source === 'buku' ? '/cari/buku' : '/cari/anggota';
    let items = [];
    let active = -1;
    let ctl = null;
    let pickWhenReady = false;

    const close = () => {
      list.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
      active = -1;
    };
    const mark = (i) => {
      active = i;
      $$('[role=option]', list).forEach((o, k) => o.setAttribute('aria-selected', String(k === i)));
      if (i >= 0) {
        input.setAttribute('aria-activedescendant', `${list.id}-${i}`);
        $(`#${list.id}-${i}`, list)?.scrollIntoView({ block: 'nearest' });
      } else input.removeAttribute('aria-activedescendant');
    };
    const pick = (i) => {
      const it = items[i];
      if (!it) return;
      value.value = it.id;
      $('[data-combo-title]', root).textContent = it.title;
      $('[data-combo-sub]', root).textContent = it.sub;
      picked.hidden = false;
      box.hidden = true;
      input.value = '';
      msg.textContent = '';
      close();
      $('button', picked).focus();
      root.dispatchEvent(new CustomEvent('combo:change', { bubbles: true }));
    };
    const render = () => {
      list.replaceChildren(...items.map((it, i) => {
        const li = el('li', 'combo-opt');
        li.id = `${list.id}-${i}`;
        li.setAttribute('role', 'option');
        li.setAttribute('aria-selected', 'false');
        const main = el('span', 'combo-main');
        main.append(el('span', 'combo-title', it.title), el('span', 'combo-sub', it.sub));
        li.append(main, el('span', `pill pill-${TONES.includes(it.tone) ? it.tone : 'neutral'}`, it.status));
        li.addEventListener('mousedown', (e) => e.preventDefault());
        li.addEventListener('click', () => pick(i));
        return li;
      }));
      list.hidden = items.length === 0;
      input.setAttribute('aria-expanded', String(items.length > 0));
    };
    const search = async () => {
      ctl?.abort();
      const mine = (ctl = new AbortController());
      const q = input.value.trim();
      try {
        const data = await (await get(`${endpoint}?q=${encodeURIComponent(q)}`, mine.signal, 'application/json')).json();
        items = Array.isArray(data.items) ? data.items : [];
        msg.textContent = items.length ? '' : (q ? 'Tidak ada yang cocok.' : 'Belum ada data.');
        render();
        mark(items.length && q !== '' ? 0 : -1);
        if (pickWhenReady) {
          pickWhenReady = false;
          if (items.length === 1 || (items[0] && items[0].id.toUpperCase() === q.toUpperCase())) pick(0);
        }
      } catch (err) {
        if (err.name === 'AbortError') return;
        items = [];
        render();
        msg.textContent = 'Pencarian gagal. Coba lagi.';
      }
    };
    const later = debounce(search, 180);

    input.addEventListener('input', later);
    input.addEventListener('focus', search);
    input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (list.hidden) { search(); return; }
        mark((active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length);
      } else if (e.key === 'Enter') {
        e.preventDefault();
        if (!list.hidden && active >= 0) pick(active);
        else if (input.value.trim() !== '') { pickWhenReady = true; search(); }
      } else if (e.key === 'Escape' && !list.hidden) {
        e.preventDefault();
        close();
      }
    });
    root.addEventListener('focusout', () => setTimeout(() => { if (!root.contains(document.activeElement)) close(); }, 100));
    $('[data-combo-clear]', root).addEventListener('click', () => {
      value.value = '';
      picked.hidden = true;
      box.hidden = false;
      input.focus();
      root.dispatchEvent(new CustomEvent('combo:change', { bubbles: true }));
    });
  };
  $$('[data-combo]').forEach(initCombo);

  const loanForm = $('[data-loan-form]');
  if (loanForm) {
    let ctl = null;
    const refresh = async () => {
      ctl?.abort();
      const mine = (ctl = new AbortController());
      const p = new URLSearchParams();
      for (const n of ['anggota', 'buku', 'tempo']) { const v = loanForm.elements[n]?.value; if (v) p.set(n, v); }
      $('#loan-check')?.setAttribute('aria-busy', 'true');
      try {
        const doc = parseHtml(await (await get(`/peminjaman/periksa?${p}`, mine.signal, 'text/html')).text());
        const fresh = $('#loan-check', doc);
        const cur = $('#loan-check');
        if (!fresh || !cur) throw new Error('bentuk jawaban tidak dikenal');
        cur.replaceWith(...adopt([fresh]));
        const keep = new URL(location.href);
        for (const n of ['anggota', 'buku', 'tempo']) { if (p.has(n)) keep.searchParams.set(n, p.get(n)); else keep.searchParams.delete(n); }
        history.replaceState(null, '', keep.pathname + keep.search);
      } catch (err) {
        if (err.name !== 'AbortError') location.reload();
      }
    };
    loanForm.addEventListener('combo:change', () => {
      refresh();
      const next = $$('[data-combo]', loanForm).find((c) => !$('[data-combo-value]', c).value);
      if (next) $('input[role=combobox]', next)?.focus();
    });
    loanForm.addEventListener('date:change', refresh);
  }

  const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
  const pad = (n) => String(n).padStart(2, '0');
  const parseIso = (s) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || '');
    return m ? { y: +m[1], m: +m[2] - 1, d: +m[3] } : null;
  };
  const utc = (y, m, d) => new Date(Date.UTC(y, m, d));
  const isoOf = (dt) => `${dt.getUTCFullYear()}-${pad(dt.getUTCMonth() + 1)}-${pad(dt.getUTCDate())}`;
  const addDays = (s, n) => { const p = parseIso(s); return isoOf(utc(p.y, p.m, p.d + n)); };
  const weekday = (s) => { const p = parseIso(s); return (utc(p.y, p.m, p.d).getUTCDay() + 6) % 7; };
  const longLabel = (s) => { const p = parseIso(s); return p ? `${DAYS[weekday(s)]}, ${p.d} ${MONTHS[p.m]} ${p.y}` : 'Pilih tanggal'; };

  const initDate = (root) => {
    const hidden = $('[data-date-value]', root);
    const btn = $('.date-btn', root);
    const text = $('[data-date-label]', root);
    const pop = $('.cal', root);
    const today = root.dataset.today || isoOf(new Date());
    const min = root.dataset.min || '0000-01-01';
    const max = root.dataset.max || '9999-12-31';
    const clamp = (s) => (s < min ? min : s > max ? max : s);
    let view = { y: 0, m: 0 };
    let focus = today;

    const show = () => { text.textContent = longLabel(hidden.value); };
    const close = (restore) => {
      if (pop.hidden) return;
      pop.hidden = true;
      btn.setAttribute('aria-expanded', 'false');
      if (restore) btn.focus();
    };
    const choose = (s) => {
      hidden.value = s;
      show();
      close(true);
      root.dispatchEvent(new CustomEvent('date:change', { bubbles: true }));
    };
    const go = (s, keepNav) => {
      focus = clamp(s);
      const p = parseIso(focus);
      view = { y: p.y, m: p.m };
      render(keepNav);
    };
    const nav = (label, glyph, delta) => {
      const b = el('button', 'cal-nav', glyph);
      b.type = 'button';
      b.setAttribute('aria-label', label);
      const target = isoOf(utc(view.y, view.m + delta, 1));
      const edge = delta < 0 ? isoOf(utc(view.y, view.m, 0)) : target;
      b.disabled = delta < 0 ? edge < min : edge > max;
      b.addEventListener('click', () => {
        const t = parseIso(target);
        view = { y: t.y, m: t.m };
        focus = clamp(isoOf(utc(t.y, t.m, Math.min(parseIso(focus).d, utc(t.y, t.m + 1, 0).getUTCDate()))));
        render(delta < 0 ? 'prev' : 'next');
      });
      return b;
    };
    const render = (focusWhat = 'day') => {
      const selected = hidden.value;
      const head = el('div', 'cal-head');
      const title = el('div', 'cal-title', `${MONTHS[view.m]} ${view.y}`);
      title.setAttribute('aria-live', 'polite');
      head.append(nav('Bulan sebelumnya', '‹', -1), title, nav('Bulan berikutnya', '›', 1));

      const table = el('table', 'cal-table');
      const thead = el('thead');
      const hr = el('tr');
      ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'].forEach((d, i) => { const th = el('th', '', d); th.scope = 'col'; th.abbr = DAYS[i]; hr.append(th); });
      thead.append(hr);
      const tbody = el('tbody');
      const lead = weekday(isoOf(utc(view.y, view.m, 1)));
      const dim = utc(view.y, view.m + 1, 0).getUTCDate();
      for (let w = 0; w < Math.ceil((lead + dim) / 7); w++) {
        const tr = el('tr');
        for (let k = 0; k < 7; k++) {
          const dt = utc(view.y, view.m, 1 - lead + w * 7 + k);
          const s = isoOf(dt);
          const b = el('button', 'cal-day', String(dt.getUTCDate()));
          b.type = 'button';
          b.dataset.iso = s;
          b.setAttribute('aria-label', longLabel(s));
          b.tabIndex = s === focus ? 0 : -1;
          b.disabled = s < min || s > max;
          if (dt.getUTCMonth() !== view.m) b.classList.add('is-out');
          if (s === today) b.classList.add('is-today');
          if (s === selected) { b.classList.add('is-sel'); b.setAttribute('aria-pressed', 'true'); }
          b.addEventListener('click', () => choose(s));
          const td = el('td');
          td.append(b);
          tr.append(td);
        }
        tbody.append(tr);
      }
      table.append(thead, tbody);
      pop.replaceChildren(head, table);
      const wanted = focusWhat === 'prev' ? $('.cal-nav', pop) : focusWhat === 'next' ? $$('.cal-nav', pop)[1] : null;
      if (wanted && !wanted.disabled) wanted.focus();
      else $(`[data-iso="${focus}"]`, pop)?.focus();
    };
    const open = () => {
      const start = parseIso(hidden.value) ? hidden.value : today;
      pop.hidden = false;
      btn.setAttribute('aria-expanded', 'true');
      go(start);
    };

    show();
    btn.addEventListener('click', () => (pop.hidden ? open() : close(true)));
    pop.addEventListener('keydown', (e) => {
      const onDay = e.target instanceof HTMLElement && e.target.classList.contains('cal-day');
      if (e.key === 'Escape') { e.preventDefault(); close(true); return; }
      if (!onDay) return;
      const p = parseIso(focus);
      const moves = {
        ArrowLeft: () => addDays(focus, -1), ArrowRight: () => addDays(focus, 1),
        ArrowUp: () => addDays(focus, -7), ArrowDown: () => addDays(focus, 7),
        Home: () => addDays(focus, -weekday(focus)), End: () => addDays(focus, 6 - weekday(focus)),
        PageUp: () => isoOf(utc(p.y, p.m - 1, Math.min(p.d, utc(p.y, p.m, 0).getUTCDate()))),
        PageDown: () => isoOf(utc(p.y, p.m + 1, Math.min(p.d, utc(p.y, p.m + 2, 0).getUTCDate()))),
      };
      if (moves[e.key]) { e.preventDefault(); go(moves[e.key]()); }
    });
    document.addEventListener('pointerdown', (e) => { if (!pop.hidden && !root.contains(e.target)) close(false); });
    root.addEventListener('focusout', () => setTimeout(() => { if (!root.contains(document.activeElement)) close(false); }, 100));
  };
  $$('[data-datepicker]').forEach(initDate);

  const messageOf = (el) => {
    const v = el.validity;
    if (v.valid) return '';
    if (v.valueMissing) return 'Kolom ini wajib diisi.';
    if (v.typeMismatch) return el.type === 'email' ? 'Format email belum benar.' : 'Format isian belum benar.';
    if (v.tooShort) return `Paling sedikit ${el.minLength} karakter (sekarang ${el.value.length}).`;
    if (v.tooLong) return `Paling banyak ${el.maxLength} karakter.`;
    if (v.patternMismatch) return el.title || 'Format isian belum sesuai.';
    return el.validationMessage;
  };

  const checkRange = (el) => {
    el.setCustomValidity('');
    const { min, max } = el.dataset;
    if (el.value === '' || (min === undefined && max === undefined)) return;
    const lo = min === undefined ? -Infinity : Number(min);
    const hi = max === undefined ? Infinity : Number(max);
    if (!/^\d+$/.test(el.value) || Number(el.value) < lo || Number(el.value) > hi) {
      el.setCustomValidity(Number.isFinite(lo) && Number.isFinite(hi) ? `Isi angka bulat antara ${lo} dan ${hi}.` : 'Isi angka bulat.');
    }
  };

  const clearError = (el) => {
    el.removeAttribute('aria-invalid');
    const note = el.closest('.field')?.querySelector('[data-js-error]');
    if (note) note.remove();
    const base = el.dataset.describedby;
    if (base) el.setAttribute('aria-describedby', base); else el.removeAttribute('aria-describedby');
  };

  const showError = (el) => {
    checkRange(el);
    const text = messageOf(el);
    clearError(el);
    if (!text) return false;
    const field = el.closest('.field');
    if (!field) return true;
    const note = document.createElement('p');
    note.className = 'text-[13px] font-medium text-crit';
    note.id = `${el.id || el.name}-js-error`;
    note.dataset.jsError = '1';
    note.setAttribute('role', 'alert');
    note.textContent = text;
    el.after(note);
    el.dataset.describedby = el.getAttribute('aria-describedby') || '';
    el.setAttribute('aria-describedby', [el.dataset.describedby, note.id].filter(Boolean).join(' '));
    el.setAttribute('aria-invalid', 'true');
    return true;
  };

  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || !form.noValidate || form.hasAttribute('data-live')) return;
    const bad = [...form.elements].filter((el) => el.willValidate && el.name && showError(el));
    if (bad.length) { e.preventDefault(); bad[0].focus(); }
  }, true);

  let pressing = false;
  document.addEventListener('pointerdown', () => { pressing = true; }, true);
  ['pointerup', 'pointercancel', 'dragend'].forEach((n) => document.addEventListener(n, () => { pressing = false; }, true));

  const live = (e) => {
    const el = e.target;
    if (!(el instanceof HTMLInputElement) || !el.form?.noValidate || el.form.hasAttribute('data-live')) return;
    if (e.type === 'focusout' && pressing) return;
    if (e.type === 'input') el.closest('.field')?.querySelectorAll('p.text-crit:not([data-js-error])').forEach((p) => p.remove());
    if (e.type === 'input' ? el.hasAttribute('aria-invalid') : el.value !== '') showError(el);
  };
  document.addEventListener('input', live);
  document.addEventListener('focusout', live);
})();
