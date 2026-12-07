-- Manager per EA-squad (naam, land, competitie), telt mee voor chemistry.
ALTER TABLE ea_squads ADD COLUMN manager TEXT NULL AFTER captain_ea_item_id;
