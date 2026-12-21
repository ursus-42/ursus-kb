<?php
declare(strict_types=1);

namespace App\Domain;

/** Zeilenvergleich zweier Texte (LCS) für «Version vergleichen» (Änderungswunsch 19). */
final class Diff
{
    /** @return list<array{0:string,1:string}> ['=', Zeile] | ['-', Zeile] | ['+', Zeile] */
    public static function lines(string $old, string $new): array
    {
        $a = explode("\n", str_replace("\r\n", "\n", $old));
        $b = explode("\n", str_replace("\r\n", "\n", $new));
        // gleiche Anfangs- und Endzeilen abtrennen (spart Speicher)
        $pre = [];
        while ($a !== [] && $b !== [] && $a[0] === $b[0]) {
            $pre[] = ['=', array_shift($a)];
            array_shift($b);
        }
        $post = [];
        while ($a !== [] && $b !== [] && end($a) === end($b)) {
            array_unshift($post, ['=', array_pop($a)]);
            array_pop($b);
        }
        $n = count($a);
        $m = count($b);
        $mid = [];
        if ($n * $m > 4_000_000) {
            foreach ($a as $l) { $mid[] = ['-', $l]; }
            foreach ($b as $l) { $mid[] = ['+', $l]; }
            return array_merge($pre, $mid, $post);
        }
        $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $L[$i][$j] = $a[$i] === $b[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
            }
        }
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $mid[] = ['=', $a[$i]]; $i++; $j++;
            } elseif ($L[$i + 1][$j] >= $L[$i][$j + 1]) {
                $mid[] = ['-', $a[$i++]];
            } else {
                $mid[] = ['+', $b[$j++]];
            }
        }
        while ($i < $n) { $mid[] = ['-', $a[$i++]]; }
        while ($j < $m) { $mid[] = ['+', $b[$j++]]; }
        return array_merge($pre, $mid, $post);
    }

    /** Anzahl geänderter Zeilen. */
    public static function changes(array $diff): int
    {
        return count(array_filter($diff, static fn($d) => $d[0] !== '='));
    }
}
