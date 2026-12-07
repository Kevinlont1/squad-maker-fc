-- Kaartsoort uit EA (rareflag + EA's eigen naam, bv. "Icon" of "Team of the Week"),
-- voor het kaartontwerp op de home-pagina. Leeg tot de volgende club-scan.
ALTER TABLE players
    ADD COLUMN card_rarity SMALLINT NULL AFTER ea_base_stats,
    ADD COLUMN card_type VARCHAR(60) NULL AFTER card_rarity;
