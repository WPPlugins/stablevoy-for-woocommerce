// Gateway settings screen: copy the webhook URL and run the connection test. No build step.
(function () {
  document.addEventListener('click', function (event) {
    const copy = event.target.closest('.stablevoy-copy');
    if (copy) {
      const input = document.getElementById(copy.dataset.copyTarget);
      input.select();
      navigator.clipboard.writeText(input.value).then(
        function () { copy.textContent = 'Copied'; setTimeout(function () { copy.textContent = 'Copy'; }, 1500); },
        function () { copy.textContent = 'Press Ctrl+C'; }
      );
      return;
    }
    const test = event.target.closest('#stablevoy-test');
    if (!test) return;
    const list = document.getElementById('stablevoy-status-lines');
    test.disabled = true;
    test.textContent = 'Testing...';
    const body = new URLSearchParams({ action: 'stablevoy_test_connection', nonce: test.dataset.nonce });
    fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        list.textContent = '';
        const lines = json.success ? json.data.lines : [{ label: 'Connection', state: 'bad', detail: (json.data && json.data.message) || 'The test failed.' }];
        const marks = { ok: '✓ ', warn: '! ', bad: '✗ ' };
        lines.forEach(function (line) {
          const li = document.createElement('li');
          li.className = 'is-' + line.state;
          const mark = document.createElement('span');
          mark.setAttribute('aria-hidden', 'true');
          mark.textContent = marks[line.state];
          const label = document.createElement('strong');
          label.textContent = line.label + ': ';
          li.append(mark, label, document.createTextNode(line.detail));
          list.append(li);
        });
      })
      .catch(function (error) {
        list.textContent = 'The test could not run: ' + error.message;
      })
      .finally(function () {
        test.disabled = false;
        test.textContent = 'Test connection';
      });
  });
})();

// Stablevoy export: the download address is the button's nonce URL with the kind and the days of the period.
(function () {
  document.querySelectorAll('.stablevoy-export').forEach(function (button) {
    button.addEventListener('click', function () {
      const url = new URL(button.dataset.exportUrl, window.location.href);
      url.searchParams.set('kind', button.dataset.exportKind);
      url.searchParams.set('from', document.getElementById('stablevoy-export-from').value);
      url.searchParams.set('to', document.getElementById('stablevoy-export-to').value);
      window.location.href = url.toString();
    });
  });
})();
