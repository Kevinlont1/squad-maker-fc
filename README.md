# Squad Maker FC

Webapp voor EA Sports FC Ultimate Team: scan je club rechtstreeks uit de EA
webapp (of voer spelers zelf in), plan evolutions, en laat een algoritme
berekenen wat de sterkst mogelijke opstelling is, over alle standaardformaties
heen. Optioneel geeft Claude er in gewone taal een tactische toelichting bij.

## Hoe de berekening werkt

- Elke speler heeft 6 hoofdstats (Pace, Shooting, Passing, Dribbling, Defending,
  Physical) plus optioneel een keeper-rating.
- Elke positie heeft eigen gewichten voor die 6 stats (zie `src/PositionCompatibility.php`),
  bijvoorbeeld CM leunt zwaar op Passing/Physical, RM op Pace/Dribbling. Zo kan
  het algoritme onderscheid maken tussen twee spelers die allebei op CM/RM
  kunnen spelen, en de een op de positie zetten waar zijn stats het best passen.
- Voor elke formatie (4-3-3, 4-2-3-1, 4-4-2, ...) lost een
  [Hongaars algoritme](https://nl.wikipedia.org/wiki/Toewijzingsprobleem)
  (`src/Optimizer.php`) het toewijzingsprobleem exact op: welke combinatie van
  spelers-op-posities geeft de hoogste totaalscore, gegeven alle 11 plekken
  tegelijk (niet zomaar de beste speler per positie los).
- "Automatisch" rekent alle formaties door en kiest de formatie met de hoogste
  totaalscore.
- Spelers buiten hun aangevinkte posities kunnen ook worden ingezet (met een
  strafpunt op basis van hoe ver de positie afligt), zodat de opstelling altijd
  compleet is, met een waarschuwing als dat nodig was.

## Setup

Vereist: PHP 8.1+ met `pdo_mysql`, een MySQL/MariaDB-server (bv. via XAMPP),
en voor het scannen van je club: Node.js 18+ en Google Chrome.

1. **Database aanmaken**
   ```
   mysql -u root -e "CREATE DATABASE squad_maker_fc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   ```
   De tabellen maakt de app zelf aan bij de eerste keer openen, en latere
   wijzigingen (`database/migrations/`) voert hij ook automatisch uit. Je
   bestaande spelers blijven daarbij staan.

2. **Configuratie** (optioneel)
   ```
   cp .env.example .env
   ```
   Zonder `.env` gebruikt de app de XAMPP-standaard (`root` zonder wachtwoord
   op `127.0.0.1:3306`). Vul `ANTHROPIC_API_KEY` in voor de AI-toelichting.

3. **Scanner installeren** (eenmalig, voor "Club scannen")
   ```
   cd scanner
   npm install
   ```

4. **Starten**

   Via XAMPP/Apache: laat een alias of vhost naar de `public/` map van dit
   project wijzen (niet naar de root, want daar staan `.env` en `src/`), bv.
   ```
   Alias /squad-maker-fc "C:/Github/squad-maker-fc/public"
   ```
   Of met de ingebouwde PHP-server: `php -S localhost:8000 -t public`

## Gebruik

1. **Club scannen.** Klik op de pagina **Club scannen** op *Open EA webapp*.
   Er opent een apart Chrome-venster; log daar in (alleen de eerste keer) en
   wacht tot je op het Home-scherm bent. Klik dan op *Scan mijn club*: één scan
   (ongeveer 15 seconden) haalt je spelers, evolutions, squads en objectives op.
   Je ziet wat er nieuw is, wat er veranderd is (bv. OVR 84 → 86 na een
   evo-level) en wie er niet meer in je club zit. Pas na *Importeren* wordt het
   opgeslagen. Herhaal dit wanneer je wilt; "altijd in de basis", notities en
   geplande evolutions blijven staan.
   - **Squads**: je opgeslagen EA-squads op het veld (met chemistry per
     speler), naast de beste opstelling die de optimizer in dezelfde formatie
     met jouw club maakt: wie erin, wie eruit en wie op een andere plek.
   - **Objectives**: alle groepen (Foundations, Milestones, Mastery, Seasonal,
     Campaigns, FC Pro en de FC Hub met dailies/weeklies) met voortgang per
     taak, wat klaar is om te claimen en het huidige seizoen.
2. Of voeg spelers zelf toe via **+ Nieuwe speler**: naam, rating, de 6
   hoofdstats en de posities van de kaart.
3. **Evolutions uit EA.** Na een scan en import zie je op **Evolutions**:
   welke evo's *live* lopen (speler, level en opdrachten), welke *beschikbaar*
   zijn (eisen, beloningen per level, einddatum) met per evo de spelers uit je
   club die eraan voldoen volgens EA's eigen eisencontrole, en welke spelers
   *al geëvolueerd* zijn met wat er veranderde. Op het formulier van een speler
   staat in welke evo's hij nog kan. EA geeft niet door wélke evo een speler al
   gehad heeft, alleen dát hij geëvolueerd is.
4. **Evolutions plannen.** Maak onder **Evolutions** eigen evo's aan (boosts per
   stat en eventuele extra posities) en vink bij een speler aan welke evo's
   je erop zet. De app telt de boosts op bij de kaart (max 99); het overzicht,
   de opstelling en de AI-toelichting rekenen met het resultaat. In paars zie je
   wat er door een evo bij is gekomen. Evo's die in EA al voltooid zijn zitten
   na een scan al in de kaart (badge *EA-evo*).
5. Ga naar **Opstelling berekenen**, kies een formatie of laat het algoritme
   automatisch de beste formatie kiezen.
6. Vink "Vraag ook AI-toelichting" aan voor een korte analyse in gewone taal
   (vereist `ANTHROPIC_API_KEY`).

## Hoe het scannen werkt

De scanner (`scanner/`) verbindt via het Chrome DevTools-protocol met het
Chrome-venster waarin je bij EA bent ingelogd, en vraagt alles op via de eigen
services van de webapp (club, academy, squads, objectives): dezelfde verzoeken
als wanneer je die schermen zelf opent. Er wordt niet op knoppen geklikt en
geen schermtekst gelezen, dus wijzigingen aan EA's layout doen er niet toe.
Vóór elke scan leegt de scanner de caches van de webapp (met de functies die
de webapp daar zelf voor heeft), zodat je altijd de actuele stand krijgt. Als
één onderdeel mislukt, gaan de andere door en blijft dat onderdeel in de app
zoals het was.

- De stats komen uit het item-model van de webapp (`getAttributes()`), niet uit
  de ruwe netwerk-JSON: die bevat bij geëvolueerde kaarten nog de oude stats.
- Kaarten worden herkend aan hun EA-kaart-ID, niet aan hun naam.
- De scan wordt eerst naar `storage/club-scan.json` geschreven; de app laat je
  dat controleren voordat er iets in de database verandert.
- Alleen lezen: de scanner koopt, verkoopt of verplaatst niets.

Scannen kan ook vanaf de command line: `cd scanner && npm run open`, inloggen,
en dan `npm run scan`.

## Tests

```
php tests/run.php          # importplan, EA-evolutions, squad-vergelijking
cd scanner && npm test     # vertaling van EA-data: spelers, evolutions, squads, objectives
```

## Projectstructuur

```
config/     configuratie (.env inlezen)
database/   schema.sql (basis) + migrations/ (automatisch uitgevoerd)
src/        domeinlogica (PlayerRepository, EvolutionRepository, EaEvolutionRepository, EaDataRepository,
            SquadAnalysis, ClubImport, Migrator,
            ScannerRunner, PositionCompatibility, Formations, Optimizer, AiAdvisor)
public/     webroot: pagina's + assets
scanner/    Node-scanner die je club uit de EA webapp leest
storage/    laatste club-scan (niet in git)
tests/      PHP-tests
```
