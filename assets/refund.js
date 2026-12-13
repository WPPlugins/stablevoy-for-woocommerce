// The Stablevoy refund box of an order. Every text comes from the box's data attributes or the JSON answers and is
// written with textContent only. No build step.
(function () {
  function post(box, action, extra) {
    const params = Object.assign({ action: box.dataset[action], nonce: box.dataset.nonce, order: box.dataset.order }, extra || {});
    return fetch(box.dataset.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(params) })
      .then(function (r) { return r.json(); });
  }

  function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text !== undefined && text !== null) node.textContent = text;
    if (className) node.className = className;
    return node;
  }

  function run(box, action, extra) {
    const body = box.querySelector('.stablevoy-refund-body');
    body.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
    post(box, action, extra)
      .then(function (json) {
        if (!json.success) {
          body.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
          const error = body.querySelector('.stablevoy-refund-error') || body.insertBefore(element('p', '', 'stablevoy-refund-error'), body.firstChild);
          error.textContent = json.data.message;
          return;
        }
        render(box, json.data);
      })
      .catch(function (error) {
        body.textContent = '';
        body.append(element('p', box.dataset.failed + ' ' + error.message, 'stablevoy-refund-error'));
      });
  }

  function render(box, data) {
    const body = box.querySelector('.stablevoy-refund-body');
    body.textContent = '';
    (data.errors || []).forEach(function (line) { body.append(element('p', line, 'stablevoy-refund-error')); });
    if (data.refundUrl) body.append(linkBlock(box, data.refundUrl));
    if (data.remaining.replace(/[0.]/g, '') === '') {
      body.append(element('p', box.dataset.nothingLeft, 'description'));
    } else {
      body.append(form(box, data));
    }
    if (data.rows.length > 0) body.append(list(box, data.rows));
  }

  function linkBlock(box, url) {
    const block = element('div', null, 'stablevoy-refund-link');
    const input = element('input');
    input.type = 'text';
    input.readOnly = true;
    input.value = url;
    const copy = element('button', box.dataset.copy, 'button');
    copy.type = 'button';
    copy.addEventListener('click', function () {
      input.select();
      navigator.clipboard.writeText(url).then(function () { copy.textContent = box.dataset.copied; });
    });
    block.append(element('p', box.dataset.linkLabel), input, copy);
    return block;
  }

  function form(box, data) {
    const wrap = element('div', null, 'stablevoy-refund-form');
    const amount = element('input');
    amount.type = 'text';
    amount.inputMode = 'decimal';
    amount.value = data.remaining;
    const reason = element('input');
    reason.type = 'text';
    reason.maxLength = 200;
    const amountLabel = element('label', box.dataset.amountLabel + ' (' + data.currency + ')');
    amountLabel.append(amount);
    const reasonLabel = element('label', box.dataset.reasonLabel);
    reasonLabel.append(reason);
    const create = element('button', box.dataset.create, 'button button-primary');
    create.type = 'button';
    create.addEventListener('click', function () { run(box, 'actionCreate', { amount: amount.value, reason: reason.value }); });
    wrap.append(amountLabel, reasonLabel, create, element('p', box.dataset.help, 'description'));
    return wrap;
  }

  function list(box, rows) {
    const ul = element('ul', null, 'stablevoy-refund-list');
    rows.forEach(function (row) {
      const li = element('li');
      li.append(element('strong', row.amount), element('span', ' ' + row.status));
      if (row.reason) li.append(element('span', ' (' + row.reason + ')', 'description'));
      if (row.canLink) li.append(action(box, box.dataset.newLink, 'actionLink', row.id));
      if (row.canCancel) li.append(action(box, box.dataset.cancel, 'actionCancel', row.id));
      ul.append(li);
    });
    return ul;
  }

  function action(box, text, name, refundId) {
    const button = element('button', text, 'button button-small');
    button.type = 'button';
    button.addEventListener('click', function () { run(box, name, { refund: refundId }); });
    return button;
  }

  document.querySelectorAll('.stablevoy-refund').forEach(function (box) {
    box.querySelector('.stablevoy-refund-body').textContent = box.dataset.loading;
    run(box, 'actionOverview');
  });
})();
