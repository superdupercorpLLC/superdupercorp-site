(() => {
  // confirm dialogs
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-confirm]');
    if (b && !confirm(b.dataset.confirm)) e.preventDefault();
    const d = e.target.closest('[data-confirm-delete]');
    if (d) {
      const sel = d.form.querySelector('select[name=action]');
      if (sel && sel.value === 'delete' && !confirm('Delete the selected projects and their files? This can’t be undone.')) e.preventDefault();
    }
  });

  // select all
  const all = document.querySelector('[data-checkall]');
  if (all) all.addEventListener('change', () => {
    document.querySelectorAll('[data-table] li:not([hidden]) input[type=checkbox]').forEach(c => { c.checked = all.checked; });
  });

  // quick filter
  const q = document.querySelector('[data-tablefilter]');
  if (q) q.addEventListener('input', () => {
    const s = q.value.trim().toLowerCase();
    document.querySelectorAll('[data-table] li').forEach(li => { li.hidden = s && !li.dataset.hay.includes(s); });
  });

  // file previews + drag highlight
  document.querySelectorAll('[data-preview]').forEach(inp => {
    const drop = inp.closest('.drop');
    const list = drop && drop.querySelector('[data-preview-list]');
    inp.addEventListener('change', () => {
      if (!list) return;
      const n = inp.files.length;
      const mb = [...inp.files].reduce((a, f) => a + f.size, 0) / 1048576;
      list.textContent = n ? `${n} file${n > 1 ? 's' : ''} · ${mb.toFixed(1)} MB: ${[...inp.files].slice(0, 8).map(f => f.name).join(', ')}${n > 8 ? '…' : ''}` : '';
    });
    if (drop) {
      ['dragenter', 'dragover'].forEach(t => drop.addEventListener(t, () => drop.classList.add('is-over')));
      ['dragleave', 'drop'].forEach(t => drop.addEventListener(t, () => drop.classList.remove('is-over')));
    }
  });

  // reorder work: drag the ⠿ handle, or use the ↑ ↓ buttons (keyboard friendly)
  const list = document.querySelector('[data-sortable]');
  const bar = document.querySelector('[data-orderbar]');
  if (list && bar) {
    let dragging = null;
    const changed = () => {
      bar.querySelectorAll('input[name="order[]"]').forEach(i => i.remove());
      list.querySelectorAll('li[data-id]').forEach(li => {
        const i = document.createElement('input');
        i.type = 'hidden'; i.name = 'order[]'; i.value = li.dataset.id;
        bar.append(i);
      });
      bar.hidden = false;
    };
    list.addEventListener('dragstart', e => {
      const li = e.target.closest('li');
      if (!li || !e.target.closest('.wlist__grip')) return;
      dragging = li;
      li.classList.add('is-dragging');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', li.dataset.id);
      e.dataTransfer.setDragImage(li, 20, 20);
    });
    list.addEventListener('dragover', e => {
      if (!dragging) return;
      e.preventDefault();
      const over = e.target.closest('li');
      if (!over || over === dragging) return;
      const r = over.getBoundingClientRect();
      over.parentNode.insertBefore(dragging, e.clientY > r.top + r.height / 2 ? over.nextSibling : over);
    });
    list.addEventListener('drop', e => { if (dragging) e.preventDefault(); });
    list.addEventListener('dragend', () => {
      if (!dragging) return;
      dragging.classList.remove('is-dragging');
      dragging = null;
      changed();
    });
    list.addEventListener('click', e => {
      const b = e.target.closest('[data-move]');
      if (!b) return;
      const li = b.closest('li');
      const to = b.dataset.move === '-1' ? li.previousElementSibling : li.nextElementSibling;
      if (!to) return;
      b.dataset.move === '-1' ? to.before(li) : to.after(li);
      b.focus();
      changed();
    });
    // the quick filter hides rows; ordering a filtered list would be confusing, so pause it while filtering
    const q = document.querySelector('[data-tablefilter]');
    if (q) q.addEventListener('input', () => list.classList.toggle('is-filtered', !!q.value.trim()));
  }

  // warn on unsaved changes
  const form = document.querySelector('form.edit');
  if (form) {
    let dirty = false;
    form.addEventListener('input', () => { dirty = true; });
    form.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  }
})();
