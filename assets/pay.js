/* Stablevoy for WooCommerce: opens the payment widget on the order pay page (spec SPEC-widget C.4, C.5). */
(function () {
  'use strict';
  var config = window.stablevoyPay;
  var button = document.getElementById('stablevoy-pay-open');
  var state = document.getElementById('stablevoy-pay-state');
  if (!config || !button || !state || !window.Stablevoy) return;
  var done = false;

  function open() {
    if (done) return;
    state.textContent = '';
    window.Stablevoy.open({
      invoiceId: config.invoiceId,
      // The payout wallets the shop confirmed: the payment page refuses any other one (widget 1.0.4).
      payout: config.payout || undefined,
      onFinal: function (outcome) {
        done = true;
        // Paid: the thank-you page shows the order as the signed webhook left it.
        if (outcome.paid) {
          window.location.assign(config.thankYouUrl);
          return;
        }
        button.hidden = true;
        state.textContent = config.messages[outcome.status] || '';
      },
      // Closed before an outcome: the page says so; the button opens the window again.
      onClose: function () {
        if (!done) state.textContent = config.messages.closed;
      },
    });
  }

  button.addEventListener('click', open);
  open();
})();
