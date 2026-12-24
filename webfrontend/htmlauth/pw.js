/* Pumpenwaechter: haelt die Karten der Uebersicht frisch. */
(function () {
	var karten = document.getElementById('pw-karten'), alt = document.getElementById('pw-alt'), laeuft = false;
	if (!karten) { return; }
	/* Das Laufrad soll beim Austausch der Karten nicht zurueckspringen. */
	function drehen() {
		karten.querySelectorAll('.pw-rad g').forEach(function (g) { g.style.animationDelay = -(Date.now() % 2400) + 'ms'; });
	}
	function stellen() {
		var s = {};
		karten.querySelectorAll('[data-pumpe]').forEach(function (k) { var r = k.querySelector('.pw-rad'); if (r) { s[k.dataset.pumpe] = r.style.getPropertyValue('--x'); } });
		return s;
	}
	function holen() {
		/* Nicht nachladen, waehrend jemand liest, tippt oder die Seite nicht sieht. */
		if (laeuft || document.hidden || !karten.offsetParent || karten.contains(document.activeElement) || karten.querySelector('.pw-tage li:hover, button:hover, a:hover')) { return; }
		laeuft = true;
		var ab = new AbortController(), uhr = setTimeout(function () { ab.abort(); }, 8000);
		fetch('index.php?teil=uebersicht', { signal: ab.signal, cache: 'no-store', credentials: 'same-origin' }).then(function (r) {
			if (!r.ok || r.headers.get('X-Pumpenwacht') !== 'uebersicht') { throw new Error(r.status); }
			return r.text();
		}).then(function (t) {
			if (karten.contains(document.activeElement)) { return; }
			var vorher = stellen();
			karten.innerHTML = t;
			alt.hidden = true;
			drehen();
			karten.querySelectorAll('[data-pumpe]').forEach(function (k) {
				var r = k.querySelector('.pw-rad'), v = vorher[k.dataset.pumpe];
				var neu = r && r.style.getPropertyValue('--x');
				if (!r || !v || v === neu) { return; }
				r.style.setProperty('--x', v);
				r.getBoundingClientRect();
				r.style.setProperty('--x', neu);
			});
		}).catch(function () { alt.hidden = false; }).then(function () { clearTimeout(uhr); laeuft = false; });
	}
	drehen();
	setInterval(holen, 10000);
	document.addEventListener('visibilitychange', holen);
})();

/* Schmale Anzeige: die Leiste rollt so weit, dass der offene Reiter zu sehen ist. */
(function () {
	var leiste = document.querySelector('.sm-tabs'), offen = leiste && leiste.querySelector('.sm-active');
	if (offen) { leiste.scrollLeft += offen.getBoundingClientRect().left - leiste.getBoundingClientRect().left - 40; }
})();
