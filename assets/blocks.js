// Block checkout registration. No build step: uses the globals WooCommerce Blocks provides.
(function () {
  const { registerPaymentMethod } = window.wc.wcBlocksRegistry;
  const { createElement } = window.wp.element;
  const { decodeEntities } = window.wp.htmlEntities;
  const data = window.wc.wcSettings.getSetting('stablevoy_data', {});
  const title = decodeEntities(data.title || '');
  const Content = () => createElement('p', null, decodeEntities(data.description || ''));

  registerPaymentMethod({
    name: 'stablevoy',
    label: createElement('span', null, title),
    content: createElement(Content),
    edit: createElement(Content),
    canMakePayment: () => true,
    ariaLabel: title,
    supports: { features: ['products'] },
  });
})();
