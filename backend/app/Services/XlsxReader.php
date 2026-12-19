<?php

namespace App\Services;

use RuntimeException;

/**
 * Reads the cell values of an .xlsx workbook without extra libraries: an .xlsx file is a zip of XML
 * files. Uses ZipArchive when the zip extension is there, otherwise PHP's built-in Phar zip reader.
 * Formula cells give the value Excel saved with them; simple arithmetic formulas without a saved
 * value (files written by some tools) are worked out here.
 */
class XlsxReader
{
    /** Tests set this to check the reader used where the zip extension is missing. */
    public static bool $withoutZipExtension = false;

    /** @var array<string,string> */
    private array $files = [];

    public function __construct(string $path)
    {
        $wanted = fn ($name) => $name === 'xl/workbook.xml' || $name === 'xl/sharedStrings.xml'
            || $name === 'xl/_rels/workbook.xml.rels' || str_starts_with($name, 'xl/worksheets/sheet');

        if (class_exists(\ZipArchive::class) && ! self::$withoutZipExtension) {
            $zip = new \ZipArchive;
            if ($zip->open($path) !== true) {
                throw new RuntimeException('This file is not a valid Excel (.xlsx) workbook.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($wanted($name)) {
                    $this->files[$name] = $zip->getFromIndex($i);
                }
            }
            $zip->close();
        } else {
            $copy = sys_get_temp_dir().'/xlsx-'.bin2hex(random_bytes(6)).'.zip';
            copy($path, $copy);
            try {
                $phar = new \PharData($copy);
                foreach (new \RecursiveIteratorIterator($phar) as $file) {
                    $name = ltrim(substr($file->getPathname(), strlen('phar://'.$copy)), '/');
                    if ($wanted($name)) {
                        $this->files[$name] = file_get_contents($file->getPathname());
                    }
                }
            } catch (\Throwable) {
                throw new RuntimeException('This file is not a valid Excel (.xlsx) workbook.');
            } finally {
                @unlink($copy);
            }
        }
        if (! isset($this->files['xl/workbook.xml'])) {
            throw new RuntimeException('This file is not a valid Excel (.xlsx) workbook.');
        }
    }

    /** @return array<string, list<list<string>>> sheet name => rows of cell text */
    public function sheets(): array
    {
        $strings = $this->sharedStrings();
        $rels = [];
        if (isset($this->files['xl/_rels/workbook.xml.rels'])) {
            $x = $this->xml($this->files['xl/_rels/workbook.xml.rels']);
            foreach ($x->Relationship as $r) {
                $rels[(string) $r['Id']] = ltrim(preg_replace('#^/?xl/#', '', (string) $r['Target']), '/');
            }
        }
        $wb = $this->xml($this->files['xl/workbook.xml']);
        $out = [];
        $n = 0;
        foreach ($wb->sheets->sheet as $sheet) {
            $n++;
            $rid = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $file = 'xl/'.($rels[$rid] ?? "worksheets/sheet$n.xml");
            if (isset($this->files[$file])) {
                $out[(string) $sheet['name']] = $this->rows($this->files[$file], $strings);
            }
        }

        return $out;
    }

    private function sharedStrings(): array
    {
        if (! isset($this->files['xl/sharedStrings.xml'])) {
            return [];
        }
        $list = [];
        foreach ($this->xml($this->files['xl/sharedStrings.xml'])->si as $si) {
            $list[] = $this->text($si);
        }

        return $list;
    }

    private function rows(string $xml, array $strings): array
    {
        $rows = [];
        foreach ($this->xml($xml)->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $col = $this->colIndex((string) $c['r']) ?? count($cells);
                $type = (string) $c['t'];
                $v = isset($c->v) && (string) $c->v !== '' ? (string) $c->v : null;
                $value = match (true) {
                    $type === 's' => $strings[(int) $v] ?? '',
                    $type === 'inlineStr' => $this->text($c->is),
                    $type === 'b' => $v === '1' ? 'TRUE' : 'FALSE',
                    $v !== null => $v,
                    isset($c->f) => $this->evaluate((string) $c->f),
                    default => '',
                };
                $cells[$col] = trim($value);
            }
            if ($cells) {
                $line = array_fill(0, max(array_keys($cells)) + 1, '');
                foreach ($cells as $i => $val) {
                    $line[$i] = $val;
                }
                $rows[] = $line;
            }
        }

        return $rows;
    }

    /** Plain arithmetic only, e.g. =12*0.6 or =(3.2+4)*2; anything else gives ''. */
    private function evaluate(string $formula): string
    {
        $f = str_replace(' ', '', ltrim($formula, '='));
        if ($f === '' || ! preg_match('#^[0-9.+\-*/()]+$#', $f)) {
            return '';
        }
        $pos = 0;
        try {
            $val = $this->expr($f, $pos);

            return $pos === strlen($f) && is_finite($val) ? (string) round($val, 6) : '';
        } catch (\Throwable) {
            return '';
        }
    }

    private function expr(string $s, int &$p): float
    {
        $v = $this->term($s, $p);
        while ($p < strlen($s) && ($s[$p] === '+' || $s[$p] === '-')) {
            $op = $s[$p++];
            $r = $this->term($s, $p);
            $v = $op === '+' ? $v + $r : $v - $r;
        }

        return $v;
    }

    private function term(string $s, int &$p): float
    {
        $v = $this->factor($s, $p);
        while ($p < strlen($s) && ($s[$p] === '*' || $s[$p] === '/')) {
            $op = $s[$p++];
            $r = $this->factor($s, $p);
            $v = $op === '*' ? $v * $r : $v / $r;
        }

        return $v;
    }

    private function factor(string $s, int &$p): float
    {
        if ($s[$p] === '-') {
            $p++;

            return -$this->factor($s, $p);
        }
        if ($s[$p] === '(') {
            $p++;
            $v = $this->expr($s, $p);
            if (($s[$p] ?? '') !== ')') {
                throw new RuntimeException('bracket');
            }
            $p++;

            return $v;
        }
        if (! preg_match('#^[0-9]*\.?[0-9]+#', substr($s, $p), $m)) {
            throw new RuntimeException('number');
        }
        $p += strlen($m[0]);

        return (float) $m[0];
    }

    private function colIndex(string $ref): ?int
    {
        if (! preg_match('/^([A-Z]+)/', $ref, $m)) {
            return null;
        }
        $n = 0;
        foreach (str_split($m[1]) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }

    private function text(\SimpleXMLElement $node): string
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $s = '';
        foreach ($node->r ?? [] as $run) {
            $s .= (string) $run->t;
        }

        return $s;
    }

    private function xml(string $s): \SimpleXMLElement
    {
        $x = simplexml_load_string($s, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        if ($x === false) {
            throw new RuntimeException('This Excel file could not be read.');
        }

        return $x;
    }
}
