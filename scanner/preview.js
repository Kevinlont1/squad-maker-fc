// "node preview.js <evo-ID> <kaart-ID>": vraagt EA's exacte resultaat op van een
// evolution voor één speler. Schrijft het resultaat als JSON naar stdout (de app
// leest dat), meldingen gaan naar stderr. Alleen lezen.

const { chromium } = require('playwright-core');
const config = require('./config.json');
const { extractPreview } = require('./lib/extract-preview');
const { mapPreview } = require('./lib/map-preview');

const EXIT = { USAGE: 1, NO_CHROME: 2, NO_TAB: 3, NOT_READY: 4, FAILED: 5 };

async function main() {
  const [slotArg, itemArg] = process.argv.slice(2);
  if (!/^\d+$/.test(slotArg || '') || !/^\d+$/.test(itemArg || '')) {
    console.error('Gebruik: node preview.js <evo-ID> <kaart-ID>');
    return EXIT.USAGE;
  }

  let browser;
  try {
    browser = await chromium.connectOverCDP(`http://127.0.0.1:${config.chrome_debug_port || 9223}`, { timeout: 5000 });
  } catch {
    console.error('Het Chrome-venster van de scanner is niet open. Klik eerst op "Open EA webapp" en log in.');
    return EXIT.NO_CHROME;
  }

  try {
    const page = browser.contexts().flatMap((c) => c.pages()).find((p) => p.url().includes('/ultimate-team/web-app'));
    if (!page) {
      console.error('Chrome draait, maar de EA webapp staat niet open.');
      return EXIT.NO_TAB;
    }
    const raw = await page.evaluate(extractPreview, [Number(slotArg), Number(itemArg)]);
    if (!raw.ok) {
      const reasons = {
        NOT_READY: 'De EA webapp is niet klaar. Ben je ingelogd en zie je het Home-scherm?',
        TIMEOUT: 'EA reageerde niet op tijd. Probeer het zo nog eens.',
        REQUEST_FAILED: `EA gaf geen resultaat (status ${raw.status}). Misschien is de evolution verlopen of past de speler er niet meer in; scan je club opnieuw.`,
      };
      console.error(reasons[raw.error] || `Preview mislukt (${raw.error}).`);
      return raw.error === 'NOT_READY' ? EXIT.NOT_READY : EXIT.FAILED;
    }
    const preview = mapPreview(raw);
    if (!preview) {
      console.error('EA gaf een onvolledig resultaat terug.');
      return EXIT.FAILED;
    }
    process.stdout.write(JSON.stringify(preview));
    return 0;
  } finally {
    await browser.close();
  }
}

main().then((code) => { process.exitCode = code; }).catch((err) => {
  console.error(err.message);
  process.exitCode = EXIT.FAILED;
});
