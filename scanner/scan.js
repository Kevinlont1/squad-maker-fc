// "npm run scan": leest in één keer je club, evolutions, squads en objectives uit de EA webapp (in het Chrome-venster van
// "npm run open") en schrijft hem naar storage/club-scan.json. Squad Maker FC
// laat je daarna op de pagina "Club" zien wat er verandert voordat je importeert.
//
// Alleen lezen: dit script koopt, verkoopt of verplaatst niets.

const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright-core');

const config = require('./config.json');
const { extractClub } = require('./lib/extract-club');
const { mapClub } = require('./lib/map-player');
const { extractEvolutions } = require('./lib/extract-evolutions');
const { mapEvolutions } = require('./lib/map-evolutions');
const { extractSquads } = require('./lib/extract-squads');
const { mapSquads } = require('./lib/map-squads');
const { extractObjectives } = require('./lib/extract-objectives');
const { mapObjectives } = require('./lib/map-objectives');

const OUTPUT = path.resolve(__dirname, config.output || '../storage/club-scan.json');
const EXIT = { NO_CHROME: 2, NO_TAB: 3, NOT_READY: 4, FAILED: 5 };

class ScanError extends Error {
  constructor(code, message) {
    super(message);
    this.code = code;
  }
}

function log(message) {
  // Eén regel per stap, zodat de app de voortgang kan tonen.
  console.log(message);
}

async function findEaPage(browser) {
  const pages = browser.contexts().flatMap((context) => context.pages());
  return pages.find((page) => page.url().includes('/ultimate-team/web-app')) || null;
}

async function waitForWebapp(page, timeoutMs) {
  const deadline = Date.now() + timeoutMs;
  while (Date.now() < deadline) {
    const ready = await page.evaluate(() => typeof services !== 'undefined' && !!services.Club
      && typeof UTSearchCriteriaDTO !== 'undefined').catch(() => false);
    if (ready) return true;
    await page.waitForTimeout(1000);
  }
  return false;
}

async function scan() {
  const port = config.chrome_debug_port || 9223;
  let browser;
  try {
    browser = await chromium.connectOverCDP(`http://127.0.0.1:${port}`, { timeout: 5000 });
  } catch {
    throw new ScanError(EXIT.NO_CHROME, `Geen Chrome gevonden op poort ${port}. Start hem eerst met: npm run open`);
  }

  try {
    const page = await findEaPage(browser);
    if (!page) {
      throw new ScanError(EXIT.NO_TAB, 'Chrome draait, maar de EA webapp staat niet open. Open de webapp in dat venster en log in.');
    }

    log('Verbonden met de EA webapp, wachten tot hij geladen is...');
    if (!(await waitForWebapp(page, 30000))) {
      throw new ScanError(EXIT.NOT_READY, 'De EA webapp is niet klaar. Ben je ingelogd en zie je het Home-scherm?');
    }

    log('Club uitlezen...');
    const result = await page.evaluate(extractClub, { pageSize: 90, delayMs: 1000 });
    if (!result.ok) {
      const reasons = {
        NOT_READY: 'De EA webapp is niet klaar. Ben je ingelogd en zie je het Home-scherm?',
        TIMEOUT: 'EA reageerde niet op tijd. Probeer het zo nog eens.',
        REQUEST_FAILED: `EA weigerde het verzoek (status ${result.status}). Log opnieuw in in de webapp en probeer het nog eens.`,
      };
      throw new ScanError(EXIT.FAILED, reasons[result.error] || `Scannen mislukt (${result.error}).`);
    }

    const { players, problems } = mapClub(result.items);
    const warnings = [];

    // De overige onderdelen zijn los van elkaar: als er één mislukt, gaat de rest gewoon door.
    async function section(label, extract, map, arg) {
      log(`${label} uitlezen...`);
      try {
        const raw = await page.evaluate(extract, arg);
        if (raw.ok) return map(raw);
        warnings.push(`${label} konden niet gelezen worden (${raw.error}${raw.status ? ` ${raw.status}` : ''}).`);
      } catch (err) {
        warnings.push(`${label} konden niet gelezen worden (${err.message.split('\n')[0]}).`);
      }
      return null;
    }

    const evolutions = await section('Evolutions', extractEvolutions, mapEvolutions);
    const squadResult = await section('Squads', extractSquads, mapSquads, { delayMs: 700 });
    const objectives = await section('Objectives', extractObjectives, mapObjectives);

    if (squadResult && squadResult.failed.length) warnings.push(`Niet alle squads konden gelezen worden: ${squadResult.failed.join(', ')}.`);
    if (objectives && objectives.warnings.length) warnings.push(`Niet alle objectives konden gelezen worden: ${objectives.warnings.join(', ')}.`);

    const scan = {
      version: 3,
      scanned_at: new Date().toISOString(),
      game_year: result.gameYear,
      complete: result.complete,
      counts: {
        players: players.length,
        loans: players.filter((p) => p.is_loan).length,
        ea_evolved: players.filter((p) => p.ea_evolved).length,
        skipped: problems.length,
        evolutions: evolutions ? evolutions.items.length : null,
        evolutions_live: evolutions ? evolutions.items.filter((e) => e.is_active).length : null,
        squads: squadResult ? squadResult.squads.length : null,
        objective_groups: objectives ? objectives.groups.length : null,
        objectives_claimable: objectives ? objectives.groups.filter((g) => g.status === 'claimable').length : null,
      },
      problems: [...problems, ...warnings],
      players,
      evolutions,
      squads: squadResult ? squadResult.squads : null,
      objectives: objectives ? { season: objectives.season, groups: objectives.groups } : null,
    };

    fs.mkdirSync(path.dirname(OUTPUT), { recursive: true });
    const tmp = `${OUTPUT}.tmp`;
    fs.writeFileSync(tmp, JSON.stringify(scan, null, 2));
    fs.renameSync(tmp, OUTPUT); // atomair: de app leest nooit een half bestand

    log(`Klaar: ${players.length} spelers (${scan.counts.loans} leenspelers, ${scan.counts.ea_evolved} met EA-evo).`);
    if (evolutions) log(`Evolutions: ${scan.counts.evolutions} beschikbaar, ${scan.counts.evolutions_live} live.`);
    if (squadResult) log(`Squads: ${scan.counts.squads}.`);
    if (objectives) log(`Objectives: ${scan.counts.objective_groups} groepen, ${scan.counts.objectives_claimable} klaar om te claimen.`);
    warnings.forEach((warning) => log(warning));
    if (!result.complete) log('Let op: niet alle pagina\'s konden gelezen worden, de scan is mogelijk onvolledig.');
    if (problems.length) log(`Overgeslagen (${problems.length}): ${problems.slice(0, 5).join('; ')}${problems.length > 5 ? ' ...' : ''}`);
    log(`Opgeslagen in ${OUTPUT}`);
  } finally {
    await browser.close(); // verbreekt alleen de verbinding, Chrome blijft open
  }
}

scan().catch((err) => {
  console.error(err.message);
  process.exitCode = err instanceof ScanError ? err.code : EXIT.FAILED;
});
