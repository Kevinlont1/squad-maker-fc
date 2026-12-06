# Squad Maker FC

Webapp voor EA Sports FC: voer je spelers in (met alle posities die ze kunnen
spelen, inclusief extra posities via evolutions), en laat een algoritme
berekenen wat de sterkst mogelijke opstelling is — over alle standaardformaties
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
  compleet is — met een waarschuwing als dat nodig was.

## Setup

Vereist: PHP 8.1+ met `pdo_mysql`, en een MySQL/MariaDB-server (bv. via XAMPP).

1. **Database aanmaken**
   ```
   mysql -u root -e "CREATE DATABASE squad_maker_fc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root squad_maker_fc < database/schema.sql
   ```

   Heb je de database al van een eerdere versie? Importeer `schema.sql` dan
   gewoon opnieuw: nieuwe tabellen (zoals die voor evolutions) worden
   toegevoegd en je bestaande spelers blijven staan.

2. **Configuratie**
   ```
   cp .env.example .env
   ```
   Pas `DB_USER`/`DB_PASS`/`DB_HOST` aan indien nodig (standaard: XAMPP-default
   `root` zonder wachtwoord op `127.0.0.1:3306`).

   Optioneel: vul `ANTHROPIC_API_KEY` in als je de AI-toelichting bij de
   opstelling wilt gebruiken. Zonder key werkt de opstelling-berekening zelf
   gewoon, alleen de toelichting blijft dan leeg.

3. **Starten**

   Met de ingebouwde PHP-server (snelste optie om lokaal te testen):
   ```
   php -S localhost:8000 -t public
   ```
   Open daarna http://localhost:8000

   Of via XAMPP/Apache: zet een symlink of vhost naar de `public/` map van dit
   project (niet naar de root, want daar staan `.env` en `src/` die niet
   publiek toegankelijk hoeven te zijn).

## Gebruik

1. Voeg spelers toe via **+ Nieuwe speler**: naam, rating, de 6 hoofdstats en
   de posities van de **basiskaart** (zonder evolutions).
2. Maak onder **Evolutions** de evo's aan die je gebruikt: per evo de boosts
   (OVR, PAC, SHO, PAS, DRI, DEF, PHY, GK) en eventuele extra posities. Vink
   daarna bij een speler aan welke evo's erop staan. De app telt de boosts op
   bij de basiskaart (max 99) en voegt de extra posities toe. Het overzicht, de
   opstelling en de AI-toelichting rekenen met die stats; in paars zie je wat
   er door een evo bij is gekomen.
3. Ga naar **Opstelling berekenen**, kies een formatie of laat het algoritme
   automatisch de beste formatie kiezen, en bekijk de opstelling op het veld
   plus wie er op de bank staat.
4. Vink "Vraag ook AI-toelichting" aan voor een korte analyse in gewone taal
   (vereist `ANTHROPIC_API_KEY`).

## Projectstructuur

```
config/     configuratie (.env inlezen)
database/   schema.sql
src/        domeinlogica (Database, PlayerRepository, EvolutionRepository, PositionCompatibility, Formations, Optimizer, AiAdvisor)
public/     webroot: pagina's + assets
```
