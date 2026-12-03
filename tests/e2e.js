const { chromium } = require('playwright');
const fs = require('fs');
const B = 'http://127.0.0.1:8099/';
const lastCode = () => { const m = [...fs.readFileSync('storage/logs/mail.log', 'utf8').matchAll(/Sujet: (\d{6}) est votre code/g)]; return m[m.length - 1][1]; };
const shots = process.env.SHOTS || 'tests/tmp/shots';
fs.mkdirSync(shots, { recursive: true });
(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 1, acceptDownloads: true });
  const page = await ctx.newPage();
  page.on('dialog', d => d.accept());
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  const check = async (label) => { const t = await page.content(); if (/(Warning|Fatal error|Notice|Deprecated|Uncaught)/.test(t)) { console.log('PHP ERROR on', label, t.match(/<b>(Warning|Fatal error|Notice|Deprecated)[\s\S]{0,300}/)?.[0]); } };
  const shot = async n => { await check(n); await page.screenshot({ path: `${shots}/${n}.png`, fullPage: true }); };

  await page.goto(B); await shot('01-connexion');
  await page.click('text=Créer mon espace');
  await page.fill('input[name=name]', 'Benjamin Test');
  await page.fill('input[name=email]', 'test@example.com');
  await page.fill('input[name=password]', 'motdepasse123');
  await page.click('button:has-text("Continuer")');
  await page.fill('input[name=code]', lastCode());
  await page.click('button:has-text("Valider")');
  await shot('02-activites-vide');
  // Comptes
  await page.goto(B + '?p=comptes');
  await page.fill('input[name=name]', 'M-Pesa'); await page.selectOption('select[name=type]', 'mobile_money'); await page.click('button:has-text("Ajouter")');
  await page.fill('input[name=name]', 'Banque USD'); await page.selectOption('select[name=type]', 'banque'); await page.selectOption('select[name=currency]', 'USD'); await page.click('button:has-text("Ajouter")');
  // Activité avec connecteur
  await page.goto(B + '?p=activites&nouveau=1');
  await page.fill('input[name=name]', 'Suivi Motos');
  await page.fill('input[name=connector_url]', 'http://127.0.0.1:8098/');
  await page.fill('input[name=connector_key]', 'secret-test');
  await page.fill('input[name=connector_since]', '2026-11-01');
  await page.check('input[name=connector_skip_sundays]');
  await page.click('button:has-text("Enregistrer")');
  await page.goto(B + '?p=activites&nouveau=1');
  await page.fill('input[name=name]', 'Coopérative Kasai');
  await page.click('button:has-text("Enregistrer")');
  await shot('03-activites');
  // Import
  await page.click('text=Suivi Motos');
  await page.click('button:has-text("Importer maintenant")');
  console.log('import1:', await page.textContent('.flash'));
  fs.writeFileSync('tests/tmp/variant', 'b');
  await page.click('button:has-text("Importer maintenant")');
  console.log('import2:', await page.textContent('.flash'));
  await shot('04-connecteur');
  // Entrée manuelle
  await page.goto(B + '?p=entree');
  await page.fill('input[name=amount]', '500000');
  await page.selectOption('select[name=activity_id]', { label: 'Coopérative Kasai' });
  await page.fill('input[name=note]', 'Paiement marché');
  await shot('05-entree');
  await page.click('button:has-text("Enregistrer et répartir")');
  // Entrée USD
  await page.goto(B + '?p=entree');
  await page.fill('input[name=amount]', '200');
  await page.selectOption('select[name=activity_id]', { label: 'Coopérative Kasai' });
  await page.selectOption('select[name=currency]', 'USD');
  await page.click('button:has-text("Enregistrer et répartir")');
  // Dépense rémunération
  await page.goto(B + '?p=depense');
  await page.fill('input[name=amount]', '100000');
  await page.click('label:has-text("Rémunération")');
  await page.selectOption('select[name=activity_id]', { label: 'Suivi Motos' });
  await page.selectOption('select[name=category_id]', { label: 'Salaire personnel' });
  await page.selectOption('select[name=beneficiary_id]', { index: 1 });
  await shot('06-depense');
  await page.click('button:has-text("Enregistrer")');
  // Dépense fonctionnement > part (dépassement)
  await page.goto(B + '?p=depense');
  await page.fill('input[name=amount]', '200000');
  await page.selectOption('select[name=activity_id]', { label: 'Coopérative Kasai' });
  await page.fill('input[name=new_category]', 'Pneus');
  await page.setInputFiles('input[name=receipt]', 'assets/icons/icon-192.png');
  await page.click('button:has-text("Enregistrer")');
  // Retrait bénéfice
  await page.goto(B + '?p=depense&retrait=1');
  await page.fill('input[name=amount]', '5000');
  await page.selectOption('select[name=activity_id]', { label: 'Suivi Motos' });
  await page.fill('textarea[name=reason]', 'Urgence médicale');
  await page.click('button:has-text("Enregistrer")');
  // Transfert
  await page.goto(B + '?p=transfert');
  await page.fill('input[name=amount]', '10000');
  await page.selectOption('select[name=from_activity_id]', { label: 'Coopérative Kasai' });
  await page.selectOption('select[name=to_activity_id]', { label: 'Coopérative Kasai' });
  await page.selectOption('select[name=from_envelope]', 'remuneration');
  await page.selectOption('select[name=to_envelope]', 'fonctionnement');
  await page.fill('textarea[name=reason]', 'Couvrir les pneus');
  await page.click('button:has-text("Transférer")');
  // Taux
  await page.goto(B + '?p=reglages');
  await page.fill('input[name=usd_rate]', '2850');
  await page.click('button:has-text("Enregistrer le taux")');
  await page.fill('input[name=report_email]', 'rapport@example.com');
  await page.click('button:has-text("envoyer un essai")');
  console.log('rapport:', await page.textContent('.flash'));
  // pourcentages invalides puis valides
  await page.fill('input[name=pct_benefice]', '15');
  await page.click('button:has-text("Enregistrer les pourcentages")');
  console.log('pct invalide:', await page.textContent('.flash'));
  await page.fill('input[name=pct_benefice]', '15'); await page.fill('input[name=pct_remuneration]', '45');
  await page.fill('input[name=valid_from]', '2026-12-02');
  await page.click('button:has-text("Enregistrer les pourcentages")');
  console.log('pct:', await page.textContent('.flash'));
  await shot('07-reglages');
  // Dashboard
  await page.goto(B + '?p=accueil'); await shot('08-accueil');
  await page.goto(B + '?p=accueil&vue=FC_tout'); await shot('09-accueil-conv');
  // Correction
  await page.goto(B + '?p=operations'); await shot('10-operations');
  await page.locator('a.op').first().click();
  await page.fill('input[name=amount]', '510000');
  await page.fill('textarea[name=reason]', 'Erreur de saisie');
  await page.click('button:has-text("Enregistrer la correction")');
  await shot('11-operation');
  await page.goto(B + '?p=journal'); await shot('12-journal');
  await page.goto(B + '?p=rapports&periode=tout'); await shot('13-rapports');
  await page.goto(B + '?p=alertes'); await shot('14-alertes');
  await page.goto(B + '?p=comptes'); await shot('15-comptes');
  for (const fmt of ['xlsx', 'pdf']) {
    const [dl] = await Promise.all([page.waitForEvent('download'), page.evaluate(u => { location.href = u; }, B + '?p=export&periode=tout&format=' + fmt)]);
    const p = `${shots}/export.${fmt}`; await dl.saveAs(p); console.log('export', fmt, fs.statSync(p).size);
  }
  // Second user isolation
  const ctx2 = await browser.newContext(); const p2 = await ctx2.newPage();
  await p2.goto(B + '?p=inscription'); await p2.fill('input[name=name]', 'Autre'); await p2.fill('input[name=email]', 'autre@example.com'); await p2.fill('input[name=password]', 'motdepasse456');
  await p2.click('button:has-text("Continuer")'); await p2.fill('input[name=code]', lastCode()); await p2.click('button:has-text("Valider")');
  await p2.goto(B + '?p=operation&t=entree&id=1'); console.log('isolation url:', p2.url());
  await p2.goto(B + '?p=accueil'); console.log('user2 sees Suivi Motos:', (await p2.content()).includes('Suivi Motos'));
  // Login with code
  await ctx.clearCookies();
  await page.goto(B); await page.fill('input[name=email]', 'test@example.com'); await page.fill('input[name=password]', 'motdepasse123');
  await page.click('button:has-text("Recevoir mon code")'); await page.fill('input[name=code]', '000000'); await page.click('button:has-text("Valider")');
  console.log('bad code:', await page.textContent('.flash'));
  await page.fill('input[name=code]', lastCode()); await page.check('input[name=trust]'); await page.click('button:has-text("Valider")');
  console.log('after login:', page.url());
  console.log('JS errors:', errors);
  await browser.close();
})().catch(e => { console.error(e); process.exit(1); });
