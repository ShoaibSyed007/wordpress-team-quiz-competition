/*! TQC presentation screen (read-only). Renders server state; never sends actions. */
(function (w, d) {
	'use strict';
	var TQC = w.TQC, el = TQC.el, esc = TQC.esc;

	function init(root, cfg) {
		var api = new TQC.Api({ root: cfg.root, token: cfg.token, nonce: cfg.nonce, refreshUrl: cfg.refreshUrl });
		var S = { stageKey: '', boardKey: '', fbKey: null, first: true, state: null, status: 'online' };
		var labels = cfg.i18n || {};
		function t(k, f) { return labels[k] || f; }

		root.classList.add('tqc-app', 'tqc-display');
		root.innerHTML = '';
		var header = el('header', { 'class': 'tqc-d-header' });
		var stage = el('main', { 'class': 'tqc-d-stage', 'aria-live': 'polite' });
		var side = el('aside', { 'class': 'tqc-d-side' });
		var body = el('div', { 'class': 'tqc-d-body' }, [stage, side]);
		var banner = el('div', { 'class': 'tqc-d-banner', role: 'status', hidden: 'hidden' });
		var overlayFb = el('div', { 'class': 'tqc-d-feedback', hidden: 'hidden', 'aria-live': 'assertive' });
		var overlayPause = el('div', { 'class': 'tqc-d-pause', hidden: 'hidden' }, [el('div', { text: t('paused', 'Paused') })]);
		var unlock = el('button', { 'class': 'tqc-d-unlock', type: 'button', onclick: function () {
			TQC.Sound.unlock();
			unlock.remove();
			updateControls();
		} }, [el('span', { 'class': 'tqc-d-unlock-icon', text: '▶' }), el('span', { text: t('start', 'Click to start the show') }), el('small', { text: t('start_hint', 'Enables sound and full-screen controls') })]);
		// Decoration (aria-hidden): mosque skyline, two hanging lanterns, a pointed-arch valance under the header.
		var LANTERN = '<svg viewBox="0 0 60 150" aria-hidden="true"><path d="M30 0V30" stroke="#e3bf55" stroke-width="2"/><path d="M22 34Q30 22 38 34Z" fill="#e3bf55"/><rect x="24" y="33" width="12" height="6" fill="#b8921f"/><path d="M14 42H46L51 84L42 114H18L9 84Z" fill="#b8921f" stroke="#f6dc86" stroke-width="2"/><path d="M20 48H40L44 84L38 108H22L16 84Z" fill="#ffe9a8" opacity=".92"/><path d="M30 48V108M20 78H40" stroke="#b8921f" stroke-width="2"/><rect x="20" y="114" width="20" height="8" rx="2" fill="#e3bf55"/><path d="M30 122V138" stroke="#e3bf55" stroke-width="2"/><circle cx="30" cy="142" r="5" fill="#f6dc86"/></svg>';
		root.appendChild(el('div', { 'class': 'tqc-d-skyline', 'aria-hidden': 'true' }));
		root.appendChild(el('div', { 'class': 'tqc-d-lantern l', 'aria-hidden': 'true', html: LANTERN }));
		root.appendChild(el('div', { 'class': 'tqc-d-lantern r', 'aria-hidden': 'true', html: LANTERN }));
		root.appendChild(el('div', { 'class': 'tqc-d-lantern l2', 'aria-hidden': 'true', html: LANTERN }));
		root.appendChild(el('div', { 'class': 'tqc-d-lantern r2', 'aria-hidden': 'true', html: LANTERN }));
		root.appendChild(header); root.appendChild(el('div', { 'class': 'tqc-d-valance', 'aria-hidden': 'true' })); root.appendChild(body); root.appendChild(overlayFb); root.appendChild(overlayPause); root.appendChild(banner); root.appendChild(unlock);

		/* ---- header controls ---- */
		var titleBox = el('div', { 'class': 'tqc-d-title' });
		// Emblem in the middle of the header: the configured logo on a cream arch badge, or a built-in book-and-crescent.
		var EMBLEM = '<svg viewBox="0 0 80 76" aria-hidden="true"><path d="M40 4C30 18 24 20 10 26V60H70V26C56 20 50 18 40 4Z" fill="#0a4a3c" stroke="#b8921f" stroke-width="2"/><path d="M22 44C30 41 36 43 40 47C44 43 50 41 58 44V58C50 55 44 57 40 61C36 57 30 55 22 58Z" fill="#fdfaf0" stroke="#b8921f" stroke-width="1.5"/><path d="M40 47V61" stroke="#b8921f" stroke-width="1.5"/><path d="M45 14A8 8 0 1 0 45 30A6.4 6.4 0 1 1 45 14Z" fill="#e3bf55"/></svg>';
		var brand = el('div', { 'class': 'tqc-d-brand' }, [el('div', { 'class': 'tqc-d-emblem' }, [cfg.brandLogo ? el('img', { src: cfg.brandLogo, alt: cfg.brandAlt || '' }) : el('span', { html: EMBLEM })])]);
		if (cfg.brandHidden) { brand = el('div', { 'class': 'tqc-d-brand is-empty' }); }
		var controls = el('div', { 'class': 'tqc-d-controls' });
		var soundBtn = el('button', { type: 'button', 'class': 'tqc-d-btn', 'aria-label': t('sound', 'Sound'), onclick: function () {
			TQC.Sound.unlock();
			TQC.Sound.setEnabled(!TQC.Sound.isEnabled());
			if (TQC.Sound.isEnabled()) { TQC.Sound.play('correct'); }
			updateControls();
		} });
		var fsBtn = el('button', { type: 'button', 'class': 'tqc-d-btn', 'aria-label': t('fullscreen', 'Full screen'), onclick: function () {
			if (d.fullscreenElement) { d.exitFullscreen(); }
			else if (d.documentElement.requestFullscreen) { d.documentElement.requestFullscreen(); }
		} }, ['⛶ ' + t('fullscreen', 'Full screen')]);
		controls.appendChild(soundBtn); controls.appendChild(fsBtn);
		var bsmNode = el('div', { 'class': 'tqc-d-bsm', dir: 'rtl', lang: 'ar', text: 'بسم الله الرحمن الرحیم' });
		// Left: logo + title + round + LIVE. Middle: emblem with the two buttons under it. Right: Bismillah + logo.
		function sideLogo(url, cls) {
			return url ? el('div', { 'class': 'tqc-d-sidelogo ' + cls }, [el('img', { src: url, alt: '' })]) : null;
		}
		header.appendChild(el('div', { 'class': 'tqc-d-left' }, [sideLogo(cfg.logoLeft, 'is-left'), titleBox]));
		header.appendChild(el('div', { 'class': 'tqc-d-center' }, [brand, controls]));
		header.appendChild(el('div', { 'class': 'tqc-d-right' }, [bsmNode, sideLogo(cfg.logoRight, 'is-right')]));
		// The lanterns hang just under the header, whatever height it ends up with.
		// Standalone live screen only: shrink text step by step until everything fits the display, so nothing
		// needs scrolling. (Embedded in a page, the screen flows normally.)
		var isScreen = d.body.classList.contains('tqc-screen');
		function fit() {
			if (!isScreen) { return; }
			var f = 1;
			root.style.setProperty('--tqc-fit', '1');
			// Too tall if the page body, or any card whose content may spill (question card, panels, scoreboard), overflows.
			var boxes = root.querySelectorAll('.tqc-d-qcard, .tqc-d-panel, .tqc-d-board');
			function tooTall() {
				if (body.scrollHeight > body.clientHeight + 1) { return true; }
				for (var i = 0; i < boxes.length; i++) { if (boxes[i].scrollHeight > boxes[i].clientHeight + 1) { return true; } }
				return false;
			}
			while (f > 0.4 && tooTall()) { f -= 0.03; root.style.setProperty('--tqc-fit', f.toFixed(2)); }
		}
		w.addEventListener('resize', function () { w.requestAnimationFrame(fit); });
		function sizeHead() { root.style.setProperty('--tqc-head', (header.offsetHeight + 18) + 'px'); }
		w.addEventListener('resize', sizeHead);
		function updateControls() {
			soundBtn.textContent = (TQC.Sound.isEnabled() ? '🔊 ' : '🔇 ') + (TQC.Sound.isEnabled() ? t('sound_on', 'Sound on') : t('sound_off', 'Sound off'));
			soundBtn.setAttribute('aria-pressed', TQC.Sound.isEnabled() ? 'true' : 'false');
		}
		updateControls();

		/* ---- render helpers ---- */
		function teamLogo(team, cls) {
			if (team && team.logo_url) { return el('img', { 'class': cls || 'tqc-d-logo', src: team.logo_url, alt: '' }); }
			var initial = team && team.name ? team.name.trim().charAt(0).toUpperCase() : '?';
			var n = el('span', { 'class': (cls || 'tqc-d-logo') + ' tqc-d-logo-ph', text: initial });
			if (team && team.color) { n.style.background = team.color; }
			return n;
		}

		/* ---- avatars: coloured star circles for teams; a shield with a trophy for the team on the clock ---- */
		var PALETTE = ['#22c55e', '#3b82f6', '#8b5cf6', '#f97316', '#14b8a6', '#ec4899', '#eab308', '#ef4444'];
		var STAR = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3 6.1 20.6l1.3-6.6L2.5 9.4l6.6-.8z" fill="#fff"/></svg>';
		var SHIELD = '<svg viewBox="0 0 60 68" aria-hidden="true"><path d="M30 3L55 11V34C55 50 43 61 30 65C17 61 5 50 5 34V11Z" fill="#0a3a30" stroke="#e3bf55" stroke-width="3"/><path d="M19 18H41V28C41 35 36 40 30 40C24 40 19 35 19 28Z" fill="#e3bf55"/><path d="M19 21H13C13 28 16 31 20 32M41 21H47C47 28 44 31 40 32" fill="none" stroke="#e3bf55" stroke-width="2.5"/><path d="M30 40V47M23 51H37" stroke="#e3bf55" stroke-width="3.5" stroke-linecap="round"/><path d="M30 22l1.8 3.6 4 .6-2.9 2.8.7 4L30 31l-3.6 1.9.7-4-2.9-2.8 4-.6z" fill="#0a3a30"/></svg>';
		function avatar(team, i) {
			if (team && team.logo_url) { return el('img', { 'class': 'tqc-d-av', src: team.logo_url, alt: '' }); }
			var a = el('span', { 'class': 'tqc-d-av', 'aria-hidden': 'true', html: STAR });
			a.style.background = (team && team.color) ? team.color : PALETTE[(i || 0) % PALETTE.length];
			return a;
		}
		var PEOPLE = '<svg viewBox="0 0 60 68" aria-hidden="true"><path d="M30 3L55 11V34C55 50 43 61 30 65C17 61 5 50 5 34V11Z" fill="#0a3a30" stroke="#e3bf55" stroke-width="3"/><circle cx="22" cy="26" r="5" fill="#e3bf55"/><circle cx="38" cy="26" r="5" fill="#e3bf55"/><path d="M12 46C12 38 16 34 22 34S32 38 32 46ZM28 46C28 38 32 34 38 34S48 38 48 46Z" fill="#e3bf55"/></svg>';
		function stripIcon(team) {
			if (team && team.general) { return el('span', { 'class': 'tqc-d-shield', 'aria-hidden': 'true', html: PEOPLE }); }
			if (team && team.logo_url) { return el('img', { 'class': 'tqc-d-logo', src: team.logo_url, alt: '' }); }
			return el('span', { 'class': 'tqc-d-shield', 'aria-hidden': 'true', html: SHIELD });
		}
		function totalBox(n) {
			return el('div', { 'class': 'tqc-d-total' }, [el('span', { html: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h10v5a5 5 0 0 1-10 0zM7 5H3c0 4 2 6 4 6.5M17 5h4c0 4-2 6-4 6.5M12 13v4M8 21h8M10 17h4" fill="currentColor" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>' }), el('span', { text: t('total_teams', 'Total Teams') + ': ' }), el('b', { text: String(n) })]);
		}
		// 00:25 style clock
		function clock(ms) {
			var sec = Math.max(0, Math.ceil(ms / 1000)), m = Math.floor(sec / 60), r = sec % 60;
			return (m < 10 ? '0' : '') + m + ':' + (r < 10 ? '0' : '') + r;
		}

		function renderTitle(s) {
			titleBox.innerHTML = '';
			if (s.competition.logo_url) { titleBox.appendChild(el('img', { 'class': 'tqc-d-comp-logo', src: s.competition.logo_url, alt: '' })); }
			// The last word of the title is set in gold, as on the poster.
			var words = String(s.competition.title || '').trim().split(/\s+/), last = words.pop() || '';
			var h1 = el('h1', { dir: 'auto' }, [words.length ? words.join(' ') + ' ' : '', el('b', { text: last })]);
			var txt = el('div', null, [h1]);
			var line = el('div', { 'class': 'tqc-d-round' });
			if (s.round) {
				line.appendChild(el('span', { dir: 'auto', text: (s.round.title || (t('round', 'Round') + ' ' + s.round.number)) + (s.round.kind === 'reserve' ? '' : (/^\s*(Round|راؤنڈ)\s*\d+\s*$/i.test(String(s.round.title || '')) || !s.round.title ? ' / ' + s.round.total : ' · ' + s.round.number + '/' + s.round.total)) }));
				if (s.round.kind === 'reserve') { line.appendChild(el('span', { 'class': 'tqc-d-chip is-reserve', text: t('reserve_mode', 'Reserve Quiz') })); }
			}
			line.appendChild(el('span', { 'class': 'tqc-d-chip st-' + statusKey(s), text: statusText(s) }));
			txt.appendChild(line);
			titleBox.appendChild(txt);
		}

		function buildQuestion(s) {
			var q = s.question, wrap = el('div', { 'class': 'tqc-d-qwrap' });
			var strip = el('div', { 'class': 'tqc-d-strip' });
			if (s.team) {
				var banner2 = el('div', { 'class': 'tqc-d-team' }, [
					stripIcon(s.team),
					el('div', null, [el('div', { 'class': 'tqc-d-team-label', text: s.team.general ? t('general_for', 'Question for everyone') : t('now_playing', 'Now playing') }), el('div', { 'class': 'tqc-d-team-name', text: s.team.name, dir: 'auto' })])
				]);
				if (s.team.color) { banner2.style.setProperty('--tqc-accent', s.team.color); }
				strip.appendChild(banner2);
			}
			var meta = s.turn.general ? el('div', { 'class': 'tqc-d-qmeta is-general' }, [
				el('span', { text: t('general_audience', 'General Audience') }),
				el('span', { text: t('general_note', 'No points') })
			]) : el('div', { 'class': 'tqc-d-qmeta' }, [
				el('span', { text: t('question', 'Question') + ' ' + s.turn.seq + ' / ' + s.turn.per_team }),
				el('span', { text: t('turn', 'Turn') + ' ' + s.turn.order + ' / ' + s.turn.of })
			]);
			// The timer is a ring (drawn by tickTimer from the server deadline) inside a gold eight-pointed star.
			var ring = d.createElementNS('http://www.w3.org/2000/svg', 'svg');
			ring.setAttribute('class', 'tqc-d-ring'); ring.setAttribute('viewBox', '0 0 120 120'); ring.setAttribute('aria-hidden', 'true');
			ring.innerHTML = '<circle class="track" cx="60" cy="60" r="52"/><circle class="arc" cx="60" cy="60" r="52" stroke-dasharray="326.7" stroke-dashoffset="0"/>';
			var timer = el('div', { 'class': 'tqc-d-timer', role: 'timer' }, [ring, el('div', { 'class': 'tqc-d-timer-num', text: '--:--' }), el('div', { 'class': 'tqc-d-timer-bar' }, [el('i')])]);
			strip.appendChild(timer);
			wrap.appendChild(strip);
			if (!q) {
				wrap.appendChild(el('div', { 'class': 'tqc-d-ready', text: t('get_ready', 'Get ready...') }));
				return wrap;
			}
			var qdir = TQC.questionDir(q), rtl = qdir === 'rtl';
			var card = el('div', { 'class': 'tqc-d-qcard' + (rtl ? ' tqc-rtl ' + TQC.scriptClass(TQC.textOf(q.html || '') + ' ' + (q.heading || '') + ' ' + (q.options || []).map(function (o) { return TQC.textOf(o.html || ''); }).join(' ')) : ''), dir: qdir });
			card.appendChild(el('div', { 'class': 'tqc-d-finial', 'aria-hidden': 'true', html: '<svg width="30" height="30" viewBox="0 0 40 40"><path d="M26 6A15 15 0 1 0 26 34A12 12 0 1 1 26 6Z" fill="currentColor"/><path d="M30 14l2 4 4 .6-3 3 .8 4.2-3.8-2-3.8 2 .8-4.2-3-3 4-.6z" fill="currentColor"/></svg>' }));
			card.appendChild(meta);
			if (q.heading) { card.appendChild(el('h2', { 'class': 'tqc-d-qheading', text: q.heading })); }
			if (q.image) { card.appendChild(el('img', { 'class': 'tqc-d-qimg', src: q.image, alt: '' })); }
			if (q.html) { card.appendChild(el('div', { 'class': 'tqc-d-qtext', html: q.html })); } // server-sanitised (wp_kses_post)
			if (q.note) { card.appendChild(el('div', { 'class': 'tqc-d-qnote', text: q.note })); }
			if (q.options && q.options.length) {
				var ol = el('ol', { 'class': 'tqc-d-options' });
				q.options.forEach(function (o, i) {
					var li = el('li', { 'class': 'tqc-opt-wait' }, [el('span', { 'class': 'tqc-d-opt-letter', text: String.fromCharCode(65 + i) })]);
					// Each option fades in 'optionDelay' seconds after the previous one. The server holds the clock
					// until the last one is on screen (TQC_Timer::reveal_lead_ms uses the same numbers).
					var c = s.competition || {}, first = parseFloat(c.option_first), gap = parseFloat(c.option_gap);
					if (isNaN(first)) { first = isNaN(parseFloat(cfg.optionFirst)) ? 5 : parseFloat(cfg.optionFirst); }
					if (isNaN(gap)) { gap = isNaN(parseFloat(cfg.optionDelay)) ? 3 : parseFloat(cfg.optionDelay); }
					li.style.setProperty('--d', (first + i * gap).toFixed(2) + 's');
					var inner = el('div', { 'class': 'tqc-d-opt-body', dir: 'auto' });
					if (o.image) { inner.appendChild(el('img', { src: o.image, alt: o.caption || '' })); }
					if (o.html) { inner.appendChild(el('div', { html: o.html })); }
					if (o.caption) { inner.appendChild(el('div', { 'class': 'tqc-d-opt-cap', text: o.caption })); }
					li.appendChild(inner); ol.appendChild(li);
				});
				card.appendChild(ol);
			}
			wrap.appendChild(card);
			return wrap;
		}

		function rowsTable(rows, opts) {
			opts = opts || {};
			var tbl = el('table', { 'class': 'tqc-d-table' });
			var head = el('tr', null, [el('th', { text: '#' }), el('th', { text: t('team', 'Team') }), el('th', { 'class': 'num', text: t('score', 'Score') })]);
			if (opts.counts) { head.appendChild(el('th', { 'class': 'num', text: '✓' })); head.appendChild(el('th', { 'class': 'num', text: '✗' })); }
			if (opts.outcome) { head.appendChild(el('th', { text: t('result', 'Result') })); }
			tbl.appendChild(el('thead', null, [head]));
			var tb = el('tbody');
			rows.forEach(function (r, i) {
				var tr = el('tr', { 'class': 'tqc-d-row' + (r.status === 'eliminated' ? ' is-out' : '') + (r.outcome ? ' o-' + r.outcome : '') });
				tr.appendChild(el('td', { 'class': 'rank', text: i + 1 }));
				tr.appendChild(el('td', { 'class': 'team' }, [teamLogo(r, 'tqc-d-logo sm'), el('span', { text: r.name, dir: 'auto' })]));
				tr.appendChild(el('td', { 'class': 'num score', text: r.score }));
				if (opts.counts) { tr.appendChild(el('td', { 'class': 'num', text: r.correct })); tr.appendChild(el('td', { 'class': 'num', text: r.incorrect })); }
				if (opts.outcome) {
					var label = { qualified: t('qualified', 'Qualified'), eliminated: t('eliminated', 'Eliminated'), disqualified: t('disqualified', 'Disqualified'), reserve: t('reserve', 'Reserve'), pending: t('pending', 'Awaiting host'), undecided: '' }[r.outcome] || '';
					tr.appendChild(el('td', null, [label ? el('span', { 'class': 'tqc-pill p-' + r.outcome, text: label }) : null]));
				}
				tb.appendChild(tr);
			});
			tbl.appendChild(tb);
			return tbl;
		}

		/* ---- competition status (header chip) ---- */
		function statusKey(s) {
			var st = s.competition.status;
			if (st === 'completed') { return 'final'; }
			if (st === 'paused') { return 'paused'; }
			if (st !== 'active') { return 'waiting'; }
			return { turn: 'live', round_review: 'ended', results: 'results' }[s.phase] || 'waiting';
		}
		function statusText(s) {
			return { final: t('st_final', 'Final results'), paused: t('paused', 'Paused'), waiting: t('st_waiting', 'Waiting'), live: t('st_live', 'Live'), ended: t('st_ended', 'Round ended'), results: t('st_results', 'Results announced') }[statusKey(s)];
		}

		/* ---- round ended: results stay private until the host publishes them ---- */
		function buildEnded(s) {
			var name = s.round ? s.round.title : t('round', 'Round');
			return el('div', { 'class': 'tqc-d-panel tqc-d-ended' }, [
				el('div', { 'class': 'tqc-d-ended-icon', text: '⏹' }),
				el('h2', { dir: 'auto', text: name + ' — ' + t('ended', 'completed') }),
				el('p', { 'class': 'tqc-d-sub', text: t('results_soon', 'The results will be announced shortly.') })
			]);
		}

		/* ---- published announcement: QUALIFIED / DISQUALIFIED (+ reserve) ---- */
		function teamTiles(list, cls) {
			var ul = el('ul', { 'class': 'tqc-d-tiles ' + cls });
			list.forEach(function (tm, i) {
				var li = el('li', null, [teamLogo(tm, 'tqc-d-logo'), el('span', { 'class': 'nm', dir: 'auto', text: tm.name })]);
				li.style.animationDelay = (i * 0.12) + 's';
				if (tm.color) { li.style.setProperty('--tqc-accent', tm.color); }
				ul.appendChild(li);
			});
			if (!list.length) { ul.appendChild(el('li', { 'class': 'is-empty', text: '—' })); }
			return ul;
		}
		function buildAnnouncement(s) {
			var a = s.round_results, wrap = el('div', { 'class': 'tqc-d-panel tqc-d-announce' });
			wrap.appendChild(el('div', { 'class': 'tqc-d-announce-kicker', text: a.kind === 'reserve' ? t('reserve_results', 'Reserve Quiz results') : t('official_results', 'Official results') }));
			wrap.appendChild(el('h2', { dir: 'auto', text: a.round_title }));
			var cols = el('div', { 'class': 'tqc-d-announce-cols' });
			cols.appendChild(el('section', { 'class': 'tqc-d-col q' }, [el('h3', { text: t('qualified_teams', 'Qualified teams') }), teamTiles(a.qualified, 'is-q')]));
			cols.appendChild(el('section', { 'class': 'tqc-d-col dq' }, [el('h3', { text: t('disqualified_teams', 'Disqualified teams') }), teamTiles(a.disqualified, 'is-dq')]));
			wrap.appendChild(cols);
			if (a.reserve && a.reserve.length) {
				wrap.appendChild(el('section', { 'class': 'tqc-d-col rs' }, [el('h3', { text: t('reserve_teams', 'Reserve teams — tie-breaker to follow') }), teamTiles(a.reserve, 'is-rs')]));
			}
			return wrap;
		}

		function teamsPanel(s) {
			var p = el('div', { 'class': 'tqc-d-board tqc-d-teams' }, [el('h3', { text: s.round && s.round.kind === 'reserve' ? t('reserve_teams_short', 'Reserve teams') : t('teams', 'Participating teams') })]);
			var ul = el('ol', { 'class': 'tqc-d-boardlist is-teams' });
			var active = s.team ? s.team.id : 0;
			(s.round ? s.round.teams : []).forEach(function (r, i) {
				var li = el('li', { 'class': r.id === active ? 'is-active' : '' }, [avatar(r, i), el('span', { 'class': 'nm', text: r.name, dir: 'auto' })]);
				if (r.color) { li.style.setProperty('--tqc-accent', r.color); }
				ul.appendChild(li);
			});
			p.appendChild(ul);
			p.appendChild(totalBox((s.round ? s.round.teams : []).length));
			return p;
		}

		function buildResults(s) {
			var rr = s.round_results, wrap = el('div', { 'class': 'tqc-d-panel' });
			wrap.appendChild(el('h2', { text: (rr.round_title || t('round_results', 'Round results')) + ' — ' + (rr.confirmed ? t('qualification', 'Qualification') : t('results', 'Results')) }));
			if (!rr.confirmed) { wrap.appendChild(el('p', { 'class': 'tqc-d-sub', text: t('awaiting', 'Awaiting host confirmation') })); }
			wrap.appendChild(rowsTable(rr.rows, { counts: true, outcome: true }));
			if (s.phase === 'idle') { wrap.appendChild(el('p', { 'class': 'tqc-d-sub', text: t('next_soon', 'The next round will begin shortly.') })); }
			return wrap;
		}

		function buildFinal(s) {
			var rows = s.final || s.scoreboard, wrap = el('div', { 'class': 'tqc-d-panel tqc-d-final' });
			wrap.appendChild(el('h2', { text: t('final', 'Final leaderboard') }));
			var pod = el('div', { 'class': 'tqc-d-podium' });
			rows.filter(function (r) { return r.rank <= 3; }).slice(0, 3).forEach(function (r) {
				var box = el('div', { 'class': 'tqc-d-pod p' + r.rank }, [el('div', { 'class': 'medal', text: r.rank === 1 ? '🥇' : (r.rank === 2 ? '🥈' : '🥉') }), teamLogo(r), el('div', { 'class': 'n', text: r.name }), el('div', { 'class': 's', text: r.score + ' ' + t('pts', 'pts') })]);
				pod.appendChild(box);
			});
			wrap.appendChild(pod);
			wrap.appendChild(rowsTable(rows, {}));
			return wrap;
		}

		function buildWaiting(s) {
			var wrap = el('div', { 'class': 'tqc-d-panel tqc-d-wait' }, [
				el('h2', { text: s.competition.status === 'completed' ? t('final', 'Final leaderboard') : (s.competition.status === 'active' && s.round ? t('next_soon', 'The next round will begin shortly.') : t('waiting', 'The competition will begin shortly')) }),
				el('p', { 'class': 'tqc-d-sub', text: t('welcome', 'Welcome!') })
			]);
			if (s.scoreboard.length) { wrap.appendChild(rowsTable(s.scoreboard, {})); }
			return wrap;
		}

		function boardPanel(s) {
			var p = el('div', { 'class': 'tqc-d-board' }, [el('h3', { text: t('scoreboard', 'Scoreboard') })]);
			var ul = el('ol', { 'class': 'tqc-d-boardlist' });
			var active = s.team ? s.team.id : 0;
			s.scoreboard.forEach(function (r, i) {
				var li = el('li', { 'class': (r.team_id === active ? 'is-active ' : '') + (r.status === 'eliminated' ? 'is-out' : '') }, [
					el('span', { 'class': 'rk', text: i + 1 }), avatar(r, i), el('span', { 'class': 'nm', text: r.name, dir: 'auto' }), el('span', { 'class': 'sc', text: r.score })
				]);
				if (r.color) { li.style.setProperty('--tqc-accent', r.color); }
				ul.appendChild(li);
			});
			p.appendChild(ul);
			p.appendChild(totalBox(s.scoreboard.length));
			return p;
		}

		/* ---- main render ---- */
		function stageKeyFor(s) {
			var st = s.competition.status;
			if (st === 'draft' || st === 'ready') { return 'wait:' + JSON.stringify(s.scoreboard); }
			if (st === 'completed') { return 'final:' + JSON.stringify(s.final); }
			if (s.view === 'scoreboard') { return 'board:' + JSON.stringify(s.scoreboard); }
			if (s.phase === 'turn' && s.turn) { return 'turn:' + s.turn.id + ':' + (s.question ? 1 : 0); }
			if (s.phase === 'round_review') { return 'ended:' + (s.round ? s.round.id + s.round.title : ''); }
			if (s.round_results && s.round_results.qualified) { return 'ann:' + JSON.stringify(s.round_results); }
			if (s.round_results) { return 'res:' + JSON.stringify(s.round_results); }
			return 'wait:' + JSON.stringify(s.scoreboard) + (s.round ? s.round.id : '');
		}

		function render(s) {
			sizeHead();
			w.requestAnimationFrame(function () { w.requestAnimationFrame(fit); });
			S.state = s;
			renderTitle(s);
			var key = stageKeyFor(s);
			var showBoard = true;
			if (key !== S.stageKey) {
				S.stageKey = key;
				stage.innerHTML = '';
				var node;
				if (s.competition.status === 'completed') { node = buildFinal(s); showBoard = false; }
				else if (s.competition.status === 'draft' || s.competition.status === 'ready') { node = buildWaiting(s); showBoard = false; }
				else if (s.view === 'scoreboard') { node = buildFinal(s); node.querySelector('h2').textContent = t('scoreboard', 'Scoreboard'); showBoard = false; }
				else if (s.phase === 'turn' && s.turn) { node = buildQuestion(s); }
				else if (s.phase === 'round_review') { node = buildEnded(s); showBoard = false; }
				else if (s.round_results && s.round_results.qualified) { node = buildAnnouncement(s); showBoard = false; }
				else if (s.round_results) { node = buildResults(s); showBoard = false; }
				else { node = buildWaiting(s); showBoard = false; }
				stage.appendChild(node);
				S.showBoard = showBoard;
			}
			// Sidebar: live scores when they are public, otherwise the participating teams (no scores).
			var useBoard = s.scoreboard && s.scoreboard.length;
			var hasSide = S.showBoard && (useBoard || (s.round && s.round.teams && s.round.teams.length));
			body.classList.toggle('no-side', !hasSide);
			var bk = (useBoard ? 'b' + JSON.stringify(s.scoreboard) : 't' + JSON.stringify(s.round ? s.round.teams : [])) + (s.team ? s.team.id : 0);
			if (bk !== S.boardKey) {
				S.boardKey = bk;
				side.innerHTML = '';
				if (hasSide) { side.appendChild(useBoard ? boardPanel(s) : teamsPanel(s)); }
			}
			// Feedback overlay + sound (play once per turn result; stay quiet for a state we joined late).
			var fb = s.feedback;
			if (fb) {
				var fk = fb.turn_id + ':' + fb.result;
				overlayFb.hidden = false;
				overlayFb.className = 'tqc-d-feedback fb-' + fb.result;
				var label = fb.result === 'correct' ? t('correct', 'Correct!') : (fb.result === 'incorrect' ? t('incorrect', 'Incorrect') : t('timeup', "Time's up!"));
				var pts = (fb.points > 0 ? '+' : '') + fb.points + ' ' + t('pts', 'pts');
				overlayFb.innerHTML = '';
				if (fb.result === 'correct') { overlayFb.appendChild(el('div', { 'class': 'bless', dir: 'rtl', lang: 'ar', text: 'ماشاءاللہ' })); }
				overlayFb.appendChild(el('div', { 'class': 'icon', text: fb.result === 'correct' ? '✔' : (fb.result === 'incorrect' ? '✖' : '⏱') }));
				overlayFb.appendChild(el('div', { 'class': 'label', text: label }));
				overlayFb.appendChild(el('div', { 'class': 'pts', text: fb.general ? t('general_audience', 'General Audience') : (fb.team_name ? fb.team_name + ' · ' : '') + pts }));
				if (fb.reveal) { overlayFb.appendChild(revealBox(fb.reveal, s.question)); }
				if (fk !== S.fbKey) {
					if (!S.first) { TQC.Sound.play(fb.result); if (fb.result === 'correct') { celebrate(); } }
					S.fbKey = fk;
				}
			} else {
				overlayFb.hidden = true;
				S.fbKey = null;
			}
			overlayPause.hidden = s.competition.status !== 'paused';
			if (!overlayPause.hidden) { overlayFb.hidden = true; } // never stack the result overlay under "Paused"
			S.first = false;
			tickTimer();
		}

		/* ---- after a wrong answer or a timeout: say which answer was right ---- */
		function revealBox(rv, q) {
			var rtl = q ? TQC.questionDir(q) === 'rtl' : false;
			var box = el('div', { 'class': 'tqc-d-reveal', dir: rtl ? 'rtl' : 'auto' });
			box.appendChild(el('div', { 'class': 'tqc-d-reveal-label', text: t('correct_answer', 'The correct answer') }));
			(rv.options || []).forEach(function (o) {
				var row = el('div', { 'class': 'tqc-d-reveal-row' }, [el('span', { 'class': 'tqc-d-opt-letter', text: String.fromCharCode(65 + o.index) })]);
				var body = el('div', { 'class': 'tqc-d-opt-body' });
				if (o.image) { body.appendChild(el('img', { src: o.image, alt: o.caption || '' })); }
				if (o.html) { body.appendChild(el('div', { html: o.html })); } // server-sanitised
				if (o.caption) { body.appendChild(el('div', { 'class': 'tqc-d-opt-cap', text: o.caption })); }
				row.appendChild(body); box.appendChild(row);
			});
			(rv.accepted || []).forEach(function (txt) { box.appendChild(el('div', { 'class': 'tqc-d-reveal-row', text: txt })); });
			return (box.children.length > 1) ? box : el('span');
		}

		/* ---- celebration: gold, emerald and white confetti and stars burst from the sides and rain down ---- */
		function celebrate() {
			if (d.getElementById('tqc-celebrate')) { return; }
			var calm = w.matchMedia && w.matchMedia('(prefers-reduced-motion: reduce)').matches;
			var cv = d.createElement('canvas'); cv.id = 'tqc-celebrate'; cv.className = 'tqc-d-celebrate'; cv.setAttribute('aria-hidden', 'true');
			d.body.appendChild(cv);
			var ctx = cv.getContext('2d'), W = cv.width = w.innerWidth, H = cv.height = w.innerHeight;
			var colors = ['#d9b44a', '#f4d77a', '#2fc98a', '#ffffff', '#f0b94a', '#7fe3b8'], bits = [], N = calm ? 40 : 190;
			function star(x, y, r) { ctx.beginPath(); for (var i = 0; i < 16; i++) { var a = i * Math.PI / 8, rad = i % 2 ? r * 0.5 : r; ctx.lineTo(x + Math.cos(a) * rad, y + Math.sin(a) * rad); } ctx.closePath(); ctx.fill(); }
			for (var i = 0; i < N; i++) {
				var left = i % 2 === 0;
				bits.push({ x: left ? -10 : W + 10, y: H * (0.25 + Math.random() * 0.5), vx: (left ? 1 : -1) * (6 + Math.random() * 14), vy: -(8 + Math.random() * 14), g: 0.28 + Math.random() * 0.16, r: 6 + Math.random() * 10,
					rot: Math.random() * 6, vr: (Math.random() - 0.5) * 0.4, c: colors[i % colors.length], star: i % 4 === 0, wob: Math.random() * 6 });
			}
			var t0 = performance.now(), DUR = calm ? 2200 : 4800;
			(function frame(now) {
				var t = now - t0; ctx.clearRect(0, 0, W, H);
				var life = Math.max(0, 1 - Math.max(0, t - (DUR - 1200)) / 1200);
				ctx.globalAlpha = life;
				bits.forEach(function (b) {
					b.vx *= 0.992; b.vy += b.g; b.x += b.vx; b.y += b.vy; b.rot += b.vr; b.wob += 0.1;
					ctx.save(); ctx.translate(b.x, b.y); ctx.rotate(b.rot); ctx.fillStyle = b.c;
					if (b.star) { star(0, 0, b.r); } else { ctx.fillRect(-b.r / 2, -b.r / 3 * Math.abs(Math.cos(b.wob)) - 1, b.r, b.r * 0.66 * Math.abs(Math.cos(b.wob)) + 2); }
					ctx.restore();
				});
				if (t < DUR) { requestAnimationFrame(frame); } else if (cv.parentNode) { cv.parentNode.removeChild(cv); }
			})(t0);
		}

		/* ---- countdown sound: one tick per second while the clock runs (never when paused or stopped) ---- */
		function countdownSound(turn, tm, rem) {
			if (!tm.running || tm.paused) { return; }
			var sec = Math.ceil(rem / 1000);
			if (S.tickTurn !== turn.id) { S.tickTurn = turn.id; S.tickSec = sec; return; }
			if (sec < S.tickSec) {
				S.tickSec = sec;
				if (sec >= 1) { TQC.Sound.play(sec <= 5 ? 'crit' : (sec <= 10 ? 'warn' : 'tick')); }
			}
		}

		/* ---- timer (rendered from the server deadline; never decides expiry) ---- */
		function tickTimer() {
			var s = S.state;
			if (!s || !s.turn) { return; }
			var num = stage.querySelector('.tqc-d-timer-num'), bar = stage.querySelector('.tqc-d-timer-bar i'), box = stage.querySelector('.tqc-d-timer');
			if (!num) { return; }
			var arc = stage.querySelector('.tqc-d-ring .arc');
			var tm = s.turn.timer, rem = TQC.remaining(api, tm);
			if (s.turn.status === 'active') {
				countdownSound(s.turn, tm, rem);
				num.textContent = clock(rem);
				var pct = tm.duration_ms ? Math.max(0, Math.min(100, rem / tm.duration_ms * 100)) : 0;
				bar.style.width = pct + '%';
				box.className = 'tqc-d-timer' + (rem <= 5000 ? ' crit' : (rem <= 10000 ? ' warn' : '')) + (tm.paused ? ' is-paused' : '');
			} else if (s.turn.status === 'pending') {
				num.textContent = clock(s.turn.timer.duration_ms); bar.style.width = '100%'; box.className = 'tqc-d-timer';
			} else {
				num.textContent = s.turn.status === 'timed_out' ? '00:00' : '--:--'; bar.style.width = '0%';
				box.className = 'tqc-d-timer is-done';
			}
			if (arc) { arc.style.strokeDashoffset = 326.7 * (1 - (parseFloat(bar.style.width) || 0) / 100); }
		}
		setInterval(tickTimer, 100);

		function setBanner(msg) {
			if (msg) { banner.textContent = msg; banner.hidden = false; } else { banner.hidden = true; }
		}

		/* ---- polling ---- */
		var poller = new TQC.Poller({
			fetchState: function (since) { return api.request('GET', '/display/' + cfg.competitionId + '/state' + (since ? '?since=' + since : '')); },
			onState: render,
			onStatus: function (st) {
				if (st === 'online') { setBanner(''); }
				else if (st === 'offline') { setBanner(t('offline', 'Connection lost — reconnecting...')); }
				else if (st === 'auth') { setBanner(t('badtoken', 'This display link is invalid, expired or has been revoked.')); }
				else if (st === 'notfound') { setBanner(t('notfound', 'Competition not found.')); }
			}
		});
		poller.fast = function () {
			var s = S.state;
			if (!s || !s.turn || s.turn.status !== 'active') { return false; }
			return TQC.remaining(api, s.turn.timer) < 1500 && s.turn.timer.running;
		};
		poller.bindRecovery();
		poller.start();
		d.addEventListener('fullscreenchange', function () { fsBtn.textContent = (d.fullscreenElement ? '✕ ' : '⛶ ') + (d.fullscreenElement ? t('exit_fs', 'Exit full screen') : t('fullscreen', 'Full screen')); });
	}

	TQC.initDisplay = init;
	d.addEventListener('DOMContentLoaded', function () {
		var node = d.getElementById('tqc-display-root') || d.querySelector('[data-tqc-display]');
		var cfgNode = d.getElementById('tqc-display-config');
		if (!node || !cfgNode) { return; }
		var cfg;
		try { cfg = JSON.parse(cfgNode.textContent); } catch (e) { return; }
		init(node, cfg);
	});
})(window, document);
