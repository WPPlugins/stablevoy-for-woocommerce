// Payment page cards: the store funnel on the Dashboard and the steps of one order. Every text comes from the server
// (the JSON or the card's data attributes) and is written with textContent only. No build step.
(function () {
  function load(card) {
    const body = card.querySelector('.stablevoy-insight-body');
    const params = { action: card.dataset.action, nonce: card.dataset.nonce };
    if (card.dataset.kind === 'funnel') params.period = card.querySelector('.stablevoy-insight-period').value;
    if (card.dataset.kind === 'trail') params.order = card.dataset.order;
    body.textContent = card.dataset.loading;
    fetch(card.dataset.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(params) })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        body.textContent = '';
        if (!json.success) {
          body.append(paragraph(json.data.message, 'stablevoy-insight-error'));
          return;
        }
        if (card.dataset.kind === 'funnel') funnel(body, json.data);
        else trail(body, json.data.lines);
      })
      .catch(function (error) {
        body.textContent = '';
        body.append(paragraph(card.dataset.failed + ' ' + error.message, 'stablevoy-insight-error'));
      });
  }

  function paragraph(text, className) {
    const p = document.createElement('p');
    if (className) p.className = className;
    p.textContent = text;
    return p;
  }

  function funnel(body, data) {
    if (data.drop !== null) body.append(paragraph(data.drop));
    const table = document.createElement('table');
    table.className = 'widefat striped stablevoy-insight-table';
    const rows = document.createElement('tbody');
    data.rows.forEach(function (row) {
      const tr = document.createElement('tr');
      [row.label, String(row.count), row.share].forEach(function (text, i) {
        const td = document.createElement('td');
        if (i === 0 && row.detail) td.className = 'stablevoy-insight-detail';
        td.textContent = text;
        tr.append(td);
      });
      rows.append(tr);
    });
    table.append(rows);
    body.append(table, paragraph(data.note, 'description'));
  }

  function trail(body, lines) {
    const list = document.createElement('ul');
    lines.forEach(function (line) {
      const li = document.createElement('li');
      li.textContent = line;
      list.append(li);
    });
    body.append(list);
  }

  document.querySelectorAll('.stablevoy-insight').forEach(function (card) {
    const period = card.querySelector('.stablevoy-insight-period');
    if (period) period.addEventListener('change', function () { load(card); });
    load(card);
  });
})();
