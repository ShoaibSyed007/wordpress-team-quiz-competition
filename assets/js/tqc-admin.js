/* TQC admin helpers: media picker, confirm prompts, QSM question search. */
(function (w, d) {
	'use strict';
	d.addEventListener('DOMContentLoaded', function () {
		d.addEventListener('click', function (e) {
			var b = e.target.closest('[data-confirm]');
			if (b && !w.confirm(b.getAttribute('data-confirm'))) { e.preventDefault(); e.stopPropagation(); }
		}, true);

		// Copy buttons: [data-tqc-copy="#id-of-input"]
		d.addEventListener('click', function (e) {
			var b = e.target.closest('[data-tqc-copy]');
			if (!b) { return; }
			var input = d.querySelector(b.getAttribute('data-tqc-copy'));
			if (!input) { return; }
			input.select();
			var done = function () { var old = b.textContent; b.textContent = '\u2713'; setTimeout(function () { b.textContent = old; }, 1500); };
			if (w.navigator.clipboard && w.navigator.clipboard.writeText) { w.navigator.clipboard.writeText(input.value).then(done, function () { d.execCommand('copy'); done(); }); }
			else { d.execCommand('copy'); done(); }
		});

		// Question categories: the list only applies when "selected" is chosen. (The server re-checks everything.)
		Array.prototype.forEach.call(d.querySelectorAll('[data-tqc-catmode]'), function (box) {
			var list = box.querySelector('[data-tqc-cats]');
			function sync() {
				var on = box.querySelector('input[type=radio]:checked');
				var selected = !!on && on.value === 'selected';
				list.classList.toggle('tqc-dim', !selected);
				Array.prototype.forEach.call(list.querySelectorAll('input'), function (i) { i.disabled = !selected; });
			}
			box.addEventListener('change', function (e) { if (e.target.type === 'radio') { sync(); } });
			sync();
		});

		Array.prototype.forEach.call(d.querySelectorAll('[data-tqc-media]'), function (box) {
			var input = box.querySelector('input[type=hidden]'), img = box.querySelector('img'), clear = box.querySelector('[data-clear]');
			box.querySelector('[data-pick]').addEventListener('click', function () {
				if (!w.wp || !w.wp.media) { return; }
				var frame = w.wp.media({ title: (w.TQC_ADMIN && TQC_ADMIN.i18n.choose) || 'Choose image', multiple: false, library: { type: 'image' } });
				frame.on('select', function () {
					var a = frame.state().get('selection').first().toJSON();
					input.value = a.id;
					img.src = (a.sizes && a.sizes.thumbnail) ? a.sizes.thumbnail.url : a.url; img.hidden = false; clear.hidden = false;
				});
				frame.open();
			});
			clear.addEventListener('click', function () { input.value = '0'; img.hidden = true; clear.hidden = true; });
		});

		var cfg = w.TQC_ADMIN; if (!cfg) { return; }
		Array.prototype.forEach.call(d.querySelectorAll('[data-tqc-qsearch]'), function (box) {
			var form = box.closest('form'), idInput = form.querySelector('input[name=question_id]');
			var q = d.createElement('input'); q.type = 'search'; q.placeholder = cfg.i18n.search || 'Search QSM questions';
			var list = d.createElement('ul'); list.hidden = true;
			box.appendChild(q); box.appendChild(list);
			var timer = null;
			q.addEventListener('input', function () {
				clearTimeout(timer);
				timer = setTimeout(function () {
					if (q.value.trim().length < 2) { list.hidden = true; return; }
					fetch(cfg.root + '/qsm/questions' + (cfg.root.indexOf('?') !== -1 ? '&' : '?') + 'limit=8&s=' + encodeURIComponent(q.value.trim()), { headers: { 'X-WP-Nonce': cfg.nonce }, credentials: 'same-origin' })
						.then(function (r) { return r.json(); })
						.then(function (data) {
							list.innerHTML = ''; list.hidden = false;
							var items = data.items || data;
							if (!items || !items.length) { var li = d.createElement('li'); li.textContent = cfg.i18n.none || 'No results'; list.appendChild(li); return; }
							items.forEach(function (it) {
								var li = d.createElement('li'), span = d.createElement('span'), btn = d.createElement('button');
								span.textContent = '#' + it.id + ' ' + (it.title || ''); btn.type = 'button'; btn.className = 'button button-small'; btn.textContent = cfg.i18n.use || 'Use';
								btn.addEventListener('click', function () { idInput.value = it.id; list.hidden = true; });
								li.appendChild(span); li.appendChild(btn); list.appendChild(li);
							});
						}).catch(function () { list.innerHTML = ''; var li = d.createElement('li'); li.textContent = cfg.i18n.failed || 'Search failed'; list.appendChild(li); list.hidden = false; });
				}, 300);
			});
		});
	});
})(window, document);
