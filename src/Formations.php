<?php
declare(strict_types=1);

/**
 * Formatie-definities: voor elke formatie een lijst van slots (positie + coördinaten
 * op het veld, gebruikt om de opstelling te tekenen). x/y zijn percentages: x=0 is links,
 * y=5 is bij het doel van de tegenstander, y=92 is bij je eigen doel.
 */
final class Formations
{
    public static function all(): array
    {
        return [
            '4-3-3' => [
                ['position' => 'GK', 'x' => 50, 'y' => 92],
                ['position' => 'LB', 'x' => 18, 'y' => 74],
                ['position' => 'CB', 'x' => 35, 'y' => 78],
                ['position' => 'CB', 'x' => 65, 'y' => 78],
                ['position' => 'RB', 'x' => 82, 'y' => 74],
                ['position' => 'CDM', 'x' => 50, 'y' => 58],
                ['position' => 'CM', 'x' => 32, 'y' => 46],
                ['position' => 'CM', 'x' => 68, 'y' => 46],
                ['position' => 'LW', 'x' => 18, 'y' => 16],
                ['position' => 'ST', 'x' => 50, 'y' => 8],
                ['position' => 'RW', 'x' => 82, 'y' => 16],
            ],
            '4-2-3-1' => [
                ['position' => 'GK', 'x' => 50, 'y' => 92],
                ['position' => 'LB', 'x' => 18, 'y' => 74],
                ['position' => 'CB', 'x' => 35, 'y' => 78],
                ['position' => 'CB', 'x' => 65, 'y' => 78],
                ['position' => 'RB', 'x' => 82, 'y' => 74],
                ['position' => 'CDM', 'x' => 38, 'y' => 58],
                ['position' => 'CDM', 'x' => 62, 'y' => 58],
                ['position' => 'LW', 'x' => 18, 'y' => 26],
                ['position' => 'CAM', 'x' => 50, 'y' => 34],
                ['position' => 'RW', 'x' => 82, 'y' => 26],
                ['position' => 'ST', 'x' => 50, 'y' => 8],
            ],
            '4-4-2' => [
                ['position' => 'GK', 'x' => 50, 'y' => 92],
                ['position' => 'LB', 'x' => 18, 'y' => 74],
                ['position' => 'CB', 'x' => 35, 'y' => 78],
                ['position' => 'CB', 'x' => 65, 'y' => 78],
                ['position' => 'RB', 'x' => 82, 'y' => 74],
                ['position' => 'LM', 'x' => 18, 'y' => 46],
                ['position' => 'CM', 'x' => 40, 'y' => 50],
                ['position' => 'CM', 'x' => 60, 'y' => 50],
                ['position' => 'RM', 'x' => 82, 'y' => 46],
                ['position' => 'ST', 'x' => 40, 'y' => 10],
                ['position' => 'ST', 'x' => 60, 'y' => 10],
            ],
            '4-4-2 Diamond' => [
                ['position' => 'GK', 'x' => 50, 'y' => 92],
                ['position' => 'LB', 'x' => 18, 'y' => 74],
                ['position' => 'CB', 'x' => 35, 'y' => 78],
                ['position' => 'CB', 'x' => 65, 'y' => 78],
                ['position' => 'RB', 'x' => 82, 'y' => 74],
                ['position' => 'CDM', 'x' => 50, 'y' => 62],
                ['position' => 'LM', 'x' => 22, 'y' => 46],
                ['position' => 'RM', 'x' => 78, 'y' => 46],
                ['position' => 'CAM', 'x' => 50, 'y' => 30],
                ['position' => 'ST', 'x' => 40, 'y' => 10],
                ['position' => 'ST', 'x' => 60, 'y' => 10],
            ],
            '4-1-2-1-2' => [
                ['position' => 'GK', 'x' => 50, 'y' => 92],
                ['position' => 'LB', 'x' => 18, 'y' => 74],
                ['position' => 'CB', 'x' => 35, 'y' => 78],
                ['position' => 'CB', 'x' => 65, 'y' => 78],
                ['position' => 'RB', 'x' => 82, 'y' => 74],
                ['position' => 'CDM', 'x' => 50, 'y' => 64],
                ['position' => 'CM', 'x' => 30, 'y' => 48],
                ['position' => 'CM', 'x' => 70, 'y' => 48],
                ['position' => 'CAM', 'x' => 50, 'y' => 30],
                ['position' => 'ST', 'x' => 40, 'y' => 10],
                ['position' => 'ST', 'x' => 60, 'y' => 10],
            ],
            '3-5-2' => [
                ['position' => 'GK', 'x' => 50, 'y' => 92],
                ['position' => 'CB', 'x' => 30, 'y' => 78],
                ['position' => 'CB', 'x' => 50, 'y' => 80],
                ['position' => 'CB', 'x' => 70, 'y' => 78],
                ['position' => 'LWB', 'x' => 10, 'y' => 54],
                ['position' => 'CM', 'x' => 33, 'y' => 50],
                ['position' => 'CDM', 'x' => 50, 'y' => 58],
                ['position' => 'CM', 'x' => 67, 'y' => 50],
                ['position' => 'RWB', 'x' => 90, 'y' => 54],
                ['position' => 'ST', 'x' => 40, 'y' => 10],
                ['position' => 'ST', 'x' => 60, 'y' => 10],
            ],
            '3-4-3' => [
                ['position' => 'GK', 'x' => 50, 'y' => 92],
                ['position' => 'CB', 'x' => 30, 'y' => 78],
                ['position' => 'CB', 'x' => 50, 'y' => 80],
                ['position' => 'CB', 'x' => 70, 'y' => 78],
                ['position' => 'LM', 'x' => 14, 'y' => 50],
                ['position' => 'CM', 'x' => 38, 'y' => 52],
                ['position' => 'CM', 'x' => 62, 'y' => 52],
                ['position' => 'RM', 'x' => 86, 'y' => 50],
                ['position' => 'LW', 'x' => 18, 'y' => 14],
                ['position' => 'ST', 'x' => 50, 'y' => 8],
                ['position' => 'RW', 'x' => 82, 'y' => 14],
            ],
            '5-3-2' => [
                ['position' => 'GK', 'x' => 50, 'y' => 92],
                ['position' => 'LWB', 'x' => 10, 'y' => 68],
                ['position' => 'CB', 'x' => 30, 'y' => 80],
                ['position' => 'CB', 'x' => 50, 'y' => 82],
                ['position' => 'CB', 'x' => 70, 'y' => 80],
                ['position' => 'RWB', 'x' => 90, 'y' => 68],
                ['position' => 'CM', 'x' => 32, 'y' => 50],
                ['position' => 'CDM', 'x' => 50, 'y' => 56],
                ['position' => 'CM', 'x' => 68, 'y' => 50],
                ['position' => 'ST', 'x' => 40, 'y' => 10],
                ['position' => 'ST', 'x' => 60, 'y' => 10],
            ],
        ];
    }

    public static function slotsFor(string $formationName): ?array
    {
        return self::all()[$formationName] ?? null;
    }
}
