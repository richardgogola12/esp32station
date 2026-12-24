(function () {
  'use strict';
  const modalEl = document.getElementById('deviceModal');
  const form = document.getElementById('deviceForm');
  if (!modalEl || !form) return;

  const $ = (sel) => form.querySelector(sel);
  let slugTouched = false;

  const slugify = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);

  function setIntervalSec(sec) {
    let unit = 1;
    if (sec % 3600 === 0) unit = 3600; else if (sec % 60 === 0) unit = 60;
    $('#fIntervalUnit').value = String(unit);
    $('#fIntervalValue').value = String(sec / unit);
    markPreset();
  }
  function currentInterval() { return Number($('#fIntervalValue').value || 0) * Number($('#fIntervalUnit').value); }
  function markPreset() {
    const s = currentInterval();
    document.querySelectorAll('#intervalPresets button').forEach((b) => b.classList.toggle('active', Number(b.dataset.sec) === s));
  }

  document.getElementById('intervalPresets').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-sec]');
    if (b) setIntervalSec(Number(b.dataset.sec));
  });
  $('#fIntervalValue').addEventListener('input', markPreset);
  $('#fIntervalUnit').addEventListener('change', markPreset);

  $('#fName').addEventListener('input', () => { if (!slugTouched) $('#fSlug').value = slugify($('#fName').value); });
  $('#fSlug').addEventListener('input', () => { slugTouched = true; $('#fSlug').value = $('#fSlug').value.toLowerCase().replace(/[^a-z0-9_-]/g, ''); });

  // Umiestnenie – návrhy a normy
  const PL = JSON.parse(document.getElementById('placementsData')?.textContent || '{}');
  const plSel = $('#fPlacement');
  const hint = document.getElementById('placeHint');
  const fmtR = (r, u) => r[0] === null && r[1] === null ? null : r[0] === null ? `do ${r[1]}${u}` : r[1] === null ? `od ${r[0]}${u}` : `${r[0]}–${r[1]}${u}`;
  const fmtI = (s) => s % 3600 === 0 ? `${s / 3600} h` : s % 60 === 0 ? `${s / 60} min` : `${s} s`;
  let userTouchedInterval = false;
  function showPlacement(apply) {
    const p = PL[plSel.value];
    if (!p) return;
    const norm = [fmtR(p.t, ' °C'), fmtR(p.h, ' %')].filter(Boolean).join(' · ') || 'vyhodnocuje sa ako počasie';
    const flags = [p.frost ? '🧊 hlási mráz' : '', p.mold ? '🍄 sleduje pleseň' : '', p.sun ? '☀️ ovplyvnené slnkom' : ''].filter(Boolean).join(' · ');
    hint.innerHTML = `<div class="ph-row"><span class="ph-badge"></span><b class="ph-name"></b></div>
      <div class="ph-norm"><i class="bi bi-rulers"></i> Norma: <b class="ph-n"></b>${flags ? ' · <span class="ph-f"></span>' : ''}</div>
      <div class="ph-note"><i class="bi bi-lightbulb"></i> <span class="ph-t"></span></div>
      <div class="ph-int"><i class="bi bi-clock"></i> Odporúčaný interval: <b>${fmtI(p.interval)}</b> · hlásenie po ${p.persist} min
        <button type="button" class="btn btn-sm btn-ghost ms-1 py-0" id="useInterval">Použiť</button></div>`;
    hint.querySelector('.ph-badge').textContent = p.group;
    hint.querySelector('.ph-name').textContent = p.emoji + ' ' + p.name;
    hint.querySelector('.ph-n').textContent = norm;
    if (flags) hint.querySelector('.ph-f').textContent = flags;
    hint.querySelector('.ph-t').textContent = p.note;
    hint.querySelector('#useInterval').addEventListener('click', () => setIntervalSec(p.interval));
    $('#fTmin').placeholder = p.t[0] ?? '–'; $('#fTmax').placeholder = p.t[1] ?? '–';
    $('#fHmin').placeholder = p.h[0] ?? '–'; $('#fHmax').placeholder = p.h[1] ?? '–';
    if (apply && !userTouchedInterval) setIntervalSec(p.interval);
  }
  plSel?.addEventListener('change', () => showPlacement(true));
  ['#fIntervalValue', '#fIntervalUnit'].forEach((sel) => $(sel).addEventListener('input', () => { userTouchedInterval = true; }));

  modalEl.addEventListener('show.bs.modal', (ev) => {
    const btn = ev.relatedTarget;
    const edit = btn && btn.dataset.mode === 'edit';
    const d = edit ? JSON.parse(btn.dataset.device) : null;
    form.reset();
    $('[name=action]').value = edit ? 'update' : 'create';
    $('[name=id]').value = edit ? d.id : 0;
    document.getElementById('deviceModalTitle').textContent = edit ? 'Upraviť zariadenie' : 'Nové zariadenie';
    slugTouched = edit;
    $('#fName').value = edit ? d.name : '';
    $('#fSlug').value = edit ? d.slug : '';
    $('#fLocation').value = edit ? d.location : '';
    $('#fDesc').value = edit ? d.description : '';
    $('#fTOff').value = edit ? d.temp_offset : 0;
    $('#fHOff').value = edit ? d.hum_offset : 0;
    $('#fActive').checked = edit ? d.is_active : true;
    const color = edit ? d.color : '#6366f1';
    form.querySelectorAll('[name=color]').forEach((r) => (r.checked = r.value === color));
    setIntervalSec(edit ? d.interval : 300);
    userTouchedInterval = edit;
    plSel.value = edit && d.placement ? d.placement : 'obyvacka';
    $('#fAlerts').checked = edit ? d.alerts_enabled !== false : true;
    ['t_min', 't_max', 'h_min', 'h_max'].forEach((k) => { form.querySelector(`[name=${k}]`).value = edit && d[k] !== null && d[k] !== undefined ? Number(d[k]) : ''; });
    showPlacement(false);
  });
  modalEl.addEventListener('shown.bs.modal', () => $('#fName').focus());

  form.addEventListener('submit', (e) => {
    const s = currentInterval();
    if (s < 10 || s > 86400) {
      e.preventDefault();
      App.toast('Interval musí byť medzi 10 sekundami a 24 hodinami.', 'danger');
    }
  });

  // Modal s API kľúčom a kódom pre ESP32
  const espEl = document.getElementById('espModal');
  const ingest = espEl.dataset.ingest;
  const codeEl = document.getElementById('espCode');
  const keyEl = document.getElementById('espKey');
  const missing = document.getElementById('keyMissing');
  const fresh = document.getElementById('keyNew');
  const regenForm = document.getElementById('regenForm');

  function fill(slug, key) {
    document.getElementById('espSlug').textContent = '@' + slug;
    keyEl.textContent = key || '— (vygeneruj nový kľúč)';
    codeEl.textContent = `const char* API_URL       = "${ingest}";\nconst char* DEVICE_NAME   = "${slug}";\nconst char* API_KEY       = "${key || 'SEM_VLOZ_API_KLUC'}";`;
  }

  async function reveal(id, slug) {
    fill(slug, '');
    keyEl.textContent = 'načítavam…';
    const fd = new FormData();
    fd.append('_csrf', App.csrf); fd.append('action', 'reveal'); fd.append('id', id);
    try {
      const r = await fetch(App.url('devices.php'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const j = await r.json();
      if (j.ok) { fill(j.slug, j.key); missing.classList.add('d-none'); }
      else { fill(slug, ''); missing.textContent = j.error || 'Kľúč sa nepodarilo načítať.'; missing.classList.remove('d-none'); }
    } catch (e) {
      fill(slug, ''); missing.textContent = 'Kľúč sa nepodarilo načítať. Obnov stránku.'; missing.classList.remove('d-none');
    }
  }

  espEl.addEventListener('show.bs.modal', (ev) => {
    const b = ev.relatedTarget;
    missing.classList.add('d-none');
    if (b && b.dataset.id) {
      fresh.classList.add('d-none');
      regenForm.querySelector('[name=id]').value = b.dataset.id;
      reveal(b.dataset.id, b.dataset.slug);
    } else {
      fresh.classList.remove('d-none');
      regenForm.querySelector('[name=id]').value = espEl.dataset.autoId;
      fill(espEl.dataset.autoSlug, espEl.dataset.autoKey);
    }
  });
  regenForm.addEventListener('submit', (e) => {
    if (!confirm('Starý kľúč prestane platiť a ESP32 bude treba preprogramovať. Pokračovať?')) e.preventDefault();
  });
  if (espEl.dataset.autoKey) {
    bootstrap.Modal.getOrCreateInstance(espEl).show();
    espEl.addEventListener('hidden.bs.modal', () => { espEl.dataset.autoKey = ''; }, { once: true });
  }

  // Potvrdzovací dialóg
  const cm = document.getElementById('confirmModal');
  const texts = {
    delete: ['Zmazať zariadenie?', 'Zariadenie „%s“ aj všetky jeho merania budú natrvalo odstránené.', 'Zmazať', 'btn-danger'],
    clear: ['Vymazať merania?', 'Všetky merania zariadenia „%s“ budú natrvalo odstránené. Zariadenie zostane.', 'Vymazať', 'btn-danger'],
    regen: ['Vygenerovať nový API kľúč?', 'Starý kľúč zariadenia „%s“ prestane platiť a ESP32 bude potrebné preprogramovať.', 'Vygenerovať', 'btn-warning']
  };
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-confirm]');
    if (!b) return;
    const [title, text, label, cls] = texts[b.dataset.confirm];
    cm.querySelector('[name=action]').value = b.dataset.confirm;
    cm.querySelector('[name=id]').value = b.dataset.id;
    document.getElementById('confirmTitle').textContent = title;
    document.getElementById('confirmText').textContent = text.replace('%s', b.dataset.name);
    const btn = document.getElementById('confirmBtn');
    btn.textContent = label;
    btn.className = 'btn px-4 ' + cls;
    bootstrap.Modal.getOrCreateInstance(cm).show();
  });

  if (new URLSearchParams(location.search).has('new')) bootstrap.Modal.getOrCreateInstance(modalEl).show();
})();
