(function () {
  // Feuille « Ajouter »
  document.addEventListener('click', function (e) {
    var open = e.target.closest('[data-open]');
    if (open) { var s = document.getElementById(open.dataset.open); if (s) s.hidden = false; return; }
    if (e.target.closest('[data-close]') || e.target.classList.contains('sheet')) {
      document.querySelectorAll('.sheet').forEach(function (s) { s.hidden = true; });
    }
  });

  // Formatage des montants pendant la saisie : 150000 -> 150 000
  function fmt(v) {
    var neg = v.trim().startsWith('-');
    v = v.replace(/[^\d,\.]/g, '');
    var parts = v.split(/[,\.]/);
    var ent = parts[0].replace(/^0+(?=\d)/, '');
    ent = ent.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    return (neg ? '-' : '') + ent + (parts.length > 1 ? ',' + parts.slice(1).join('').slice(0, 2) : '');
  }
  function num(v) { return parseFloat(String(v).replace(/\s/g, '').replace(',', '.')) || 0; }
  document.querySelectorAll('input.amount').forEach(function (inp) {
    if (inp.value) inp.value = fmt(inp.value);
    inp.addEventListener('input', function () { inp.value = fmt(inp.value); preview(); });
  });

  // Aperçu de la répartition d'une entrée
  var rates = document.getElementById('rates');
  function preview() {
    if (!rates) return;
    var amount = num((document.querySelector('input[name=amount]') || {}).value || 0);
    var cur = (document.querySelector('select[name=currency]') || {}).value || 'FC';
    var r = JSON.parse(rates.dataset.rates);
    Object.keys(r).forEach(function (k) {
      var el = document.querySelector('[data-split="' + k + '"]');
      if (!el) return;
      var v = amount * r[k] / 100;
      el.textContent = cur === 'USD' ? v.toFixed(2).replace('.', ',') + ' $' : Math.round(v).toLocaleString('fr-FR') + ' FC';
    });
  }
  // Le compte doit être dans la même devise que le montant
  function syncAccount() {
    var cur = document.querySelector('select[name=currency]');
    var acc = document.querySelector('select[name=account_id]');
    if (!cur || !acc) return;
    Array.prototype.forEach.call(acc.options, function (o) {
      var ok = !o.dataset.currency || o.dataset.currency === cur.value;
      o.disabled = !ok; o.hidden = !ok;
    });
    if (acc.selectedOptions[0] && acc.selectedOptions[0].disabled) acc.value = '';
  }
  document.querySelectorAll('select[name=currency]').forEach(function (s) { s.addEventListener('change', function () { preview(); syncAccount(); }); });
  syncAccount();
  preview();

  // Activité choisie -> devise et compte par défaut
  document.querySelectorAll('select[data-activity]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var o = sel.selectedOptions[0];
      var cur = document.querySelector('select[name=currency]');
      if (o && o.dataset.currency && cur) { cur.value = o.dataset.currency; preview(); }
      var acc = document.querySelector('select[name=account_id]');
      if (o && acc) acc.value = o.dataset.account || '';
      syncAccount();
    });
  });

  // Catégories et engagements selon l'enveloppe choisie dans une dépense
  function filterByEnv(sel, env) {
    if (!sel) return;
    Array.prototype.forEach.call(sel.options, function (o) {
      var show = !o.dataset.env || o.dataset.env === env;
      o.hidden = !show; o.disabled = !show;
    });
    if (sel.selectedOptions[0] && sel.selectedOptions[0].disabled) sel.value = '';
  }
  var catSel = document.querySelector('select[name=category_id]');
  var benSel = document.querySelector('select[name=beneficiary_id]');
  function filterCats() {
    var env = (document.querySelector('input[name=envelope]:checked') || {}).value;
    filterByEnv(catSel, env);
    filterByEnv(benSel, env);
  }
  document.querySelectorAll('input[name=envelope]').forEach(function (r) { r.addEventListener('change', filterCats); });
  filterCats();
  // Un engagement choisi propose son compte « d'où prendre l'argent »
  if (benSel) benSel.addEventListener('change', function () {
    var o = benSel.selectedOptions[0], acc = document.querySelector('select[name=account_id]');
    if (o && o.dataset.account && acc) { acc.value = o.dataset.account; acc.dispatchEvent(new Event('change')); }
  });

  // Pourcentages : total = 100
  var pctForm = document.getElementById('pct-form');
  if (pctForm) {
    var out = document.getElementById('pct-total');
    var upd = function () {
      var t = 0; pctForm.querySelectorAll('input[data-pct]').forEach(function (i) { t += num(i.value); });
      out.textContent = t.toLocaleString('fr-FR') + ' %';
      out.className = Math.abs(t - 100) < 0.001 ? 'pos' : 'neg';
    };
    pctForm.addEventListener('input', upd); upd();
  }

  // « Nouvel endroit » : affiche le champ pour écrire le nom
  document.querySelectorAll('.account-field').forEach(function (box) {
    var sel = box.querySelector('select');
    var extra = box.querySelector('.new-account');
    var inp = extra && extra.querySelector('input');
    var sync = function () {
      var isNew = sel.value === '__new';
      extra.hidden = !isNew;
      if (inp) inp.required = isNew;
      if (isNew && inp && document.activeElement === sel) inp.focus();
    };
    sel.addEventListener('change', sync); sync();
  });

  // Confirmation
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.confirm)) e.preventDefault(); });
  });

  // Installer l'application (PWA)
  var cards = document.querySelectorAll('[data-install]');
  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  var ua = navigator.userAgent;
  var ios = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var closed = false;
  try { closed = localStorage.getItem('install-ferme') === '1'; } catch (e) {}
  var deferred = null;
  var show = function (card, txt, withBtn) {
    if (card.dataset.install === 'auto' && closed) return;
    if (txt) card.querySelector('[data-install-txt]').innerHTML = txt;
    card.querySelector('[data-install-btn]').hidden = !withBtn;
    card.hidden = false;
  };
  if (!standalone) {
    cards.forEach(function (card) {
      if (ios) {
        show(card, /CriOS|FxiOS|EdgiOS/.test(ua)
          ? 'Sur iPhone, ouvrez cette page dans <b>Safari</b>, touchez <b>Partager</b> (carré avec une flèche) puis <b>« Sur l\'écran d\'accueil »</b>.'
          : 'Sur iPhone : touchez <b>Partager</b> (carré avec une flèche, en bas) puis <b>« Sur l\'écran d\'accueil »</b> et <b>Ajouter</b>.', false);
      } else if (card.dataset.install === 'always') {
        show(card, 'Dans le menu du navigateur <b>⋮</b>, choisissez <b>« Installer l\'application »</b> ou <b>« Ajouter à l\'écran d\'accueil »</b>.', false);
      }
      var x = card.querySelector('[data-install-close]');
      if (x) x.addEventListener('click', function () { card.hidden = true; try { localStorage.setItem('install-ferme', '1'); } catch (e) {} });
      card.querySelector('[data-install-btn]').addEventListener('click', function () {
        if (!deferred) return;
        deferred.prompt();
        deferred.userChoice.then(function () { deferred = null; cards.forEach(function (c) { c.hidden = true; }); });
      });
    });
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      deferred = e;
      cards.forEach(function (card) { show(card, 'Ajoutez Mes enveloppes à l\'écran d\'accueil : elle s\'ouvrira comme une vraie application.', true); });
    });
    window.addEventListener('appinstalled', function () { cards.forEach(function (c) { c.hidden = true; }); });
  }

  // Service worker (PWA) : une nouvelle version déployée prend la main tout de suite.
  var swReg = null;
  if ('serviceWorker' in navigator) {
    var hadController = !!navigator.serviceWorker.controller;
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('sw.js', { updateViaCache: 'none' }).then(function (r) { swReg = r; }).catch(function () {});
    });
    navigator.serviceWorker.addEventListener('controllerchange', function () {
      if (hadController) refresh();
      hadController = true;
    });
  }

  // Mise à jour en temps réel : l'écran se rafraîchit seul quand une donnée change
  // (ici ou sur un autre appareil) ou quand une nouvelle version est mise en ligne.
  var body = document.body, rev = body.dataset.rev, ver = body.dataset.ver;
  var editing = false, pending = false, busy = false, timer = null;
  document.addEventListener('input', function (e) { if (e.target.closest('form')) editing = true; });
  document.addEventListener('submit', function () { editing = false; pending = false; });
  function hiddenSheetOpen() { return !!document.querySelector('.sheet:not([hidden])'); }
  function canReload() {
    var a = document.activeElement;
    var typing = a && (a.tagName === 'INPUT' || a.tagName === 'TEXTAREA' || a.tagName === 'SELECT');
    return !editing && !typing && !hiddenSheetOpen();
  }
  function banner() {
    if (document.getElementById('maj-banner')) return;
    var b = document.createElement('button');
    b.id = 'maj-banner'; b.type = 'button'; b.className = 'maj-banner';
    b.textContent = '↻ Nouvelles données · Actualiser';
    b.addEventListener('click', function () { editing = false; refresh(); });
    document.body.appendChild(b);
  }
  function refresh() {
    try { sessionStorage.setItem('maj-scroll', String(window.scrollY)); } catch (e) {}
    location.reload();
  }
  try {
    var y = sessionStorage.getItem('maj-scroll');
    if (y !== null) { sessionStorage.removeItem('maj-scroll'); window.scrollTo(0, parseInt(y, 10) || 0); }
  } catch (e) {}
  function changed() {
    pending = true;
    if (canReload()) refresh(); else banner();
  }
  function check() {
    if (busy || document.hidden || rev === undefined || !navigator.onLine) return;
    busy = true;
    fetch('?p=etat', { cache: 'no-store', credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok && (r.headers.get('content-type') || '').indexOf('json') >= 0 ? r.json() : null; })
      .then(function (d) {
        if (!d) return;
        if (d.ver !== ver && swReg) swReg.update().catch(function () {});
        if (String(d.rev) !== String(rev) || d.ver !== ver) changed();
      })
      .catch(function () {})
      .then(function () { busy = false; });
  }
  function schedule() {
    clearInterval(timer);
    if (rev !== undefined) timer = setInterval(check, 15000);
  }
  if (rev !== undefined) {
    schedule();
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { check(); schedule(); } });
    window.addEventListener('focus', check);
    window.addEventListener('online', check);
    // Retour arrière : le navigateur peut réafficher une ancienne copie de la page, on la recharge.
    window.addEventListener('pageshow', function (e) { if (e.persisted) refresh(); });
    document.addEventListener('focusout', function () { setTimeout(function () { if (pending && canReload()) refresh(); }, 300); });
  }
})();
