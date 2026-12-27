(function () {
	function get(el, name) {
		return el.getAttribute('data-perfhours-' + name);
	}

	function json(el, name) {
		try {
			return JSON.parse(get(el, name));
		} catch (e) {}
	}

	function each(sel, fn) {
		[].forEach.call(document.querySelectorAll(sel), fn);
	}

	function covered(el, now) {
		return now < get(el, 'until') && json(el, 'intervals');
	}

	function label(el, now) {
		var list = covered(el, now);
		if (!list) {
			return;
		}
		var open, edge, labels, i = 0;
		for (; i < list.length && !(edge >= 0); i++) {
			open = list[i][0] <= now && now < list[i][1];
			edge = open ? 1 : list[i][0] > now ? 0 : edge;
		}
		var left = edge >= 0 ? list[--i][edge] - now : 0;
		var near = left > 0 && left <= +get(el, 'soon-window');
		var k = open ? ['open', 'closes-in', 'closing', 'open-until'] : ['closed', 'opens-in', 'opening', 'opens-at'];
		var text = get(el, 'text-' + k[0]);
		var count = get(el, 'text-' + k[1]);
		var soon = get(el, 'text-' + k[2] + '-soon');
		var until = get(el, 'text-' + k[3]);
		var u = json(el, 'units');
		var m = Math.ceil(left / 60);
		var h = m / 60 | 0;

		el.removeAttribute('data-perfhours-soon');
		if (near && count && u) {
			m %= 60;
			text = count.replace('{time}', (h ? h + ' ' + u.h + ' ' + (m > 9 ? '' : 0) : '') + m + ' ' + u.min);
		} else if (near && soon) {
			text = soon;
			el.setAttribute('data-perfhours-soon', k[2]);
		} else if (left && until && (labels = json(el, 'labels'))) {
			text = until.replace('{time}', labels[i][edge][left > get(el, 'long-after') ? 1 : 0]);
		}
		el.textContent = text;
		el.setAttribute('data-perfhours-state', k[0]);
		return near && count && u;
	}

	function perfhoursTick() {
		var ms = Date.now();
		var more;
		each('.perfhours-label', function (el) {
			more = label(el, ms / 1000) || more;
		});
		if (more) {
			setTimeout(perfhoursTick, 60000 - (ms % 60000));
		}
	}

	var now = Date.now() / 1000;
	each('[data-perfhours-days]', function (table) {
		(json(table, 'days') || []).forEach(function (day) {
			var row = table.tBodies[0].rows[day[2]];
			if (day[0] <= now && now < day[1] && row) {
				row.setAttribute('aria-current', 'date');
				row.classList.add('perfhours-today');
			}
		});
	});
	each('[data-perfhours-if]', function (el) {
		var list = covered(el, now);
		if (list && list.some(function (r) {
			return r[0] <= now && now < r[1];
		}) == (get(el, 'if') == 'open')) {
			el.hidden = el.style.display = '';
		}
	});
	perfhoursTick();
})();
