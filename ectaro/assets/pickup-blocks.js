/**
 * Ectaroship pickup point picker for the WooCommerce Checkout block.
 * Plain JS (no build step): wp.element.createElement instead of JSX.
 *
 * Shown under the shipping options when the selected rate is an Ectaroship pickup rate (rate meta ect_points).
 * The nearest point is preselected and saved at once; "Change" opens the list + map modal (pickup-modal.js).
 * The browser only sends { rateId, id } with extensionCartUpdate (namespace "ectaroship"); the server rebuilds the point
 * from its own answer when the order is created.
 */
(function () {
	'use strict';

	var registerPlugin = window.wp.plugins.registerPlugin;
	var createElement = window.wp.element.createElement;
	var useEffect = window.wp.element.useEffect;
	var useState = window.wp.element.useState;
	var useSelect = window.wp.data.useSelect;
	var Slot = window.wc.blocksCheckout.ExperimentalOrderShippingPackages;
	var extensionCartUpdate = window.wc.blocksCheckout.extensionCartUpdate;
	var apiFetch = window.wp.apiFetch;
	var S = (window.ectaroshipPickup || {}).strings || {};

	// Survives a re-mount of the component when the cart refreshes.
	var remembered = null;

	function metaValue(rate, key) {
		var m = (rate.meta_data || []).find(function (x) { return x.key === key; });
		return m ? m.value : null;
	}

	function selectedPickupRate(packages) {
		for (var i = 0; i < (packages || []).length; i++) {
			var rates = packages[i].shipping_rates || [];
			for (var j = 0; j < rates.length; j++) {
				if (rates[j].selected && rates[j].method_id === 'ectaroship' && metaValue(rates[j], 'ect_pickup_carrier')) {
					return rates[j];
				}
			}
		}
		return null;
	}

	function save(rateId, id) {
		return extensionCartUpdate({ namespace: 'ectaroship', data: { rateId: rateId, id: id } });
	}

	function Picker() {
		var packages = useSelect(function (select) { return select('wc/store/cart').getShippingRates(); }, []);
		var rate = selectedPickupRate(packages);
		var state = useState(remembered);
		var chosen = state[0];
		var setChosen = state[1];

		var points = [];
		if (rate) {
			try { points = JSON.parse(metaValue(rate, 'ect_points') || '[]') || []; } catch (e) { points = []; }
		}
		var rateId = rate ? rate.rate_id : null;
		var idsKey = points.map(function (p) { return p.id; }).join('|');

		function choose(p) {
			remembered = { rateId: rateId, id: p.id };
			setChosen(remembered);
			save(rateId, p.id);
		}

		// Preselect the nearest point so an order does not leave without one; also after the list changes (address change).
		useEffect(function () {
			if (rate && points.length && (!chosen || chosen.rateId !== rateId || !points.some(function (p) { return p.id === chosen.id; }))) {
				choose(points[0]);
			}
		}, [rateId, idsKey]);

		if (!rate) {
			return null;
		}
		if (!points.length) {
			// Pickup rate selected but the points are not known yet (no postcode): show the hint, save nothing.
			var hintCarrier = metaValue(rate, 'ect_pickup_carrier') || '';
			var hintLogo = window.EctaroshipPicker.logoUrl(hintCarrier);
			return createElement('div', { className: 'ectaroship-pickup ectaroship-pickup-hint' },
				createElement('div', { className: 'ectaroship-pickup-label' }, S.pickupPoint || 'Pickup point'),
				createElement('div', { className: 'ectaroship-card' },
					hintLogo ? createElement('img', { className: 'ectaroship-logo', src: hintLogo, alt: hintCarrier, onError: function (e) { e.currentTarget.style.display = 'none'; } }) : null,
					createElement('div', { className: 'ectaroship-card-body' },
						createElement('span', { className: 'ectaroship-pickup-address' }, S.enterAddress || 'Enter your address to see the pickup points near you.'))));
		}
		var current = chosen && chosen.rateId === rateId ? points.find(function (p) { return p.id === chosen.id; }) : null;
		current = current || points[0];
		var P = window.EctaroshipPicker;
		var l = P.lines(current);
		var carrier = metaValue(rate, 'ect_pickup_carrier') || '';
		var logo = P.logoUrl(carrier);
		var isNearest = current.id === points[0].id;

		return createElement('div', { className: 'ectaroship-pickup' },
			createElement('div', { className: 'ectaroship-pickup-label' }, S.pickupPoint || 'Pickup point'),
			createElement('div', { className: 'ectaroship-card' },
				logo ? createElement('img', { className: 'ectaroship-logo', src: logo, alt: carrier, onError: function (e) { e.currentTarget.style.display = 'none'; } }) : null,
				createElement('div', { className: 'ectaroship-card-body' },
					createElement('span', { className: 'ectaroship-pickup-name' }, l.name),
					createElement('span', { className: 'ectaroship-pickup-address' }, l.address),
					(l.distance || isNearest) ? createElement('span', { className: 'ectaroship-pickup-meta' },
						l.distance ? createElement('span', { className: 'ectaroship-pickup-distance' }, l.distance) : null,
						isNearest ? createElement('span', { className: 'ectaroship-badge' }, S.nearest || 'Nearest') : null) : null)),
			createElement('button', {
				type: 'button',
				className: 'ectaroship-change',
				'aria-label': (S.changeFor || 'Change pickup point: %s').replace('%s', l.name),
				onClick: function (e) {
					P.open({ points: points, carrier: carrier, selectedId: current.id, trigger: e.currentTarget, onSelect: choose });
				}
			}, S.change || 'Change'));
	}

	// This script only runs on the Checkout block page. Mark every Store API request made from here so the server
	// knows it is a checkout (not a cart) calculation: Java then also looks up the pickup points.
	if (apiFetch && apiFetch.use) {
		apiFetch.use(function (options, next) {
			var url = options.path || options.url || '';
			if (url.indexOf('/wc/store') !== -1) {
				options.headers = Object.assign({}, options.headers, { 'X-Ectaroship-Context': 'checkout' });
			}
			return next(options);
		});
	}

	// The slot is experimental in WooCommerce Blocks: without it there is nothing to render into.
	if (!Slot) {
		return;
	}

	registerPlugin('ectaroship-pickup', {
		scope: 'woocommerce-checkout',
		render: function () { return createElement(Slot, null, createElement(Picker)); }
	});
})();
