/**
 * NAHTLOS Connector — „Bezahlung vor Ort (Workshops)“ in der Block-Kasse (ab 1.13.1).
 * Ohne Build-Schritt: nutzt die globalen wc/wp-Pakete der Block-Kasse.
 * Ob die Zahlungsart erscheint, entscheidet der Server (is_available → nur reine Workshop-Warenkörbe);
 * die Block-Kasse zeigt nur Zahlungsarten, die der Warenkorb des Servers als verfügbar meldet.
 */
(function () {
    var reg = window.wc && window.wc.wcBlocksRegistry, settings = window.wc && window.wc.wcSettings, el = window.wp && window.wp.element;
    if (!reg || !settings || !el) return;
    var d = settings.getSetting('nahtlos_vor_ort_data', {});
    var titel = d.title || 'Bezahlung vor Ort beim Workshop';
    var Inhalt = function () { return el.createElement('div', null, d.description || ''); };
    reg.registerPaymentMethod({
        name: 'nahtlos_vor_ort',
        label: el.createElement('span', null, titel),
        ariaLabel: titel,
        content: el.createElement(Inhalt, null),
        edit: el.createElement(Inhalt, null),
        canMakePayment: function () { return true; },
        supports: { features: d.supports || ['products'] }
    });
})();
