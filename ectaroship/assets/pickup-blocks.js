/**
 * EC-1623 spike: pickup point picker for the WooCommerce Checkout block.
 * Plain JS (no build step): wp.element.createElement instead of JSX.
 * Shown under the shipping options when the selected rate is an Ectaroship pickup rate
 * (rate meta ect_points). The choice goes to the server with extensionCartUpdate
 * (namespace "ectaroship") and is stored in the WC session; the order gets it at checkout.
 */
(function () {
	const { registerPlugin } = window.wp.plugins;
	const { createElement: el, useEffect, useState } = window.wp.element;
	const { useSelect } = window.wp.data;
	const { ExperimentalOrderShippingPackages, extensionCartUpdate } = window.wc.blocksCheckout;

	function metaValue(rate, key) {
		const m = (rate.meta_data || []).find((x) => x.key === key);
		return m ? m.value : null;
	}

	function selectedPickupRate(packages) {
		for (const pkg of packages || []) {
			for (const rate of pkg.shipping_rates || []) {
				if (rate.selected && rate.method_id === 'ectaroship' && metaValue(rate, 'ect_points')) {
					return rate;
				}
			}
		}
		return null;
	}

	function save(rate, point) {
		return extensionCartUpdate({
			namespace: 'ectaroship',
			data: Object.assign({ rateId: rate.rate_id, carrier: metaValue(rate, 'ect_pickup_carrier') || '' }, point),
		});
	}

	function Picker() {
		const packages = useSelect((select) => select('wc/store/cart').getShippingRates(), []);
		const rate = selectedPickupRate(packages);
		const [chosen, setChosen] = useState(null);

		let points = [];
		if (rate) {
			try { points = JSON.parse(metaValue(rate, 'ect_points')) || []; } catch (e) { points = []; }
		}
		const rateId = rate ? rate.rate_id : null;
		const firstId = points.length ? points[0].id : null;

		// Default to the nearest point so an order never leaves without one.
		useEffect(() => {
			if (rate && points.length && (!chosen || chosen.rateId !== rateId || !points.some((p) => p.id === chosen.id))) {
				const p = points[0];
				setChosen({ rateId, id: p.id });
				save(rate, p);
			}
		}, [rateId, firstId]);

		if (!rate || !points.length) {
			return null;
		}
		return el('div', { className: 'ectaroship-pickup' },
			el('label', { htmlFor: 'ectaroship-pickup-select' }, 'Afhaalpunt / Pickup point'),
			el('select', {
				id: 'ectaroship-pickup-select',
				value: chosen && chosen.rateId === rateId ? chosen.id : firstId,
				onChange: (e) => {
					const p = points.find((x) => x.id === e.target.value);
					if (p) { setChosen({ rateId, id: p.id }); save(rate, p); }
				},
			}, points.map((p) => el('option', { key: p.id, value: p.id },
				`${p.name}, ${p.street} ${p.houseNo}, ${p.city}` + (p.distanceKm != null ? ` (${Number(p.distanceKm).toFixed(1)} km)` : '')))));
	}

	registerPlugin('ectaroship-pickup', {
		scope: 'woocommerce-checkout',
		render: () => el(ExperimentalOrderShippingPackages, null, el(Picker)),
	});
})();
