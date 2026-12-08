// Loan forms (Send out a unit, and an existing loan):
// 1) "Will not be returned" check box hides the Due back date.
// 2) "Edit purposes…" in the Purpose drop down opens a window where
//    purposes can be added or removed (saved at once via purposes.php).
(function () {
  // ---- 1) Will not be returned ----
  document.querySelectorAll('input[name="no_return"]').forEach(function (box) {
    var form = box.form;
    var due = form.querySelector('input[name="due_date"]');
    var wrap = due.closest('label');
    function sync() {
      wrap.hidden = box.checked;
      due.required = !box.checked;
    }
    box.addEventListener('change', sync);
    sync();
  });

  // ---- 2) Edit purposes ----
  var dlg = document.getElementById('purpose-dialog');
  if (!dlg) return;
  var list = dlg.querySelector('.purpose-list');
  var input = dlg.querySelector('input[name="new_purpose"]');
  var msg = dlg.querySelector('.modal-msg');
  var csrf = dlg.dataset.csrf;
  var activeSelect = null, lastValue = '';

  function say(text, isErr) { msg.textContent = text || ''; msg.className = 'modal-msg' + (isErr ? ' err' : ''); }

  function drawList(purposes) {
    list.innerHTML = '';
    purposes.forEach(function (p) {
      var li = document.createElement('li');
      var span = document.createElement('span'); span.textContent = p;
      var btn = document.createElement('button');
      btn.type = 'button'; btn.className = 'link'; btn.textContent = 'Remove';
      btn.addEventListener('click', function () { send('remove', p); });
      li.appendChild(span); li.appendChild(btn); list.appendChild(li);
    });
  }

  // Rebuild every Purpose drop down on the page, keeping each one's choice.
  function updateSelects(purposes, choose) {
    document.querySelectorAll('select.purpose-select').forEach(function (sel) {
      var keep = sel === activeSelect ? (choose || lastValue) : sel.value;
      var names = purposes.slice();
      if (keep && names.indexOf(keep) < 0) names.push(keep); // the loan's old purpose stays
      sel.innerHTML = '';
      names.forEach(function (p) { var o = document.createElement('option'); o.textContent = p; sel.appendChild(o); });
      var e = document.createElement('option'); e.value = '__edit__'; e.textContent = 'Edit purposes…'; sel.appendChild(e);
      sel.value = names.indexOf(keep) >= 0 ? keep : names[0];
    });
  }

  function send(action, name) {
    var body = new FormData();
    body.append('csrf', csrf); body.append('action', action); body.append('name', name);
    return fetch('purposes.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.error) { say(data.error, true); return; }
        drawList(data.purposes);
        updateSelects(data.purposes, action === 'add' ? name.trim().replace(/\s+/g, ' ') : null);
        if (action === 'add') say('Added "' + name.trim() + '".');
        else if (action === 'remove') say('Removed "' + name + '". Loans that use it keep it.');
      })
      .catch(function () { say('Could not save. Check the connection and try again.', true); });
  }

  document.querySelectorAll('select.purpose-select').forEach(function (sel) {
    sel.dataset.last = sel.value;
    sel.addEventListener('change', function () {
      if (sel.value !== '__edit__') { sel.dataset.last = sel.value; return; }
      activeSelect = sel; lastValue = sel.dataset.last;
      sel.value = lastValue; // never leave "Edit purposes…" chosen
      list.innerHTML = '<li class="muted">Loading…</li>';
      say(''); input.value = '';
      send('list', ''); // fetch the current list from the server
      dlg.showModal(); input.focus();
    });
  });

  dlg.querySelector('form').addEventListener('submit', function (e) {
    e.preventDefault();
    if (input.value.trim()) { send('add', input.value).then(function () { input.value = ''; input.focus(); }); }
  });
  dlg.querySelector('.close').addEventListener('click', function () { dlg.close(); });
  dlg.addEventListener('close', function () {
    if (activeSelect) activeSelect.dataset.last = activeSelect.value;
  });
})();
