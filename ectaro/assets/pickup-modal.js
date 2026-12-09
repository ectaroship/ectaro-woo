/**
 * Ectaroship pickup point picker: shared list + map modal (Leaflet is bundled, tiles come from the server's map settings).
 * Used by the block checkout (pickup-blocks.js) and the classic checkout (pickup-classic.js).
 * Plain JS, no build step.
 */
(function () {
	'use strict';

	var cfg = window.ectaroshipPickup || { strings: {}, map: {} };
	var S = cfg.strings || {};
	var Leaflet = window.L;
	var active = null;

	function fmtDistance(p) {
		if (p.distanceKm === undefined || p.distanceKm === null || isNaN(Number(p.distanceKm))) {
			return '';
		}
		return (S.distance || '%s km').replace('%s', Number(p.distanceKm).toFixed(1));
	}

	/** URL of the bundled carrier logo, or '' for an unknown carrier. */
	function logoUrl(carrier) {
		var k = String(carrier || '').toLowerCase();
		var map = cfg.carriers || {};
		return Object.prototype.hasOwnProperty.call(map, k) ? map[k] : '';
	}

	function logoNode(carrier, cls) {
		var url = logoUrl(carrier);
		if (!url) { return null; }
		var img = document.createElement('img');
		img.className = cls || 'ectaroship-logo';
		img.src = url;
		img.alt = carrier;
		img.setAttribute('loading', 'lazy');
		img.onerror = function () { if (img.parentNode) { img.parentNode.removeChild(img); } };
		return img;
	}

	/** Display lines of a point. */
	function lines(p) {
		var street = [p.street, p.houseNo].filter(Boolean).join(' ');
		var city = [p.postalCode, p.city].filter(Boolean).join(' ');
		return {
			name: p.name || '',
			address: [street, city].filter(Boolean).join(', '),
			distance: fmtDistance(p)
		};
	}

	function node(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) { n.className = cls; }
		if (text !== undefined && text !== null) { n.textContent = text; }
		return n;
	}

	function pinIcon(selected) {
		return Leaflet.divIcon({
			className: 'ectaroship-pin' + (selected ? ' ectaroship-pin-selected' : ''),
			html: '<span></span>',
			iconSize: selected ? [38, 38] : [20, 20],
			iconAnchor: selected ? [19, 19] : [10, 10]
		});
	}

	function focusables(root) {
		return Array.prototype.slice.call(root.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'))
			.filter(function (e) { return !e.disabled && e.offsetParent !== null; });
	}

	function close() {
		if (!active) { return; }
		var a = active;
		active = null;
		document.removeEventListener('keydown', a.onKey, true);
		if (a.map) { a.map.remove(); }
		a.backdrop.parentNode.removeChild(a.backdrop);
		document.documentElement.classList.remove('ectaroship-modal-open');
		var back = a.trigger && document.body.contains(a.trigger) ? a.trigger : document.querySelector('.ectaroship-change');
		if (back) { back.focus(); }
	}

	/**
	 * Open the modal.
	 * @param {{points: Array, selectedId: string, onSelect: function(Object), trigger: Element}} opts
	 */
	function open(opts) {
		close();
		var points = opts.points || [];
		var carrier = opts.carrier || '';
		var sel = opts.selectedId || (points[0] && points[0].id);
		var markers = {};
		var items = {};

		var backdrop = node('div', 'ectaroship-modal-backdrop');
		var dialog = node('div', 'ectaroship-modal');
		dialog.setAttribute('role', 'dialog');
		dialog.setAttribute('aria-modal', 'true');
		dialog.setAttribute('aria-labelledby', 'ectaroship-modal-title');

		var head = node('div', 'ectaroship-modal-head');
		var title = node('h2', 'ectaroship-modal-title', S.chooseTitle || 'Choose a pickup point');
		title.id = 'ectaroship-modal-title';
		var closeBtn = node('button', 'ectaroship-modal-close', '×');
		closeBtn.type = 'button';
		closeBtn.setAttribute('aria-label', S.close || 'Close');
		head.appendChild(title);
		head.appendChild(closeBtn);

		var body = node('div', 'ectaroship-modal-body');
		var list = node('ul', 'ectaroship-list');
		list.setAttribute('aria-label', S.list || 'Pickup points');
		var mapEl = node('div', 'ectaroship-map');
		mapEl.setAttribute('role', 'region');
		mapEl.setAttribute('aria-label', S.map || 'Map');

		var foot = node('div', 'ectaroship-modal-foot');
		var confirm = node('button', 'ectaroship-confirm', S.choose || 'Choose this pickup point');
		confirm.type = 'button';
		foot.appendChild(confirm);

		function paint() {
			points.forEach(function (p) {
				var on = p.id === sel;
				var b = items[p.id];
				b.classList.toggle('is-selected', on);
				b.setAttribute('aria-pressed', on ? 'true' : 'false');
				if (markers[p.id]) {
					markers[p.id].setIcon(pinIcon(on));
					markers[p.id].setZIndexOffset(on ? 1000 : 0);
				}
			});
		}

		function choose(id, fromMarker) {
			sel = id;
			paint();
			var m = markers[id];
			if (m && a.map) { a.map.panTo(m.getLatLng()); }
			if (fromMarker && items[id]) { items[id].scrollIntoView({ block: 'nearest' }); }
		}

		points.forEach(function (p) {
			var li = node('li');
			var b = node('button', 'ectaroship-item');
			b.type = 'button';
			var l = lines(p);
			var lg = logoNode(carrier, 'ectaroship-logo');
			if (lg) { b.appendChild(lg); }
			var txt = node('span', 'ectaroship-item-text');
			txt.appendChild(node('span', 'ectaroship-item-name', l.name));
			txt.appendChild(node('span', 'ectaroship-item-address', l.address));
			var meta = node('span', 'ectaroship-item-meta');
			if (l.distance) { meta.appendChild(node('span', 'ectaroship-item-distance', l.distance)); }
			if (points[0] && p.id === points[0].id) { meta.appendChild(node('span', 'ectaroship-badge', S.nearest || 'Nearest')); }
			if (meta.childNodes.length) { txt.appendChild(meta); }
			b.appendChild(txt);
			b.addEventListener('click', function () { choose(p.id, false); });
			items[p.id] = b;
			li.appendChild(b);
			list.appendChild(li);
		});

		body.appendChild(list);
		body.appendChild(mapEl);
		dialog.appendChild(head);
		dialog.appendChild(body);
		dialog.appendChild(foot);
		backdrop.appendChild(dialog);

		var a = {
			backdrop: backdrop,
			trigger: opts.trigger,
			map: null,
			onKey: function (e) {
				if (e.key === 'Escape' || e.key === 'Esc') {
					e.preventDefault();
					e.stopPropagation();
					close();
					return;
				}
				if (e.key === 'Tab') {
					var f = focusables(dialog);
					if (!f.length) { return; }
					var first = f[0], last = f[f.length - 1];
					if (!dialog.contains(document.activeElement)) {
						e.preventDefault();
						first.focus();
					} else if (e.shiftKey && document.activeElement === first) {
						e.preventDefault();
						last.focus();
					} else if (!e.shiftKey && document.activeElement === last) {
						e.preventDefault();
						first.focus();
					}
				}
			}
		};
		active = a;

		closeBtn.addEventListener('click', close);
		backdrop.addEventListener('mousedown', function (e) { if (e.target === backdrop) { close(); } });
		confirm.addEventListener('click', function () {
			var p = points.filter(function (x) { return x.id === sel; })[0];
			close();
			if (p && opts.onSelect) { opts.onSelect(p); }
		});

		document.body.appendChild(backdrop);
		document.documentElement.classList.add('ectaroship-modal-open');
		document.addEventListener('keydown', a.onKey, true);

		var withCoords = points.filter(function (p) { return typeof p.latitude === 'number' && typeof p.longitude === 'number'; });
		if (Leaflet && withCoords.length && cfg.map && cfg.map.tileUrl) {
			a.map = Leaflet.map(mapEl, { zoomControl: true, keyboard: true }).setView([withCoords[0].latitude, withCoords[0].longitude], 14);
			// OpenStreetMap's tile policy asks for a link to its copyright page; any other host keeps its plain-text attribution.
			var attribution = /^https:\/\/tile\.openstreetmap\.org\//.test(cfg.map.tileUrl)
				? '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors'
				: (cfg.map.attribution || '');
			Leaflet.tileLayer(cfg.map.tileUrl, { attribution: attribution, maxZoom: 19 }).addTo(a.map);
			withCoords.forEach(function (p) {
				var m = Leaflet.marker([p.latitude, p.longitude], { icon: pinIcon(false), title: p.name || '', alt: p.name || '', keyboard: true }).addTo(a.map);
				m.on('click', function () { choose(p.id, true); });
				markers[p.id] = m;
			});
			if (withCoords.length > 1) {
				a.map.fitBounds(Leaflet.latLngBounds(withCoords.map(function (p) { return [p.latitude, p.longitude]; })), { padding: [30, 30], maxZoom: 16 });
			}
			a.map.invalidateSize();
		} else {
			mapEl.style.display = 'none';
			dialog.classList.add('no-map');
		}
		paint();
		if (items[sel]) {
			items[sel].focus();
			items[sel].scrollIntoView({ block: 'nearest' });
		} else {
			confirm.focus();
		}
	}

	window.EctaroshipPicker = { open: open, close: close, lines: lines, logoUrl: logoUrl, logoNode: logoNode };
})();
