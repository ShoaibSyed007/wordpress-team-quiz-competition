/*! TQC common: API client, clock sync, resilient poller, synthesized sounds. No dependencies. */
(function (w) {
	'use strict';

	var TQC = w.TQC = w.TQC || {};

	/* ---------- helpers ---------- */
	TQC.esc = function (s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	};
	TQC.el = function (tag, attrs, children) {
		var n = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (k) {
				if (k === 'class') { n.className = attrs[k]; }
				else if (k === 'text') { n.textContent = attrs[k]; }
				else if (k === 'html') { n.innerHTML = attrs[k]; } // only ever used with server-sanitised HTML
				else if (k.indexOf('on') === 0 && typeof attrs[k] === 'function') { n.addEventListener(k.slice(2), attrs[k]); }
				else if (attrs[k] !== false && attrs[k] != null) { n.setAttribute(k, attrs[k]); }
			});
		}
		(children || []).forEach(function (c) { if (c) { n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); } });
		return n;
	};
	/* ---------- right-to-left text (Arabic, Persian, Urdu) ---------- */
	var RTL_RE = /[\u0590-\u08FF\uFB1D-\uFDFF\uFE70-\uFEFF]/g, LTR_RE = /[A-Za-z\u00C0-\u024F\u0370-\u03FF\u0400-\u04FF]/g, URDU_RE = /[\u0679\u0688\u0691\u06BA\u06BE\u06C1\u06D2\u06D3]/;
	/** Plain text of (server-sanitised) HTML, parsed inertly. */
	TQC.textOf = function (html) {
		try { return new DOMParser().parseFromString(String(html || ''), 'text/html').body.textContent || ''; } catch (e) { return String(html || '').replace(/<[^>]*>/g, ' '); }
	};
	/** 'rtl' when right-to-left letters outnumber Latin letters, else 'ltr'. */
	TQC.dirOf = function (text) {
		var r = (String(text || '').match(RTL_RE) || []).length, l = (String(text || '').match(LTR_RE) || []).length;
		return r > l ? 'rtl' : 'ltr';
	};
	/** CSS class for the script's font stack: tqc-ur (Urdu), tqc-ar (Arabic/Persian) or ''. */
	TQC.scriptClass = function (text) {
		if (TQC.dirOf(text) !== 'rtl') { return ''; }
		return URDU_RE.test(text) ? 'tqc-ur' : 'tqc-ar';
	};
	var AR_LETTERS = ['\u0623', '\u0628', '\u062C', '\u062F', '\u0647', '\u0648', '\u0632', '\u062D'];
	/** Option label: A B C D, or 0623 0628 062C 062F for right-to-left questions. */
	TQC.optLabel = function (i, rtl) { return rtl ? (AR_LETTERS[i] || String(i + 1)) : String.fromCharCode(65 + i); };
	/** Direction of a question as a whole: its text, else the majority of its options. */
	TQC.questionDir = function (q) {
		if (!q) { return 'ltr'; }
		var txt = TQC.textOf(q.html || '') + ' ' + (q.heading || '');
		if (txt.trim().length > 1) { return TQC.dirOf(txt); }
		var all = (q.options || []).map(function (o) { return TQC.textOf(o.html || ''); }).join(' ');
		return TQC.dirOf(all);
	};
	TQC.uuid = function () {
		if (w.crypto && w.crypto.randomUUID) { return w.crypto.randomUUID(); }
		return 'r' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
	};
	TQC.fmt = function (ms) {
		var s = Math.max(0, Math.ceil(ms / 1000));
		var m = Math.floor(s / 60), r = s % 60;
		return (m > 0 ? m + ':' : '') + (m > 0 && r < 10 ? '0' : '') + r;
	};
	TQC.store = {
		get: function (k, d) { try { var v = w.localStorage.getItem(k); return v === null ? d : v; } catch (e) { return d; } },
		set: function (k, v) { try { w.localStorage.setItem(k, v); } catch (e) { /* private mode */ } }
	};

	/* ---------- API client ---------- */
	TQC.Api = function (cfg) {
		this.root = cfg.root.replace(/\/+$/, '');
		this.nonce = cfg.nonce || '';
		this.token = cfg.token || '';
		this.refreshUrl = cfg.refreshUrl || '';
		this.clockOffset = 0; // server_time - client_time (ms)
	};
	TQC.Api.prototype.request = function (method, path, body, opts) {
		var self = this;
		opts = opts || {};
		var headers = { 'Accept': 'application/json' };
		if (self.nonce) { headers['X-WP-Nonce'] = self.nonce; }
		if (self.token) { headers['X-TQC-Token'] = self.token; }
		var init = { method: method, headers: headers, credentials: 'same-origin', cache: 'no-store' };
		if (body !== undefined && method !== 'GET') {
			headers['Content-Type'] = 'application/json';
			init.body = JSON.stringify(body);
		}
		var t0 = Date.now();
		// Plain-permalink sites use ?rest_route=..., so a query in path must start with '&'.
		var url = self.root + (self.root.indexOf('?') !== -1 ? path.replace('?', '&') : path);
		return fetch(url, init).then(function (res) {
			var t1 = Date.now();
			return res.json().catch(function () { return null; }).then(function (data) {
				if (res.ok && data && data.server_time_ms) {
					// Estimate the clock offset assuming symmetric latency.
					var off = data.server_time_ms - (t0 + (t1 - t0) / 2);
					self.clockOffset = self.clockOffset ? self.clockOffset * 0.6 + off * 0.4 : off;
				}
				if (!res.ok && data && data.code === 'rest_cookie_invalid_nonce' && self.refreshUrl && !opts.retried) {
					return self.refreshNonce().then(function (ok) {
						return ok ? self.request(method, path, body, { retried: true }) : { ok: false, status: res.status, data: data };
					});
				}
				return { ok: res.ok, status: res.status, data: data };
			});
		}).catch(function () {
			return { ok: false, status: 0, data: { code: 'network', message: 'Network error' } };
		});
	};
	TQC.Api.prototype.refreshNonce = function () {
		var self = this;
		return fetch(self.refreshUrl, { credentials: 'same-origin', cache: 'no-store' })
			.then(function (r) { return r.ok ? r.text() : ''; })
			.then(function (t) { t = (t || '').trim(); if (/^[a-f0-9]{6,}$/i.test(t)) { self.nonce = t; return true; } return false; })
			.catch(function () { return false; });
	};
	TQC.Api.prototype.now = function () { return Date.now() + this.clockOffset; };

	/* ---------- Poller: ordered, stale-safe, self-healing ---------- */
	TQC.Poller = function (opts) {
		this.fetchState = opts.fetchState;   // function(since) -> Promise<{ok,status,data}>
		this.onState = opts.onState;         // function(state)
		this.onStatus = opts.onStatus || function () {};
		this.interval = opts.interval || 1000;
		this.fastInterval = opts.fastInterval || 300;
		this.version = 0;
		this.fails = 0;
		this.timer = null;
		this.stopped = true;
		this.inflight = false;
		this.fast = function () { return false; };
	};
	TQC.Poller.prototype.start = function () { this.stopped = false; this.tick(); };
	TQC.Poller.prototype.stop = function () { this.stopped = true; clearTimeout(this.timer); };
	TQC.Poller.prototype.kick = function () { if (!this.stopped && !this.inflight) { clearTimeout(this.timer); this.tick(); } };
	TQC.Poller.prototype.accept = function (state) {
		// Ignore stale or duplicate responses (older version than what is already rendered).
		if (!state || typeof state.version !== 'number') { return; }
		if (state.changed === false) { return; }
		if (state.version < this.version) { return; }
		this.version = state.version;
		this.onState(state);
	};
	TQC.Poller.prototype.tick = function () {
		var self = this;
		if (self.stopped) { return; }
		self.inflight = true;
		self.fetchState(self.version).then(function (res) {
			self.inflight = false;
			if (res.ok && res.data) {
				if (self.fails > 0) { self.onStatus('online'); }
				self.fails = 0;
				self.accept(res.data);
			} else {
				self.fails++;
				if (res.status === 401 || res.status === 403) { self.onStatus('auth', res); }
				else if (res.status === 404) { self.onStatus('notfound', res); }
				else if (self.fails >= 2) { self.onStatus('offline', res); }
			}
			var wait = self.interval;
			if (self.fails > 0) { wait = Math.min(8000, 1000 * Math.pow(2, Math.min(self.fails, 3))); }
			else if (self.fast()) { wait = self.fastInterval; }
			self.timer = setTimeout(function () { self.tick(); }, wait);
		});
	};
	// Re-sync immediately when the tab becomes visible / network returns.
	TQC.Poller.prototype.bindRecovery = function () {
		var self = this;
		document.addEventListener('visibilitychange', function () { if (!document.hidden) { self.kick(); } });
		w.addEventListener('online', function () { self.kick(); });
	};

	/* ---------- Sounds (Web Audio, synthesised: no asset downloads, no hotlinking) ---------- */
	TQC.Sound = (function () {
		var ctx = null, master = null, enabled = TQC.store.get('tqc_sound', '1') !== '0', unlocked = false;
		function ensure() {
			if (!ctx) {
				var AC = w.AudioContext || w.webkitAudioContext;
				if (!AC) { return null; }
				ctx = new AC();
				// Everything goes through one compressor and a master gain: loud, but never distorted.
				master = ctx.createGain(); master.gain.value = 1.6;
				var comp = ctx.createDynamicsCompressor();
				comp.threshold.value = -14; comp.knee.value = 12; comp.ratio.value = 8; comp.attack.value = 0.003; comp.release.value = 0.2;
				master.connect(comp); comp.connect(ctx.destination);
			}
			if (ctx.state === 'suspended') { ctx.resume(); }
			return ctx;
		}
		function tone(freq, start, dur, type, vol) {
			var c = ensure(); if (!c) { return; }
			var o = c.createOscillator(), g = c.createGain();
			o.type = type || 'sine'; o.frequency.value = freq;
			g.gain.setValueAtTime(0.0001, c.currentTime + start);
			g.gain.exponentialRampToValueAtTime(vol || 0.25, c.currentTime + start + 0.02);
			g.gain.exponentialRampToValueAtTime(0.0001, c.currentTime + start + dur);
			o.connect(g); g.connect(master || c.destination);
			o.start(c.currentTime + start); o.stop(c.currentTime + start + dur + 0.05);
		}
		// A burst of filtered noise: the sound of a clapping crowd.
		function applause(start, dur, vol) {
			var c = ensure(); if (!c) { return; }
			var len = Math.floor(c.sampleRate * dur), buf = c.createBuffer(1, len, c.sampleRate), d = buf.getChannelData(0);
			for (var i = 0; i < len; i++) { d[i] = (Math.random() * 2 - 1) * (0.55 + 0.45 * Math.sin(i / c.sampleRate * 38)); } // claps flutter ~6 per second
			var src = c.createBufferSource(), f = c.createBiquadFilter(), g = c.createGain();
			src.buffer = buf; f.type = 'bandpass'; f.frequency.value = 2200; f.Q.value = 0.6;
			g.gain.setValueAtTime(0.0001, c.currentTime + start);
			g.gain.exponentialRampToValueAtTime(vol, c.currentTime + start + 0.25);
			g.gain.exponentialRampToValueAtTime(0.0001, c.currentTime + start + dur);
			src.connect(f); f.connect(g); g.connect(master || c.destination);
			src.start(c.currentTime + start);
		}
		return {
			unlock: function () { unlocked = true; ensure(); },
			isUnlocked: function () { return unlocked; },
			isEnabled: function () { return enabled; },
			setEnabled: function (v) { enabled = !!v; TQC.store.set('tqc_sound', enabled ? '1' : '0'); },
			play: function (kind) {
				if (!enabled || !unlocked) { return; }
				// Correct: a bright rising fanfare, a held chord and a round of applause.
				if (kind === 'correct') {
					[[523.25, 0], [659.25, 0.14], [783.99, 0.28], [1046.5, 0.42]].forEach(function (n) { tone(n[0], n[1], 0.28, 'triangle', 0.7); tone(n[0] * 2, n[1], 0.2, 'sine', 0.3); });
					[523.25, 659.25, 783.99, 1046.5].forEach(function (f) { tone(f, 0.62, 1.1, 'triangle', 0.55); });
					tone(1318.5, 0.8, 0.9, 'sine', 0.35);
					applause(0.45, 2.6, 0.55);
				}
				else if (kind === 'incorrect') { tone(150, 0, 0.55, 'sawtooth', 0.45); tone(110, 0.05, 0.55, 'square', 0.3); }
				else if (kind === 'timeout') { tone(440, 0, 0.18, 'triangle', 0.5); tone(330, 0.2, 0.18, 'triangle', 0.5); tone(220, 0.4, 0.5, 'triangle', 0.5); }
				// Countdown: a clear clock tick every second, a brighter double tick in the last 10 s and a
				// sharp beep in the last 5 s. Loud enough to hear across a room, short enough not to blur.
				else if (kind === 'tick') { tone(1100, 0, 0.09, 'triangle', 0.5); tone(550, 0, 0.12, 'sine', 0.35); }
				else if (kind === 'warn') { tone(1320, 0, 0.1, 'triangle', 0.55); tone(1320, 0.14, 0.08, 'triangle', 0.4); }
				else if (kind === 'crit') { tone(1760, 0, 0.16, 'square', 0.32); tone(880, 0, 0.18, 'sine', 0.4); }
			}
		};
	})();

	/* ---------- Timer view (shared by host + display) ---------- */
	// Returns remaining ms computed from the SERVER deadline and the synced clock.
	TQC.remaining = function (api, timer) {
		if (!timer) { return 0; }
		// The server adds a short lead (while the answer options appear one by one) to the deadline; until
		// it is over the clock shows the full time, so it never runs while options are still arriving.
		var cap = timer.duration_ms > 0 ? timer.duration_ms : Infinity;
		if (timer.paused) { return Math.min(cap, timer.remaining_ms); }
		if (!timer.running) { return 0; }
		return Math.max(0, Math.min(cap, timer.deadline_ms - api.now()));
	};
})(window);
