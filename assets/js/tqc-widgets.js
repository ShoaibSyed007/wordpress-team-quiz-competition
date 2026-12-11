/*! TQC leaderboard widget live refresh (read-only). */
(function (w, d) {
	'use strict';
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function row(r, i) {
		var img = r.logo_url ? '<img src="' + esc(r.logo_url) + '" alt="">' : '';
		return '<tr class="' + (r.status === 'eliminated' ? 'tqc-out' : '') + '"><td>' + (i + 1) + '</td><td><span class="tqc-wteam">' + img + '<span>' + esc(r.name) + '</span></span></td><td class="num">' + (r.score | 0) + '</td><td class="num">' + (r.correct | 0) + '</td><td class="num">' + (r.incorrect | 0) + '</td></tr>';
	}
	function bind(box) {
		if (box.getAttribute('data-live') !== '1') { return; }
		var id = box.getAttribute('data-tqc-leaderboard'), root = box.getAttribute('data-root').replace(/\/+$/, ''), token = box.getAttribute('data-token');
		var last = '';
		function poll() {
			var headers = { 'Accept': 'application/json' };
			if (token) { headers['X-TQC-Token'] = token; }
			fetch(root + '/competitions/' + id + '/leaderboard', { headers: headers, credentials: 'same-origin', cache: 'no-store' })
				.then(function (r) { return r.ok ? r.json() : null; })
				.then(function (data) {
					if (data && data.rows) {
						var html = data.rows.map(row).join('');
						if (html !== last) { last = html; box.querySelector('tbody').innerHTML = html; }
					}
				}).catch(function () { /* keep showing the last data */ })
				.then(function () { setTimeout(poll, 5000); });
		}
		setTimeout(poll, 5000);
	}
	d.addEventListener('DOMContentLoaded', function () {
		Array.prototype.forEach.call(d.querySelectorAll('[data-tqc-leaderboard]'), bind);
	});
})(window, document);
