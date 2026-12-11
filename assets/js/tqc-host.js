/*! TQC host control panel. All decisions are validated again by the server; this UI only requests actions. */
(function (w, d) {
	'use strict';
	var TQC = w.TQC, el = TQC.el;

	function init(root, cfg) {
		var api = new TQC.Api({ root: cfg.root, nonce: cfg.nonce, refreshUrl: cfg.refreshUrl });
		var L = cfg.i18n || {};
		function t(k, f) { return L[k] || f; }
		var S = { id: parseInt(cfg.competitionId, 10) || 0, state: null, busy: false, deciding: false, reqId: '', keys: {}, sel: {}, link: null, conn: 'online', drafts: {}, dec: {}, resv: {}, viewRound: 0, openRound: 0 };
		var poller = null;

		root.classList.add('tqc-app', 'tqc-host');
		root.innerHTML = '';

		var topbar = el('div', { 'class': 'tqc-h-top' });
		var notice = el('div', { 'class': 'tqc-h-notice', role: 'alert', hidden: 'hidden' });
		var grid = el('div', { 'class': 'tqc-h-grid' });
		var colMain = el('div', { 'class': 'tqc-h-main' }), colSide = el('div', { 'class': 'tqc-h-side' });
		grid.appendChild(colMain); grid.appendChild(colSide);
		var liveBar = el('div', { 'class': 'tqc-h-live' });
		root.appendChild(topbar); root.appendChild(liveBar); root.appendChild(notice); root.appendChild(grid);

		var secControls = el('section', { 'class': 'tqc-card tqc-h-controls' });
		var secTurn = el('section', { 'class': 'tqc-card tqc-h-turn' });
		var secActions = el('section', { 'class': 'tqc-card tqc-h-actions' });
		var secReview = el('section', { 'class': 'tqc-card tqc-h-review', hidden: 'hidden' });
		var secRounds = el('section', { 'class': 'tqc-card tqc-h-rounds' });
		var secResults = el('section', { 'class': 'tqc-card tqc-h-results', hidden: 'hidden' });
		var secReserve = el('section', { 'class': 'tqc-card tqc-h-reserve', hidden: 'hidden' });
		var secBoard = el('section', { 'class': 'tqc-card' });
		var secTurns = el('section', { 'class': 'tqc-card' });
		var secAdjust = el('section', { 'class': 'tqc-card' });
		var secDisplay = el('section', { 'class': 'tqc-card' });
		[secControls, secRounds, secTurn, secActions, secResults, secReserve, secReview].forEach(function (n) { colMain.appendChild(n); });
		[secBoard, secTurns, secAdjust, secDisplay].forEach(function (n) { colSide.appendChild(n); });

		/* ---------- notices ---------- */
		var noticeTimer = null;
		function say(msg, kind, sticky) {
			notice.textContent = msg; notice.className = 'tqc-h-notice ' + (kind || 'info'); notice.hidden = false;
			clearTimeout(noticeTimer);
			if (!sticky) { noticeTimer = setTimeout(function () { notice.hidden = true; }, 6000); }
		}
		function errMsg(res) { return (res && res.data && res.data.message) || t('error', 'Something went wrong.'); }

		/* ---------- actions ---------- */
		var RESYNC = { tqc_already_answered: 1, tqc_already_advanced: 1, tqc_turn_timed_out: 1, tqc_not_current_turn: 1, tqc_turn_not_active: 1, tqc_bad_state: 1, tqc_paused: 1, tqc_turn_unresolved: 1, tqc_not_expired: 1 };
		function act(method, path, body, okMsg) {
			if (S.busy) { return Promise.resolve(); }
			S.busy = true; paintActions(true);
			return api.request(method, path, body).then(function (res) {
				S.busy = false;
				if (res.ok && res.data && res.data.state) {
					poller.accept(res.data.state);
					if (okMsg) { say(okMsg, 'ok'); }
					var na = res.data.next_allocation;
					if (na) { say(na.ok ? t('next_alloc_ok', 'Fresh questions allocated for the next round.') : (t('next_alloc_fail', 'Next round could not be allocated: ') + na.message), na.ok ? 'ok' : 'warn', !na.ok); }
				} else {
					var code = res.data && res.data.code;
					say(errMsg(res), 'err', true);
					if (RESYNC[code] || res.status === 0) { poller.version = 0; poller.kick(); }
				}
				paintAll(); return res;
			});
		}
		var A = {
			startCompetition: function () { return act('POST', '/competitions/' + S.id + '/start', {}, t('started', 'Competition started.')); },
			pause: function () { return act('POST', '/competitions/' + S.id + '/pause', {}, t('paused', 'Paused.')); },
			resume: function () { return act('POST', '/competitions/' + S.id + '/resume', {}, t('resumed', 'Resumed.')); },
			complete: function () {
				if (!w.confirm(t('confirm_complete', 'Complete the competition and show the final leaderboard?'))) { return; }
				return act('POST', '/competitions/' + S.id + '/complete', {}).then(function (res) {
					if (res && !res.ok && res.data && res.data.data && res.data.data.can_force && w.confirm(res.data.message + '\n\n' + t('confirm_force', 'End the competition now anyway? Unfinished rounds will be frozen as they are.'))) {
						return act('POST', '/competitions/' + S.id + '/complete', { force: true }, t('completed', 'Competition completed.'));
					}
				});
			},
			startRound: function (id) { return act('POST', '/rounds/' + id + '/start', {}, t('round_started', 'Round started.')); },
			allocate: function (id) { return act('POST', '/rounds/' + id + '/allocate', {}, t('allocated', 'Questions allocated.')); },
			submit: function (decision) {
				var turn = S.state.turn;
				var rid = S.reqId || (S.reqId = TQC.uuid());
				return act('POST', '/turns/' + turn.id + '/submit', { decision: decision, request_id: rid }).then(function (res) {
					if (res && res.ok) { S.deciding = false; S.reqId = ''; var r = res.data.result; say((decision === 'correct' ? t('marked_correct', 'Marked correct') : t('marked_incorrect', 'Marked incorrect')) + ' (' + (r.points > 0 ? '+' : '') + r.points + ')', 'ok'); }
					else { S.deciding = false; S.reqId = ''; }
					paintAll();
				});
			},
			next: function () { return act('POST', '/turns/' + S.state.turn.id + '/next', {}); },
			startTurn: function () { return act('POST', '/turns/' + S.state.turn.id + '/start', {}); },
			timer: function (action) { return act('POST', '/turns/' + S.state.turn.id + '/timer', { action: action }); },
			confirmRound: function (roundId, ids) { return act('POST', '/rounds/' + roundId + '/confirm', ids ? { qualified_team_ids: ids } : {}, t('round_confirmed', 'Round confirmed.')); },
			view: function (v) { return act('POST', '/competitions/' + S.id + '/view', { view: v }); },
			/* v2 multi-round / reserve system */
			addRound: function () { return act('POST', '/competitions/' + S.id + '/rounds', {}, t('round_added', 'Round added. Set its quiz and teams below.')); },
			setupRound: function (id, body) { return act('POST', '/rounds/' + id + '/setup', body, t('round_saved', 'Round saved.')).then(function (res) { if (res && res.ok) { delete S.drafts[id]; paintAll(); } return res; }); },
			deleteRound: function (id) {
				if (!w.confirm(t('confirm_delete_round', 'Delete this round? It has not been played.'))) { return; }
				return api.request('DELETE', '/rounds/' + id, {}).then(function (res) { if (res.ok) { say(t('round_deleted', 'Round deleted.'), 'ok'); poller.kick(); } else { say(errMsg(res), 'err', true); } });
			},
			endRound: function (id, title) {
				if (!w.confirm(t('confirm_end_round', 'End this round now? Unplayed turns get no points and the question disappears from the live screen.') + (title ? '\n\n' + title : ''))) { return; }
				return act('POST', '/rounds/' + id + '/end', {}, t('round_ended', 'Round ended. Its results are private until you publish them.')).then(function (res) { if (res && res.ok) { S.viewRound = id; paintAll(); } });
			},
			saveDecisions: function (id) { return act('POST', '/rounds/' + id + '/decisions', { decisions: S.dec[id] || {} }, t('decisions_saved', 'Decisions saved (not published).')); },
			publish: function (id) {
				if (!w.confirm(t('confirm_publish', 'Publish these results? The qualified and disqualified teams will appear on the live screen.'))) { return; }
				return act('POST', '/rounds/' + id + '/publish', { decisions: S.dec[id] || {} }, t('published', 'Results published to the live screen.')).then(function (res) { if (res && res.ok) { delete S.dec[id]; } });
			},
			startReserve: function (parentId, gi) {
				var r = S.resv[parentId + ':' + gi] || {};
				var ids = Object.keys(r.teams || {}).filter(function (k) { return r.teams[k]; }).map(Number);
				if (ids.length < 2) { say(t('reserve_two', 'Select at least two tied teams.'), 'warn'); return; }
				if (!r.quiz) { say(t('reserve_quiz', 'Select a QSM quiz for the reserve quiz.'), 'warn'); return; }
				return act('POST', '/rounds/' + parentId + '/reserve', { team_ids: ids, qsm_quiz_id: r.quiz, questions_per_team: r.per || 2 }, t('reserve_created', 'Reserve quiz created.')).then(function (res) {
					if (res && res.ok && res.data.result && res.data.result.reserve_round_id) {
						delete S.resv[parentId + ':' + gi];
						return A.startRound(res.data.result.reserve_round_id);
					}
				});
			}
		};

		/* ---------- rendering helpers ---------- */
		function btn(label, cls, fn, disabled, title) {
			var b = el('button', { type: 'button', 'class': 'tqc-btn ' + (cls || ''), onclick: fn, title: title || false }, [label]);
			if (disabled) { b.disabled = true; }
			return b;
		}
		function keyChanged(name, val) { var k = JSON.stringify(val); if (S.keys[name] === k) { return false; } S.keys[name] = k; return true; }
		function pill(text, cls) { return el('span', { 'class': 'tqc-pill ' + (cls || ''), text: text }); }
		function statusLabel(s) { return { draft: t('s_draft', 'Draft'), ready: t('s_ready', 'Ready'), active: t('s_active', 'Active'), paused: t('s_paused', 'Paused'), completed: t('s_completed', 'Completed') }[s] || s; }

		/* ---------- sections ---------- */
		function paintTop() {
			var s = S.state;
			topbar.innerHTML = '';
			var left = el('div', { 'class': 'tqc-h-title' });
			if (!s) { topbar.appendChild(left); return; }
			left.appendChild(el('h2', { text: s.competition.title }));
			var meta = el('div', { 'class': 'tqc-h-meta' }, [pill(statusLabel(s.competition.status), 'st-' + s.competition.status)]);
			if (s.round) { meta.appendChild(el('span', { text: (s.round.title || '') + (s.round.kind === 'reserve' ? ' · ' + t('reserve_quiz', 'Reserve quiz') : ' (' + s.round.number + '/' + s.round.total + ')') + ' · ' + roundStatusLabel(s.round.status, s.round.status === 'completed') })); }
			if (S.conn !== 'online') { meta.appendChild(pill(S.conn === 'offline' ? t('offline', 'Offline — retrying') : t('session', 'Session expired'), 'st-offline')); }
			left.appendChild(meta);
			topbar.appendChild(left);
			var right = el('div', { 'class': 'tqc-h-switch' });
			var sel = el('select', { 'aria-label': t('choose', 'Choose competition'), onchange: function () { selectCompetition(parseInt(this.value, 10)); } });
			(S.list || []).forEach(function (c) { var o = el('option', { value: c.id, text: c.title + ' (' + statusLabel(c.status) + ')' }); if (c.id === S.id) { o.selected = true; } sel.appendChild(o); });
			right.appendChild(sel);
			topbar.appendChild(right);
		}

		function paintControls() {
			var s = S.state; if (!s) { return; }
			var a = s.host.allowed, st = s.competition.status;
			if (!keyChanged('controls', [a, st, s.host.next_round, S.busy, s.phase])) { return; }
			secControls.innerHTML = '';
			secControls.appendChild(el('h3', { text: t('competition', 'Competition') }));
			var row = el('div', { 'class': 'tqc-row' });
			if (a.start_competition) { row.appendChild(btn(t('start', 'Start competition'), 'primary', A.startCompetition, S.busy)); }
			if (st === 'draft') { row.appendChild(el('p', { 'class': 'tqc-muted', text: t('is_draft', 'This competition is still a draft. Mark it Ready in the admin area first.') })); }
			if (st === 'ready' && !a.start_competition) { row.appendChild(el('p', { 'class': 'tqc-muted', text: t('need_round', 'Create at least one round first.') })); }
			if (a.pause) { row.appendChild(btn(t('pause', 'Pause competition'), '', A.pause, S.busy)); }
			if (a.resume) { row.appendChild(btn(t('resume', 'Resume competition'), 'primary', A.resume, S.busy)); }
			if (st === 'active' && s.phase === 'idle' && !s.round) { row.appendChild(el('p', { 'class': 'tqc-muted', text: t('choose_round', 'The competition is live. Choose a round below and start it when you are ready.') })); }
			if (a.complete) { row.appendChild(btn(t('complete', 'Complete competition'), 'danger', A.complete, S.busy)); }
			secControls.appendChild(row);
		}

		function hostQuestion(s) {
			var q = s.host.question, box = el('div', { 'class': 'tqc-h-keybox', dir: 'auto' });
			if (!q) { return box; }
			box.appendChild(el('div', { 'class': 'tqc-h-keytitle', text: t('host_only', 'Host only') + ' · QSM #' + q.qsm_id + ' · ' + q.type_label }));
			var h = q.host || {}, pubq = s.question;
			if (pubq && pubq.options && pubq.options.length && h.correct_indexes) {
				var kdir = TQC.questionDir(pubq);
				var letters = h.correct_indexes.map(function (i) { return TQC.optLabel(i, kdir === 'rtl'); }).join(', ');
				box.appendChild(el('div', { 'class': 'tqc-h-key', text: t('correct_is', 'QSM answer key:') + ' ' + (letters || '—') }));
			} else if (h.accepted && h.accepted.length) {
				box.appendChild(el('div', { 'class': 'tqc-h-key', text: t('accepted', 'Accepted answers:') + ' ' + h.accepted.map(function (x) { return x.text; }).join(' | ') }));
			}
			if (h.hint) { box.appendChild(el('div', { 'class': 'tqc-muted', text: t('hint', 'Hint:') + ' ' + h.hint })); }
			if (h.info) { box.appendChild(el('div', { 'class': 'tqc-muted', html: '<strong>' + TQC.esc(t('info', 'Answer info:')) + '</strong> ' + h.info })); }
			if (!q.source_ok) { box.appendChild(el('div', { 'class': 'tqc-warn', text: t('source_missing', 'The QSM source question is unavailable; the saved snapshot is being used.') })); }
			box.appendChild(el('div', { 'class': 'tqc-muted', text: t('note_manual', 'Your decision is final; the QSM key is only a reference.') }));
			return box;
		}

		function paintTurn() {
			var s = S.state; if (!s) { return; }
			var q = s.question, tn = s.turn;
			if (!keyChanged('turn', [tn && tn.id, tn && tn.status, !!q, s.team && s.team.id, s.phase, s.competition.status === 'paused'])) { return; }
			secTurn.innerHTML = '';
			if (!tn) {
				var msg = s.phase === 'round_review' ? (s.host.results ? t('round_ended', 'Round ended. Its results are private until you publish them.') : t('review_msg', 'Round finished. Review the results below, then confirm.')) : (s.phase === 'completed' ? t('finished', 'The competition is complete.') : t('no_turn', 'No turn is active.'));
				secTurn.appendChild(el('p', { 'class': 'tqc-muted', text: msg })); return;
			}
			var head = el('div', { 'class': 'tqc-h-teamline' }, [el('span', { 'class': 'tqc-h-team', text: s.team ? s.team.name : '', dir: 'auto' }), el('span', { 'class': 'tqc-muted', text: t('question', 'Question') + ' ' + tn.seq + '/' + tn.per_team + ' · ' + t('turn', 'Turn') + ' ' + tn.order + '/' + tn.of }), pill(tn.status, 'ts-' + tn.status)]);
			secTurn.appendChild(head);
			secTurn.appendChild(el('div', { 'class': 'tqc-h-timer', role: 'timer' }, [el('span', { 'class': 'num', text: '--' }), el('div', { 'class': 'bar' }, [el('i')])]));
			if (q) {
				var qdir = TQC.questionDir(q), rtl = qdir === 'rtl';
				var card = el('div', { 'class': 'tqc-h-q' + (rtl ? ' tqc-rtl ' + TQC.scriptClass(TQC.textOf(q.html || '') + ' ' + (q.options || []).map(function (o) { return TQC.textOf(o.html || ''); }).join(' ')) : ''), dir: qdir });
				if (q.heading) { card.appendChild(el('h4', { text: q.heading })); }
				if (q.image) { card.appendChild(el('img', { src: q.image, alt: '', 'class': 'tqc-h-qimg' })); }
				card.appendChild(el('div', { html: q.html }));
				if (q.options && q.options.length) {
					var ol = el('ol', { 'class': 'tqc-h-opts tqc-h-opts-plain' });
					q.options.forEach(function (o, oi) {
						var li = el('li', null, [el('span', { 'class': 'tqc-h-optl', text: TQC.optLabel(oi, rtl) })]);
						if (o.image) { li.appendChild(el('img', { src: o.image, alt: o.caption || '' })); }
						if (o.html) { li.appendChild(el('span', { html: o.html, dir: 'auto' })); }
						if (o.caption) { li.appendChild(el('small', { text: o.caption })); }
						ol.appendChild(li);
					});
					card.appendChild(ol);
				}
				secTurn.appendChild(card);
				secTurn.appendChild(hostQuestion(s));
			} else if (tn.status === 'pending') {
				secTurn.appendChild(el('p', { 'class': 'tqc-muted', text: t('pending_msg', 'Turn is ready. Start it when the team is ready.') }));
			}
		}

		function paintActions(force) {
			var s = S.state; if (!s) { return; }
			var a = s.host.allowed, tn = s.turn;
			if (!force && !keyChanged('actions', [a, tn && tn.id, tn && tn.status, tn && tn.timer && tn.timer.paused, S.deciding, S.busy])) { return; }
			secActions.innerHTML = '';
			if (!tn || s.competition.status === 'completed') { secActions.hidden = true; return; }
			secActions.hidden = false;
			secActions.appendChild(el('h3', { text: t('actions', 'Turn actions') }));
			var row = el('div', { 'class': 'tqc-row' });
			if (a.start_turn) { row.appendChild(btn(t('start_turn', 'Start turn'), 'primary', A.startTurn, S.busy)); }
			if (S.deciding && a.submit) {
				row.appendChild(el('div', { 'class': 'tqc-decide' }, [
					el('span', { 'class': 'tqc-muted', text: t('decide', 'Host decision:') }),
					btn('✔ ' + t('correct', 'Correct'), 'ok', function () { A.submit('correct'); }, S.busy),
					btn('✖ ' + t('incorrect', 'Incorrect'), 'bad', function () { A.submit('incorrect'); }, S.busy),
					btn(t('cancel', 'Cancel'), '', function () { S.deciding = false; S.reqId = ''; paintActions(true); }, S.busy)
				]));
			} else {
				row.appendChild(btn(t('submit', 'Submit Answer'), 'primary big', function () { S.deciding = true; S.reqId = TQC.uuid(); paintActions(true); }, !a.submit || S.busy));
			}
			row.appendChild(btn(t('next', 'Move to Next Team'), 'big', A.next, !a.next || S.busy, a.next ? false : t('next_hint', 'Resolve the turn first (submit an answer or wait for the timeout).')));
			secActions.appendChild(row);
			var row2 = el('div', { 'class': 'tqc-row' });
			if (a.timer_pause) { row2.appendChild(btn(t('timer_pause', 'Pause timer'), 'sm', function () { A.timer('pause'); }, S.busy)); }
			if (a.timer_resume) { row2.appendChild(btn(t('timer_resume', 'Resume timer'), 'sm primary', function () { A.timer('resume'); }, S.busy)); }
			if (a.end_round && s.round) { row2.appendChild(btn(t('end_round', 'End') + ' ' + s.round.title, 'sm danger', function () { A.endRound(s.round.id, s.round.title); }, S.busy)); }
			if (row2.childNodes.length) { secActions.appendChild(row2); }
		}

		function paintReview() {
			var s = S.state; if (!s) { return; }
			var rv = s.host.review, a = s.host.allowed;
			if (s.host.results || s.phase !== 'round_review' || !rv) { secReview.hidden = true; S.keys.review = ''; return; } // v2 uses the results panel
			if (!keyChanged('review', [rv, a.confirm_round, s.competition.status, S.busy])) { return; }
			secReview.hidden = false; secReview.innerHTML = '';
			var q = rv.qualification, manual = q.requires_manual;
			secReview.appendChild(el('h3', { text: t('round_results', 'Round results') + ' — ' + rv.round_title }));
			var msg = '';
			if (q.reason === 'tie') { msg = t('tie_msg', 'Tie at the cut-off. Tick the clear qualifiers plus exactly') + ' ' + q.slots + ' ' + t('tie_msg2', 'of the tied teams.'); }
			else if (q.reason === 'manual' || q.reason === 'config') { msg = t('manual_msg', 'Select the qualifying teams manually.'); }
			else { msg = t('auto_msg', 'Qualification by rules') + ': ' + ({ top_n: 'Top ' + q.n, min_score: 'Min score ' + q.min_score, combined: 'Min score ' + q.min_score + ' + top ' + q.n }[q.mode] || q.mode); }
			secReview.appendChild(el('p', { 'class': manual ? 'tqc-warn' : 'tqc-muted', text: msg }));
			var tbl = el('table', { 'class': 'tqc-table' });
			tbl.appendChild(el('thead', null, [el('tr', null, [manual ? el('th') : null, el('th', { text: '#' }), el('th', { text: t('team', 'Team') }), el('th', { text: t('score', 'Score') }), el('th', { text: '✓' }), el('th', { text: '✗' }), el('th', { text: t('outcome', 'Outcome') })])]));
			var tb = el('tbody');
			rv.rows.forEach(function (r, i) {
				if (manual && S.sel[r.team_id] === undefined) { S.sel[r.team_id] = (q.sure_ids || []).indexOf(r.team_id) !== -1; }
				var tr = el('tr', { 'class': 'o-' + r.outcome });
				if (manual) {
					var cb = el('input', { type: 'checkbox', 'aria-label': r.name, onchange: function () { S.sel[r.team_id] = this.checked; } });
					cb.checked = !!S.sel[r.team_id];
					tr.appendChild(el('td', null, [cb]));
				}
				tr.appendChild(el('td', { text: (i + 1) + (r.tied ? '=' : '') }));
				tr.appendChild(el('td', { text: r.name }));
				tr.appendChild(el('td', { text: r.score }));
				tr.appendChild(el('td', { text: r.correct })); tr.appendChild(el('td', { text: r.incorrect }));
				tr.appendChild(el('td', null, [pill({ qualified: t('qualified', 'Qualified'), eliminated: t('eliminated', 'Eliminated'), tied: t('tied', 'Tied'), undecided: t('undecided', 'Host decides') }[r.outcome] || r.outcome, 'p-' + r.outcome)]));
				tb.appendChild(tr);
			});
			tbl.appendChild(tb); secReview.appendChild(tbl);
			secReview.appendChild(btn(t('confirm_round', 'Confirm results & qualification'), 'primary big', function () {
				var ids = null;
				if (manual) { ids = Object.keys(S.sel).filter(function (k) { return S.sel[k]; }).map(Number); }
				A.confirmRound(rv.round_id, ids);
			}, !a.confirm_round || S.busy));
		}

		/* ---------- v2: rounds, private results, reserve teams ---------- */
		function roundStatusLabel(st, published) {
			return { draft: t('rs_draft', 'Not started'), allocated: t('rs_allocated', 'Questions ready'), active: t('rs_active', 'Live'), review: t('rs_review', 'Ended · results private'), completed: published ? t('rs_published', 'Results published') : t('rs_closed', 'Closed') }[st] || st;
		}
		function outcomeLabel(o) {
			return { qualified: t('qualified', 'Qualified'), disqualified: t('disqualified', 'Disqualified'), eliminated: t('disqualified', 'Disqualified'), reserve: t('reserve', 'Reserve (tie)'), tied: t('tied', 'Tied'), undecided: t('undecided', 'Host decides') }[o] || o || '';
		}
		function tieLabel(st) {
			return { tied: t('ts_tied', 'Tied · no reserve quiz yet'), scheduled: t('ts_scheduled', 'Reserve quiz prepared'), live: t('ts_live', 'Reserve quiz live'), ended: t('ts_ended', 'Reserve quiz ended'), resolved: t('ts_resolved', 'Resolved') }[st] || st;
		}
		function quizSelect(value, onchange, label) {
			var sel = el('select', { 'aria-label': label || t('qsm_quiz', 'QSM quiz'), onchange: onchange });
			sel.appendChild(el('option', { value: '0', text: '— ' + t('choose_quiz', 'Choose a QSM quiz') + ' —' }));
			(S.state.host.quizzes || []).forEach(function (q) {
				var o = el('option', { value: q.id, text: q.name + ' (' + q.questions + ' ' + t('questions', 'questions') + ')' });
				if (parseInt(value, 10) === q.id) { o.selected = true; }
				sel.appendChild(o);
			});
			return sel;
		}
		/** Pending tie per team (from every ended round's reserve overview). */
		function pendingTies() {
			var out = {};
			(S.state.host.results || []).forEach(function (r) {
				if (!r.reserve) { return; }
				r.reserve.groups.forEach(function (g) { g.teams.forEach(function (x) { if (x.tie_status !== 'resolved') { out[x.team_id] = r.round_title + ' · ' + tieLabel(x.tie_status); } }); });
			});
			return out;
		}

		function paintRounds() {
			var s = S.state; if (!s || !s.host.rounds) { return; }
			var h = s.host;
			if (!keyChanged('rounds', [h.rounds, h.team_status, h.quizzes, s.competition.status, s.phase, S.busy, S.openRound])) { return; }
			secRounds.innerHTML = '';
			secRounds.appendChild(el('h3', { text: t('rounds', 'Rounds') }));
			if (s.competition.status === 'draft') { secRounds.appendChild(el('p', { 'class': 'tqc-muted', text: t('rounds_draft', 'Rounds can be prepared here; they can be started once the competition is started.') })); }
			var ties = pendingTies(), statusOf = {};
			(h.team_status || []).forEach(function (x) { statusOf[x.id] = x; });
			var list = el('div', { 'class': 'tqc-h-roundlist' });
			h.rounds.forEach(function (r) {
				var card = el('div', { 'class': 'tqc-h-round k-' + r.kind + ' rs-' + r.status + (r.published ? ' is-published' : '') });
				var head = el('div', { 'class': 'tqc-h-round-head' }, [
					el('strong', { text: r.title, dir: 'auto' }),
					r.kind === 'reserve' ? pill(t('reserve_quiz', 'Reserve quiz'), 'p-tied') : null,
					pill(roundStatusLabel(r.status, r.published), 'rs-' + r.status),
					r.quiz_name ? el('span', { 'class': 'tqc-muted', text: 'QSM: ' + r.quiz_name }) : null,
					el('span', { 'class': 'tqc-muted', text: r.team_ids.length + ' ' + t('teams', 'teams') + ' · ' + r.questions_per_team + ' ' + t('q_per_team', 'questions per team') })
				]);
				card.appendChild(head);
				var row = el('div', { 'class': 'tqc-row' });
				var live = s.competition.status === 'active' || s.competition.status === 'paused';
				if (r.editable) {
					row.appendChild(btn(S.openRound === r.id ? t('close_setup', 'Close setup') : t('setup', 'Set up quiz & teams'), 'sm', function () { S.openRound = S.openRound === r.id ? 0 : r.id; paintRounds(); }, S.busy));
					row.appendChild(btn('▶ ' + t('start_round', 'Start') + ' ' + r.title, 'sm primary', function () { A.startRound(r.id); }, S.busy || !r.can_start, r.start_blocker || false));
					if (live || r.kind === 'reserve') { row.appendChild(btn(t('delete', 'Delete'), 'sm danger', function () { A.deleteRound(r.id); }, S.busy)); }
				}
				if (r.status === 'active') { row.appendChild(btn('■ ' + t('end_round', 'End') + ' ' + r.title, 'sm danger', function () { A.endRound(r.id, r.title); }, S.busy)); }
				if (r.status === 'review' || r.status === 'completed') {
					row.appendChild(btn(t('view_results', 'View results'), 'sm' + (S.viewRound === r.id ? ' primary' : ''), function () { S.viewRound = r.id; paintAll(); secResults.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, false));
				}
				card.appendChild(row);
				if (r.editable && r.start_blocker && live) { card.appendChild(el('p', { 'class': 'tqc-muted', text: r.start_blocker })); }
				if (r.editable && r.plan && r.plan.shortage > 0) { card.appendChild(el('p', { 'class': 'tqc-warn', text: t('shortage', 'Not enough unused questions in this quiz:') + ' ' + r.plan.needed + ' ' + t('needed', 'needed') + ', ' + r.plan.available + ' ' + t('available', 'available') + '.' })); }
				if (r.editable && S.openRound === r.id) { card.appendChild(roundSetupForm(r, statusOf, ties)); }
				list.appendChild(card);
			});
			secRounds.appendChild(list);
			if (s.competition.status !== 'completed') { secRounds.appendChild(btn('+ ' + t('add_round', 'Add round'), 'sm', A.addRound, S.busy)); }
		}

		function roundSetupForm(r, statusOf, ties) {
			var dft = S.drafts[r.id] || (S.drafts[r.id] = { title: r.title, quiz: r.qsm_quiz_id, per: r.questions_per_team, time: r.time_limit, teams: (function () { var m = {}; r.team_ids.forEach(function (id) { m[id] = true; }); return m; })() });
			var box = el('div', { 'class': 'tqc-h-setup' });
			var title = el('input', { type: 'text', value: dft.title, maxlength: '190', 'aria-label': t('round_name', 'Round name'), oninput: function () { dft.title = this.value; } });
			var quiz = quizSelect(dft.quiz, function () { dft.quiz = parseInt(this.value, 10) || 0; });
			var per = el('input', { type: 'number', min: '1', max: '50', value: dft.per, 'aria-label': t('q_per_team', 'Questions per team'), oninput: function () { dft.per = parseInt(this.value, 10) || 1; } });
			var time = el('input', { type: 'number', min: '5', max: '3600', value: dft.time, 'aria-label': t('seconds', 'Seconds per question'), oninput: function () { dft.time = parseInt(this.value, 10) || 30; } });
			box.appendChild(el('div', { 'class': 'tqc-h-setup-grid' }, [
				el('label', null, [t('round_name', 'Round name'), title]),
				el('label', null, [t('qsm_quiz', 'QSM quiz'), quiz]),
				el('label', null, [t('q_per_team', 'Questions per team'), per]),
				el('label', null, [t('seconds', 'Seconds per question'), time])
			]));
			box.appendChild(el('div', { 'class': 'tqc-h-setup-label', text: r.kind === 'reserve' ? t('reserve_teams_sel', 'Tied teams in this reserve quiz') : t('team_sel', 'Participating teams (include / exclude)') }));
			var tl = el('ul', { 'class': 'tqc-h-teamsel' });
			(S.state.host.team_status || []).forEach(function (x) {
				var cb = el('input', { type: 'checkbox', onchange: function () { dft.teams[x.id] = this.checked; } });
				cb.checked = !!dft.teams[x.id];
				var info = [];
				if (x.latest) { info.push(pill(outcomeLabel(x.latest.outcome) + ' · ' + x.latest.round_title, 'p-' + (x.latest.outcome === 'eliminated' ? 'disqualified' : x.latest.outcome))); }
				if (ties[x.id]) { info.push(pill(t('tie', 'Tie') + ': ' + ties[x.id], 'p-tied')); }
				tl.appendChild(el('li', null, [el('label', null, [cb, el('span', { 'class': 'nm', text: x.name, dir: 'auto' })].concat(info))]));
			});
			box.appendChild(tl);
			box.appendChild(el('div', { 'class': 'tqc-row' }, [
				btn(t('save_round', 'Save round'), 'primary sm', function () {
					var ids = Object.keys(dft.teams).filter(function (k) { return dft.teams[k]; }).map(Number);
					A.setupRound(r.id, { title: dft.title, qsm_quiz_id: dft.quiz, questions_per_team: dft.per, time_limit: dft.time, team_ids: ids });
				}, S.busy),
				btn(t('select_qualified', 'Select qualified teams'), 'sm', function () {
					(S.state.host.team_status || []).forEach(function (x) { dft.teams[x.id] = !!(x.latest && x.latest.outcome === 'qualified') || (!x.latest && x.status !== 'eliminated'); });
					S.keys.rounds = ''; paintRounds();
				}, S.busy)
			]));
			return box;
		}

		function currentResults() {
			var s = S.state, list = s.host.results || [];
			if (!list.length) { return null; }
			var pick = null;
			list.forEach(function (r) { if (r.round_id === S.viewRound) { pick = r; } });
			if (!pick) { list.forEach(function (r) { if (r.status === 'review') { pick = r; } }); }
			return pick;
		}

		function paintResults() {
			var s = S.state; if (!s || !s.host.results) { return; }
			var rv = currentResults();
			if (!rv) { secResults.hidden = true; S.keys.results = ''; return; }
			var dec = S.dec[rv.round_id] || (S.dec[rv.round_id] = {});
			if (!keyChanged('results', [rv, dec, S.busy, s.competition.status])) { return; }
			secResults.hidden = false; secResults.innerHTML = '';
			var open = rv.status === 'review';
			secResults.appendChild(el('h3', { text: t('private_results', 'Results (private)') + ' — ' + rv.round_title }));
			secResults.appendChild(el('p', { 'class': open ? 'tqc-warn' : 'tqc-muted', text: open ? t('results_private_msg', 'Only you can see these results. The round rules are already ticked; change any team before publishing. Teams tied at the cut-off can be left for a reserve quiz.') : (rv.published ? t('results_published_msg', 'Published. These decisions are shown on the live screen and kept in the history.') : t('results_closed_msg', 'This round was closed without publishing.')) }));
			var tbl = el('table', { 'class': 'tqc-table tqc-h-restable' });
			tbl.appendChild(el('thead', null, [el('tr', null, [el('th', { text: '#' }), el('th', { text: t('team', 'Team') }), el('th', { text: t('total_marks', 'Total marks') }), el('th', { text: '✓' }), el('th', { text: '✗' }), el('th', { text: t('final_score', 'Final score') }), el('th', { text: t('tie', 'Tie') }), el('th', { text: open ? t('decision', 'Decision') : t('outcome', 'Outcome') })])]));
			var tb = el('tbody');
			rv.rows.forEach(function (r) {
				var cur = (dec[r.team_id] !== undefined ? dec[r.team_id] : r.decision) || (open ? r.suggested : '') || '';
				var tr = el('tr', { 'class': 'd-' + (cur || 'none') });
				tr.appendChild(el('td', { text: r.rank }));
				tr.appendChild(el('td', { text: r.name, dir: 'auto' }));
				tr.appendChild(el('td', { text: r.total_points }));
				tr.appendChild(el('td', { text: r.correct }));
				tr.appendChild(el('td', { text: r.incorrect }));
				tr.appendChild(el('td', { 'class': 'sc', text: r.score }));
				tr.appendChild(el('td', null, [r.tie_group >= 0 ? pill(t('tie', 'Tie') + ' ' + (r.tie_group + 1), 'p-tied') : null]));
				if (open) {
					var q = btn('✔ ' + t('qualify', 'Qualify'), 'sm' + (cur === 'qualified' ? ' ok' : ''), function () { dec[r.team_id] = cur === 'qualified' ? '' : 'qualified'; paintResults(); }, S.busy);
					var d2 = btn('✖ ' + t('disqualify', 'Disqualify'), 'sm' + (cur === 'disqualified' ? ' bad' : ''), function () { dec[r.team_id] = cur === 'disqualified' ? '' : 'disqualified'; paintResults(); }, S.busy);
					q.setAttribute('aria-pressed', cur === 'qualified' ? 'true' : 'false'); d2.setAttribute('aria-pressed', cur === 'disqualified' ? 'true' : 'false');
					tr.appendChild(el('td', { 'class': 'tqc-h-dec' }, [q, d2]));
				} else {
					var o = r.decision || '';
					tr.appendChild(el('td', null, [o ? pill(outcomeLabel(o), 'p-' + (o === 'eliminated' ? 'disqualified' : o)) : null]));
				}
				tb.appendChild(tr);
			});
			tbl.appendChild(tb); secResults.appendChild(tbl);
			if (rv.tie_groups.length) {
				secResults.appendChild(el('p', { 'class': 'tqc-muted', text: t('ties_found', 'Equal final marks detected:') + ' ' + rv.tie_groups.map(function (g, i) { return t('tie', 'Tie') + ' ' + (i + 1) + ' (' + g.score + ')'; }).join(', ') + '. ' + t('ties_hint', 'See Reserve Teams below.') }));
			} else {
				secResults.appendChild(el('p', { 'class': 'tqc-muted', text: t('no_ties', 'No equal final marks: no reserve quiz is needed.') }));
			}
			if (open) {
				secResults.appendChild(el('div', { 'class': 'tqc-row' }, [
					btn(t('save_decisions', 'Save decisions'), '', function () { A.saveDecisions(rv.round_id); }, S.busy),
					btn('📣 ' + t('publish', 'Publish Round Results'), 'primary big', function () { A.publish(rv.round_id); }, S.busy)
				]));
			}
		}

		function paintReserve() {
			var s = S.state; if (!s || !s.host.results) { return; }
			var rv = currentResults();
			var ov = rv && rv.reserve;
			if (!ov || !ov.groups.length) { secReserve.hidden = true; S.keys.reserve = ''; return; }
			if (!keyChanged('reserve', [ov, S.resv, S.busy, s.host.quizzes, s.competition.status])) { return; }
			secReserve.hidden = false; secReserve.innerHTML = '';
			secReserve.appendChild(el('h3', { text: t('reserve_teams', 'Reserve teams') + ' — ' + ov.round_title }));
			secReserve.appendChild(el('p', { 'class': 'tqc-muted', text: t('reserve_msg', 'Teams with exactly equal final marks. Nobody is qualified or eliminated automatically: run a reserve quiz for a tie group, or decide directly in the results above.') }));
			ov.groups.forEach(function (g) {
				var key = ov.round_id + ':' + g.index, st = S.resv[key] || (S.resv[key] = { teams: {}, quiz: 0, per: 2 });
				var box = el('div', { 'class': 'tqc-h-tiegroup' });
				box.appendChild(el('h4', { text: t('tie', 'Tie') + ' ' + (g.index + 1) + ' · ' + g.score + ' ' + t('pts', 'pts') }));
				var tbl = el('table', { 'class': 'tqc-table' });
				tbl.appendChild(el('thead', null, [el('tr', null, [el('th'), el('th', { text: t('reserve_team', 'Reserve team') }), el('th', { text: t('orig_round', 'Original round') }), el('th', { text: t('orig_score', 'Original score') }), el('th', { text: t('tie_status', 'Tie status') })])]));
				var tb = el('tbody'), selectable = 0;
				g.teams.forEach(function (x) {
					var free = x.tie_status === 'tied';
					if (free) { selectable++; if (st.teams[x.team_id] === undefined) { st.teams[x.team_id] = true; } }
					var cb = el('input', { type: 'checkbox', 'aria-label': x.name, onchange: function () { st.teams[x.team_id] = this.checked; } });
					cb.checked = free && !!st.teams[x.team_id]; if (!free) { cb.disabled = true; }
					tb.appendChild(el('tr', null, [el('td', null, [cb]), el('td', { text: x.name, dir: 'auto' }), el('td', { text: x.round_title }), el('td', { text: x.score }), el('td', null, [pill(tieLabel(x.tie_status) + (x.reserve_outcome ? ' · ' + outcomeLabel(x.reserve_outcome) : ''), 'ts-' + x.tie_status)])]));
				});
				tbl.appendChild(tb); box.appendChild(tbl);
				if (selectable >= 2 && (s.competition.status === 'active' || s.competition.status === 'paused')) {
					var per = el('input', { type: 'number', min: '1', max: '20', value: st.per, 'aria-label': t('q_per_team', 'Questions per team'), oninput: function () { st.per = parseInt(this.value, 10) || 1; } });
					box.appendChild(el('div', { 'class': 'tqc-row tqc-h-reserve-start' }, [
						el('label', null, [t('reserve_quiz_sel', 'Reserve QSM quiz') + ' ', quizSelect(st.quiz, function () { st.quiz = parseInt(this.value, 10) || 0; }, t('reserve_quiz_sel', 'Reserve QSM quiz'))]),
						el('label', null, [t('q_per_team', 'Questions per team') + ' ', per]),
						btn('▶ ' + t('start_reserve', 'Start Reserve Quiz'), 'primary', function () { A.startReserve(ov.round_id, g.index); }, S.busy || s.phase === 'turn', s.phase === 'turn' ? t('round_running', 'Another round is live.') : false)
					]));
				}
				secReserve.appendChild(box);
			});
		}

		function paintBoard() {
			var s = S.state; if (!s) { return; }
			if (!keyChanged('board', s.scoreboard)) { return; }
			secBoard.innerHTML = ''; secBoard.appendChild(el('h3', { text: t('scoreboard', 'Scoreboard') }));
			var ol = el('ol', { 'class': 'tqc-h-board' });
			s.scoreboard.forEach(function (r, i) {
				var li = el('li', { 'class': (s.team && s.team.id === r.team_id ? 'is-active ' : '') + (r.status === 'eliminated' ? 'is-out' : '') }, [el('span', { 'class': 'rk', text: i + 1 }), el('span', { 'class': 'nm', text: r.name }), el('span', { 'class': 'sc', text: r.score })]);
				ol.appendChild(li);
			});
			secBoard.appendChild(ol);
		}

		function paintTurns() {
			var s = S.state; if (!s) { return; }
			if (!keyChanged('turns', s.host.turns.map(function (x) { return [x.id, x.status, x.resolution]; }))) { return; }
			secTurns.innerHTML = ''; secTurns.appendChild(el('h3', { text: t('progress', 'Round progress') }));
			var ul = el('ol', { 'class': 'tqc-h-turns' });
			s.host.turns.forEach(function (x) {
				var mark = { correct: '✔', incorrect: '✖', timeout: '⏱', void: '—' }[x.resolution] || (x.status === 'active' ? '▶' : '·');
				ul.appendChild(el('li', { 'class': 'st-' + x.status + ' r-' + x.resolution }, [el('span', { 'class': 'mk', text: mark }), el('span', { text: x.team + ' – Q' + x.seq })]));
			});
			if (!s.host.turns.length) { ul.appendChild(el('li', { 'class': 'tqc-muted', text: t('none_yet', 'No turns yet.') })); }
			secTurns.appendChild(ul);
		}

		function paintAdjust() {
			var s = S.state; if (!s) { return; }
			if (!keyChanged('adjust', [s.host.teams, s.host.allowed.adjust_score])) { return; }
			secAdjust.innerHTML = ''; secAdjust.appendChild(el('h3', { text: t('adjust', 'Manual score adjustment') }));
			if (!s.host.allowed.adjust_score) { secAdjust.appendChild(el('p', { 'class': 'tqc-muted', text: t('adjust_na', 'Available while the competition is active or paused.') })); return; }
			var sel = el('select', { 'aria-label': t('team', 'Team') });
			s.host.teams.forEach(function (x) { sel.appendChild(el('option', { value: x.id, text: x.name })); });
			var pts = el('input', { type: 'number', step: '1', min: '-1000', max: '1000', placeholder: '+/- points', 'aria-label': t('points', 'Points') });
			var why = el('input', { type: 'text', maxlength: '200', placeholder: t('reason', 'Reason (required, audit logged)'), 'aria-label': t('reason', 'Reason') });
			var go = btn(t('apply', 'Apply'), 'sm', function () {
				if (!why.value.trim() || !parseInt(pts.value, 10)) { say(t('adjust_invalid', 'Enter points and a reason.'), 'warn'); return; }
				A_adjust(sel.value, parseInt(pts.value, 10), why.value.trim()).then(function (res) { if (res && res.ok) { pts.value = ''; why.value = ''; } });
			}, false);
			secAdjust.appendChild(el('div', { 'class': 'tqc-form' }, [sel, pts, why, go]));
		}
		function A_adjust(team, points, reason) { return act('POST', '/competitions/' + S.id + '/adjust-score', { team_id: parseInt(team, 10), points: points, reason: reason }, t('adjusted', 'Score adjusted.')); }

		function paintDisplay() {
			var s = S.state; if (!s) { return; }
			if (!keyChanged('display', [s.view, s.host.can_manage, S.link, s.competition.status, S.busy])) { return; }
			secDisplay.innerHTML = ''; secDisplay.appendChild(el('h3', { text: t('display', 'Presentation screen') }));
			var v = el('div', { 'class': 'tqc-row' }, [
				btn(t('show_auto', 'Auto'), 'sm' + (s.view === 'auto' ? ' primary' : ''), function () { A.view('auto'); }, S.busy),
				btn(t('show_board', 'Show scoreboard'), 'sm' + (s.view === 'scoreboard' ? ' primary' : ''), function () { A.view('scoreboard'); }, S.busy)
			]);
			secDisplay.appendChild(v);
			if (s.host.can_manage) {
				secDisplay.appendChild(btn(t('make_link', 'Create display link'), 'sm', function () {
					api.request('POST', '/competitions/' + S.id + '/tokens', { label: 'Presentation screen', ttl_hours: 72 }).then(function (res) {
						if (res.ok) { S.link = res.data.url; paintDisplay(); } else { say(errMsg(res), 'err'); }
					});
				}, false));
			}
			if (S.link) {
				var inp = el('input', { type: 'text', readonly: 'readonly', value: S.link, 'aria-label': t('link', 'Display link') });
				inp.addEventListener('focus', function () { inp.select(); });
				secDisplay.appendChild(el('div', { 'class': 'tqc-link' }, [inp, el('a', { href: S.link, target: '_blank', rel: 'noopener', 'class': 'tqc-btn sm', text: t('open', 'Open') })]));
				secDisplay.appendChild(el('p', { 'class': 'tqc-muted', text: t('link_note', 'Shown once. Valid 72 hours. Read-only. Revoke it from the admin area.') }));
			}
		}

		// The live quiz link, always visible at the top: copy it, open it, or create it with one click.
		function paintLive() {
			var s = S.state; if (!s || !s.host || !s.host.live_link) { return; }
			var ll = s.host.live_link;
			if (!keyChanged('live', [ll.enabled, ll.url, s.competition.status])) { return; }
			liveBar.innerHTML = '';
			liveBar.className = 'tqc-h-live' + (ll.enabled ? ' is-on' : '');
			liveBar.appendChild(el('strong', { text: t('live_link', 'Live quiz link') }));
			if (ll.enabled) {
				var inp = el('input', { type: 'text', readonly: 'readonly', value: ll.url, 'aria-label': t('live_link', 'Live quiz link'), onfocus: function () { this.select(); } });
				var copy = el('button', { type: 'button', 'class': 'tqc-btn sm', text: t('copy_link', 'Copy link'), onclick: function () {
					inp.select();
					var done = function () { var old = copy.textContent; copy.textContent = '\u2713 ' + t('copied', 'Copied'); setTimeout(function () { copy.textContent = old; }, 1500); };
					if (w.navigator.clipboard && w.navigator.clipboard.writeText) { w.navigator.clipboard.writeText(ll.url).then(done, function () { d.execCommand('copy'); done(); }); } else { d.execCommand('copy'); done(); }
				} });
				liveBar.appendChild(inp); liveBar.appendChild(copy);
				liveBar.appendChild(el('a', { href: ll.url, target: '_blank', rel: 'noopener', 'class': 'tqc-btn sm', text: t('open_live', 'Open live screen') }));
			} else {
				liveBar.appendChild(el('span', { 'class': 'tqc-muted', text: t('live_link_off', 'Create one permanent link anyone can open to watch the live quiz.') }));
				liveBar.appendChild(el('button', { type: 'button', 'class': 'tqc-btn sm primary', text: t('live_link_create', 'Create live quiz link'), onclick: function () {
					api.request('POST', '/competitions/' + S.id + '/public-screen', { on: 1 }).then(function (res) {
						if (res.ok) { S.keys.live = null; poller.version = 0; poller.kick(); } else { say(errMsg(res), 'err', true); }
					});
				} }));
			}
		}

		function paintAll() { paintLive(); paintTop(); paintControls(); paintRounds(); paintTurn(); paintActions(); paintResults(); paintReserve(); paintReview(); paintBoard(); paintTurns(); paintAdjust(); paintDisplay(); tickTimer(); }

		function tickTimer() {
			var s = S.state; if (!s || !s.turn) { return; }
			var box = secTurn.querySelector('.tqc-h-timer'); if (!box) { return; }
			var tm = s.turn.timer, rem = TQC.remaining(api, tm), num = box.querySelector('.num'), bar = box.querySelector('i');
			if (s.turn.status === 'active') {
				num.textContent = TQC.fmt(rem) + (tm.paused ? ' ⏸' : '');
				bar.style.width = (tm.duration_ms ? Math.max(0, Math.min(100, rem / tm.duration_ms * 100)) : 0) + '%';
				box.className = 'tqc-h-timer' + (rem <= 5000 ? ' crit' : (rem <= 10000 ? ' warn' : ''));
			} else if (s.turn.status === 'pending') { num.textContent = TQC.fmt(tm.duration_ms); bar.style.width = '100%'; }
			else { num.textContent = s.turn.status === 'timed_out' ? t('timeup', "Time's up") : '—'; bar.style.width = '0%'; box.className = 'tqc-h-timer is-done'; }
		}
		setInterval(tickTimer, 100);

		/* ---------- polling ---------- */
		function onState(s) {
			if (S.state && S.state.turn && s.turn && S.state.turn.id !== s.turn.id) { S.deciding = false; S.reqId = ''; }
			if (s.phase !== 'round_review') { S.sel = {}; }
			if (s.phase === 'round_review' && s.round && (!S.state || S.state.phase !== 'round_review' || !S.state.round || S.state.round.id !== s.round.id)) { S.viewRound = s.round.id; }
			S.state = s; paintAll();
		}
		function startPolling() {
			if (poller) { poller.stop(); }
			S.state = null; S.keys = {}; S.deciding = false; S.sel = {}; S.drafts = {}; S.dec = {}; S.resv = {}; S.viewRound = 0; S.openRound = 0;
			poller = new TQC.Poller({
				fetchState: function (since) { return api.request('GET', '/competitions/' + S.id + '/state' + (since ? '?since=' + since : '')); },
				onState: onState,
				onStatus: function (st, res) {
					S.conn = st === 'auth' ? 'auth' : (st === 'offline' ? 'offline' : 'online');
					if (st === 'auth') { say(t('session_expired', 'Your session has expired or you are not allowed to host. Reload the page and log in again.'), 'err', true); }
					else if (st === 'offline') { say(t('offline_msg', 'Connection lost. The competition keeps running on the server; reconnecting...'), 'warn', true); }
					else if (st === 'online') { notice.hidden = true; }
					paintTop();
				}
			});
			poller.fast = function () { var s = S.state; return !!(s && s.turn && s.turn.status === 'active' && s.turn.timer.running && TQC.remaining(api, s.turn.timer) < 1500); };
			poller.bindRecovery();
			poller.start();
		}
		function selectCompetition(id) {
			S.id = id; TQC.store.set('tqc_host_comp', String(id));
			startPolling();
		}

		/* ---------- bootstrap ---------- */
		api.request('GET', '/competitions?archived=0').then(function (res) {
			if (!res.ok) {
				say(res.status === 401 || res.status === 403 ? t('session_expired', 'Your session has expired or you are not allowed to host.') : errMsg(res), 'err', true);
				return;
			}
			S.list = (res.data || []).filter(function (c) { return c.status !== 'draft' || true; });
			if (!S.list.length) { root.appendChild(el('p', { 'class': 'tqc-muted', text: t('no_comp', 'No competitions yet. Create one in the admin area.') })); return; }
			var remembered = parseInt(TQC.store.get('tqc_host_comp', '0'), 10);
			if (!S.id || !S.list.some(function (c) { return c.id === S.id; })) {
				var pick = S.list.filter(function (c) { return c.id === remembered; })[0] || S.list.filter(function (c) { return c.status === 'active' || c.status === 'paused'; })[0] || S.list.filter(function (c) { return c.status === 'ready'; })[0] || S.list[0];
				S.id = pick.id;
			}
			startPolling();
		});
	}

	TQC.initHost = init;
	d.addEventListener('DOMContentLoaded', function () {
		var node = d.getElementById('tqc-host-root'), cfgNode = d.getElementById('tqc-host-config');
		if (!node || !cfgNode) { return; }
		var cfg; try { cfg = JSON.parse(cfgNode.textContent); } catch (e) { return; }
		init(node, cfg);
	});
})(window, document);
