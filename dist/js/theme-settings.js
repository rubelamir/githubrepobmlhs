(() => {
  'use strict';

  const form = document.getElementById('theme-form');
  if (!form) return;
  const config = JSON.parse(form.dataset.config || '{}');
  const alertBox = document.getElementById('theme-alert');
  const warning = document.getElementById('contrast-warning');
  const rows = [...form.querySelectorAll('.theme-row')];
  const names = { primary: 'Primary', secondary: 'Secondary', sidebar: 'Sidebar', header: 'Header', button: 'Button' };

  const parse = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
  const toHex = (rgb) => '#' + rgb.map((v) => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0')).join('');
  const lum = (hex) => {
    const [r, g, b] = parse(hex).map((v) => {
      const c = v / 255;
      return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  };
  const contrast = (a, b) => {
    const la = lum(a);
    const lb = lum(b);
    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
  };
  const onColor = (bg) => (contrast(bg, '#ffffff') >= contrast(bg, '#111827') ? '#ffffff' : '#111827');
  const mix = (hex, target, amount) => {
    const from = parse(hex);
    const to = parse(target);
    return toHex(from.map((v, i) => v + (to[i] - v) * amount));
  };
  const states = (hex) => {
    const light = lum(hex) < 0.03;
    const target = light ? '#ffffff' : '#000000';
    return { hover: mix(hex, target, light ? 0.14 : 0.12), active: mix(hex, target, light ? 0.24 : 0.2) };
  };
  const normalize = (value) => {
    value = value.trim().toLowerCase();
    if (/^#[0-9a-f]{3}$/.test(value)) value = '#' + [...value.slice(1)].map((c) => c + c).join('');
    return /^#[0-9a-f]{6}$/.test(value) ? value : null;
  };

  const current = () => {
    const colors = {};
    rows.forEach((row) => {
      const key = row.dataset.key;
      const useDefault = row.querySelector('[data-role=default]').checked;
      const hex = normalize(row.querySelector('[data-role=hex]').value);
      colors[key] = useDefault ? null : hex;
    });
    return colors;
  };

  const paint = (el, bg, fg) => {
    el.style.backgroundColor = bg;
    el.style.color = fg;
    el.style.borderColor = bg;
  };

  const render = () => {
    const colors = current();
    const eff = (key) => colors[key] || config.defaults[key];
    const warnings = [];
    rows.forEach((row) => {
      const key = row.dataset.key;
      const badge = row.querySelector('[data-role=contrast]');
      const hexInput = row.querySelector('[data-role=hex]');
      const useDefault = row.querySelector('[data-role=default]').checked;
      const raw = hexInput.value.trim();
      const invalid = !useDefault && raw !== '' && normalize(raw) === null;
      hexInput.classList.toggle('is-invalid', invalid);
      const bg = eff(key);
      const fg = onColor(bg);
      const ratio = contrast(bg, fg);
      badge.textContent = ratio.toFixed(1) + ':1';
      badge.style.backgroundColor = bg;
      badge.style.color = fg;
      if (ratio < 4.5) warnings.push(names[key] + ' (' + ratio.toFixed(1) + ':1)');
    });

    const primary = eff('primary');
    const surface = '#ffffff';
    const primaryOnSurface = contrast(primary, surface);
    if (colors.primary && primaryOnSurface < 4.5) {
      warnings.push('Primary রং সাদা ব্যাকগ্রাউন্ডে লেখা হিসেবে কম কনট্রাস্ট (' + primaryOnSurface.toFixed(1) + ':1); লিংক/শিরোনামের লেখায় সিস্টেম স্বয়ংক্রিয়ভাবে গাঢ় ভার্সন ব্যবহার করবে');
    }
    warning.classList.toggle('d-none', warnings.length === 0);
    warning.textContent = warnings.length ? 'সতর্কতা (কম কনট্রাস্ট): ' + warnings.join('; ') + '। লেখা আরও স্পষ্ট করতে রংটি একটু গাঢ় বা হালকা করুন।' : '';

    const pv = (name) => form.querySelector('[data-pv=' + name + ']');
    paint(pv('sidebar'), eff('sidebar'), onColor(eff('sidebar')));
    paint(pv('header'), eff('header'), onColor(eff('header')));
    const btn = eff('button');
    const st = states(btn);
    paint(pv('button'), btn, onColor(btn));
    paint(pv('button-hover'), st.hover, onColor(st.hover));
    paint(pv('button-active'), st.active, onColor(st.active));
    paint(pv('badge'), eff('secondary'), onColor(eff('secondary')));
    const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
    const textBg = dark ? '#171d25' : '#ffffff';
    pv('body').style.backgroundColor = textBg;
    pv('body').style.color = dark ? '#e6edf3' : '#1a2a24';
    pv('title').style.color = dark ? mix(primary, '#ffffff', 0.3) : primary;
    pv('muted').style.color = dark ? '#9fb0bf' : '#5a6f66';
  };

  const showAlert = (type, message) => {
    alertBox.className = 'alert alert-' + type;
    alertBox.textContent = message;
    alertBox.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  };

  const setRow = (key, value) => {
    const row = rows.find((r) => r.dataset.key === key);
    if (!row) return;
    const picker = row.querySelector('[data-role=picker]');
    const hex = row.querySelector('[data-role=hex]');
    const def = row.querySelector('[data-role=default]');
    def.checked = !value;
    picker.disabled = hex.disabled = !value;
    hex.value = value || '';
    picker.value = value || config.defaults[key];
  };

  rows.forEach((row) => {
    const picker = row.querySelector('[data-role=picker]');
    const hex = row.querySelector('[data-role=hex]');
    const def = row.querySelector('[data-role=default]');
    picker.addEventListener('input', () => { hex.value = picker.value; render(); });
    hex.addEventListener('input', () => {
      const value = normalize(hex.value);
      if (value) picker.value = value;
      render();
    });
    def.addEventListener('change', () => {
      picker.disabled = hex.disabled = def.checked;
      if (!def.checked && !hex.value) hex.value = picker.value;
      render();
    });
  });

  const send = async (payload) => {
    const response = await fetch(config.api, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': config.csrf, Accept: 'application/json' },
      body: JSON.stringify(payload),
    });
    let data = {};
    try { data = await response.json(); } catch (e) { /* non-JSON error */ }
    if (!response.ok || !data.ok) {
      const reason = response.status === 401 ? 'আবার লগইন করুন।' : response.status === 403 ? 'এই কাজের অনুমতি নেই।' : (data.error || 'সংরক্ষণ করা যায়নি।');
      throw new Error(reason);
    }
    return data;
  };

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const invalid = rows.some((row) => {
      const useDefault = row.querySelector('[data-role=default]').checked;
      const raw = row.querySelector('[data-role=hex]').value.trim();
      return !useDefault && normalize(raw) === null;
    });
    if (invalid) {
      showAlert('danger', 'রঙের Hex কোড সঠিক নয় (যেমন #1a4d3e)।');
      return;
    }
    const save = document.getElementById('theme-save');
    save.disabled = true;
    try {
      await send({ action: 'save', mode: form.elements.mode.value, colors: current() });
      showAlert('success', 'থিম সংরক্ষিত হয়েছে। পেজ রিলোড হচ্ছে…');
      setTimeout(() => location.reload(), 700);
    } catch (error) {
      showAlert('danger', error.message);
      save.disabled = false;
    }
  });

  document.getElementById('theme-reset').addEventListener('click', async () => {
    if (!confirm('থিম মোড ও সব রং ডিফল্ট অবস্থায় ফিরে যাবে। নিশ্চিত?')) return;
    try {
      await send({ action: 'reset' });
      showAlert('success', 'ডিফল্টে ফিরে যাওয়া হয়েছে। পেজ রিলোড হচ্ছে…');
      setTimeout(() => location.reload(), 700);
    } catch (error) {
      showAlert('danger', error.message);
    }
  });

  const library = document.getElementById('theme-library');
  const nameInput = document.getElementById('theme-name');
  const updateBtn = document.getElementById('theme-update');
  let editingId = null;
  let background = null;
  const findTheme = (id) => (config.themes || []).find((t) => String(t.id) === String(id));
  const effective = () => {
    const colors = current();
    const out = {};
    Object.keys(config.defaults).forEach((key) => { out[key] = colors[key] || config.defaults[key]; });
    if (background) out.background = background;
    return out;
  };
  const reloadSoon = (message) => {
    showAlert('success', message);
    setTimeout(() => location.reload(), 600);
  };
  const run = async (payload, message) => {
    try {
      await send(payload);
      reloadSoon(message);
    } catch (error) {
      showAlert('danger', error.message);
    }
  };

  if (library) {
    library.addEventListener('click', (event) => {
      const button = event.target.closest('[data-act]');
      if (!button || button.dataset.act === 'toggle') return;
      const item = findTheme(button.closest('[data-theme-id]').dataset.themeId);
      if (!item) return;
      if (button.dataset.act === 'delete') {
        if (confirm('"' + item.name + '" থিমটি মুছে ফেলবেন?')) run({ action: 'theme_delete', id: item.id }, 'থিম মুছে ফেলা হয়েছে।');
        return;
      }
      Object.entries(item.colors).forEach(([key, value]) => setRow(key, value));
      background = item.colors.background || null;
      render();
      if (button.dataset.act === 'edit') {
        editingId = item.id;
        nameInput.value = item.name;
        updateBtn.classList.remove('d-none');
        showAlert('info', '"' + item.name + '" সম্পাদনার জন্য লোড হয়েছে। রং/নাম বদলে "সম্পাদিত থিম আপডেট" চাপুন।');
      } else {
        showAlert('info', '"' + item.name + '" এর রং বসানো হয়েছে। প্রয়োজনে বদলে "সংরক্ষণ করুন" চাপুন।');
      }
    });
    library.addEventListener('change', (event) => {
      const box = event.target.closest('[data-act=toggle]');
      if (!box) return;
      run({ action: 'theme_toggle', id: box.closest('[data-theme-id]').dataset.themeId, active: box.checked }, 'থিমের অবস্থা আপডেট হয়েছে।');
    });
  }
  const entryPayload = () => ({ name: nameInput.value.trim(), colors: effective() });
  const needName = () => {
    if (nameInput.value.trim() !== '') return true;
    showAlert('danger', 'থিমের নাম লিখুন।');
    return false;
  };
  document.getElementById('theme-add').addEventListener('click', () => {
    if (needName()) run({ action: 'theme_save', ...entryPayload() }, 'নতুন থিম যোগ হয়েছে।');
  });
  updateBtn.addEventListener('click', () => {
    if (editingId && needName()) run({ action: 'theme_save', id: editingId, ...entryPayload() }, 'থিম আপডেট হয়েছে।');
  });
  document.getElementById('random-toggle').addEventListener('change', (event) => {
    run({ action: 'random', enabled: event.target.checked }, event.target.checked ? 'র‍্যান্ডম থিম চালু হয়েছে।' : 'র‍্যান্ডম থিম বন্ধ হয়েছে।');
  });

  render();
})();
