/**
 * Ectaroship pickup point picker for the classic (shortcode) checkout.
 * The server prints an empty <div class="ectaroship-pickup-classic" data-rate-id data-points> under the selected pickup rate;
 * this script fills it (chosen point + "Change" link -> modal) and keeps a hidden field "ectaroship_pickup" = {rateId, id}
 * in the checkout form. The server only trusts the id and rebuilds the point from its own answer at order creation.
 */
jQuery(function ($) {
	'use strict';

	var P = window.EctaroshipPicker;
	var S = (window.ectaroshipPickup || {}).strings || {};
	var chosen = null;

	function sync() {
		var $form = $('form.checkout');
		var $in = $form.find('input[name="ectaroship_pickup"]');
		var $box = $('.ectaroship-pickup-classic').first();
		if (!$box.length) {
			$in.remove();
			return;
		}
		var points = [];
		try { points = JSON.parse($box.attr('data-points')) || []; } catch (e) { points = []; }
		var rateId = $box.attr('data-rate-id');
		if (!points.length) {
			$in.remove();
			return;
		}
		if (!chosen || chosen.rateId !== rateId || !points.some(function (p) { return p.id === chosen.id; })) {
			chosen = { rateId: rateId, id: points[0].id };
		}
		var current = points.filter(function (p) { return p.id === chosen.id; })[0];
		var l = P.lines(current);

		$box.empty()
			.append($('<div class="ectaroship-pickup-label"></div>').text(S.pickupPoint || 'Pickup point'))
			.append($('<div class="ectaroship-pickup-chosen"></div>')
				.append($('<span class="ectaroship-pickup-name"></span>').text(l.name))
				.append($('<span class="ectaroship-pickup-address"></span>').text(l.address + (l.distance ? ' (' + l.distance + ')' : ''))))
			.append($('<button type="button" class="ectaroship-change"></button>')
				.text(S.change || 'Change')
				.attr('aria-label', (S.changeFor || 'Change pickup point: %s').replace('%s', l.name))
				.on('click', function (e) {
					e.preventDefault();
					P.open({
						points: points,
						selectedId: chosen.id,
						trigger: e.currentTarget,
						onSelect: function (p) { chosen = { rateId: rateId, id: p.id }; sync(); }
					});
				}));

		if (!$in.length) {
			$in = $('<input type="hidden" name="ectaroship_pickup">').appendTo($form);
		}
		$in.val(JSON.stringify(chosen));
	}

	$(document.body).on('updated_checkout', sync);
	// WooCommerce fires checkout_place_order with triggerHandler on the form (no bubbling): bind to the form itself.
	$('form.checkout').on('checkout_place_order', function () { sync(); return true; });
	sync();
});
