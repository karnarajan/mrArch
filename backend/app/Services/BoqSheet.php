<?php

namespace App\Services;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Turns spreadsheet rows (from Excel or CSV) into BOQ items. */
class BoqSheet
{
    private const FIELDS = [
        // field => [exact names, names it may start with or contain]
        'item_no' => [['slno', 'sno', 'sl', 'no', 'itemno', 'item', 'srno', 'code', 'ref', 'refno'], ['slno', 'itemno', 'srno']],
        'description' => [['description', 'desc', 'particulars', 'work', 'itemdescription', 'descriptionofitem'], ['description', 'particular', 'nameofwork', 'detailsofwork']],
        'unit' => [['unit', 'units', 'uom'], ['unit', 'uom']],
        'quantity' => [['quantity', 'qty', 'quantities', 'qnty'], ['quantit', 'qty']],
        'rate' => [['rate', 'unitrate', 'price', 'unitprice'], ['rate', 'price']],
        'section' => [['section', 'group', 'head', 'category', 'trade', 'subhead'], ['section', 'category']],
    ];

    /**
     * Picks the first sheet whose heading row can be found.
     *
     * @param  array<string, list<list<string>>>  $sheets
     * @return array{0: list<array>, 1: string}
     */
    public static function pick(array $sheets): array
    {
        $lastError = null;
        foreach ($sheets as $name => $rows) {
            try {
                $items = self::items($rows);
                if ($items) {
                    return [$items, (string) $name];
                }
            } catch (ValidationException $e) {
                $lastError = $e;
            }
        }
        throw $lastError ?? ValidationException::withMessages([
            'file' => 'No BOQ rows found. The sheet needs a heading row with Description, Unit and Quantity columns.',
        ]);
    }

    /** @param list<list<string>> $rows */
    public static function items(array $rows): array
    {
        [$headerAt, $col] = self::findHeader($rows);
        if ($headerAt === null) {
            return [];
        }
        $num = function ($v) {
            $v = trim((string) $v);
            if ($v === '' || ! preg_match('/[0-9]/', $v)) {
                return null;
            }

            return (float) preg_replace('/[^0-9.\-]/', '', $v);
        };
        $get = fn ($row, $field) => isset($col[$field]) ? trim((string) ($row[$col[$field]] ?? '')) : '';

        $items = [];
        $section = null;
        foreach (array_slice($rows, $headerAt + 1, null, true) as $i => $row) {
            $desc = preg_replace('/\s+/', ' ', $get($row, 'description'));
            if ($desc === '') {
                continue;
            }
            if (preg_match('/^(sub[\s-]*total|total|grand\s*total|carried|brought|c\/o|b\/f|abstract)\b/i', $desc)) {
                continue;
            }
            $unit = $get($row, 'unit');
            $qty = $num($get($row, 'quantity'));
            if ($unit === '' && $qty === null) {
                // A heading such as "B. CONCRETE WORKS" starts a new section.
                $heading = trim(preg_replace('/^([A-Z]|[IVX]+|\d+)[.)\-:\s]+/', '', $desc), " :-");
                $section = Str::limit(mb_strtoupper($heading) === $heading ? Str::title(mb_strtolower($heading)) : $heading, 150, '');
                continue;
            }
            if ($unit === '') {
                throw ValidationException::withMessages(['file' => 'Row '.($i + 1).' has a quantity but no unit: "'.Str::limit($desc, 60).'"']);
            }
            $items[] = [
                'item_no' => Str::limit($get($row, 'item_no'), 40, '') ?: null,
                'section' => $get($row, 'section') !== '' ? Str::limit($get($row, 'section'), 150, '') : $section,
                'description' => Str::limit($desc, 5000, ''),
                'unit' => Str::limit(self::cleanUnit($unit), 20, ''),
                'quantity' => $qty ?? 0,
                'rate' => $num($get($row, 'rate')) ?? 0,
            ];
        }

        return $items;
    }

    /** Looks for the heading row in the first 40 rows. */
    private static function findHeader(array $rows): array
    {
        foreach (array_slice($rows, 0, 40, true) as $i => $row) {
            $norm = array_map(fn ($h) => preg_replace('/[^a-z]/', '', strtolower((string) $h)), $row);
            $col = [];
            foreach (['unit', 'quantity', 'rate', 'description', 'section', 'item_no'] as $field) {
                $best = null;
                $bestScore = 0;
                foreach ($norm as $idx => $h) {
                    if ($h === '' || in_array($idx, $col, true)) {
                        continue;
                    }
                    if ($field === 'unit' && str_contains($h, 'rate')) {
                        continue;
                    }
                    if ($field === 'quantity' && str_contains($h, 'amount')) {
                        continue;
                    }
                    [$exact, $partial] = self::FIELDS[$field];
                    $score = in_array($h, $exact, true) ? 3 : 0;
                    foreach ($partial as $p) {
                        if ($score < 2 && str_starts_with($h, $p)) {
                            $score = 2;
                        } elseif ($score < 1 && str_contains($h, $p)) {
                            $score = 1;
                        }
                    }
                    if ($score > $bestScore) {
                        [$best, $bestScore] = [$idx, $score];
                    }
                }
                if ($best !== null) {
                    $col[$field] = $best;
                }
            }
            if (isset($col['description'], $col['unit'], $col['quantity'])) {
                return [$i, $col];
            }
        }

        return [null, []];
    }

    private static function cleanUnit(string $u): string
    {
        $k = strtolower(preg_replace('/[^a-z0-9]/i', '', $u));

        return match ($k) {
            'cum', 'cumt', 'm3', 'cubm', 'cubicmetre', 'cubicmeter', 'cbm' => 'cum',
            'sqm', 'm2', 'sqmt', 'squaremetre', 'squaremeter' => 'sqm',
            'rmt', 'rm', 'm', 'mtr', 'metre', 'meter', 'lm' => 'rmt',
            'kg', 'kgs', 'kilogram' => 'kg',
            'mt', 't', 'tonne', 'tonnes', 'ton', 'tons', 'qtl' => $k === 'qtl' ? 'qtl' : 'MT',
            'no', 'nos', 'number', 'numbers', 'each', 'ea' => 'nos',
            'ls', 'lumpsum', 'lump' => 'ls',
            'cft', 'cuft' => 'cft',
            'sft', 'sqft' => 'sqft',
            'rft' => 'rft',
            default => trim($u),
        };
    }
}
