<?php

namespace Screenart\Musedock\Services;

/**
 * Detector de caras para el encuadre automático de las tarjetas.
 *
 * Evalúa en PHP puro (GD) el clasificador Haar de OpenCV «frontalface_alt2»
 * (licencia Intel/BSD, ver FaceFocus/LICENSE-OpenCV.txt). No necesita extensiones ni servicios externos.
 * Busca solo caras grandes (más del 8 % del lado corto), que son las que importan en una tarjeta.
 */
class FaceFocus
{
    /** Lado mayor al que se reduce la imagen antes de analizarla. */
    private const MAX_SIDE = 360;
    /** Tamaño mínimo de cara respecto al lado corto. */
    private const MIN_FACE = 0.08;
    private const SCALE_STEP = 1.12;
    private const MIN_NEIGHBORS = 3;

    private static ?array $cascade = null;

    private static function cascade(): array
    {
        if (self::$cascade === null) {
            $json = @file_get_contents(__DIR__ . '/FaceFocus/frontalface_alt2.json');
            $data = $json ? json_decode($json, true) : null;
            if (!is_array($data) || empty($data['stages'])) {
                throw new \RuntimeException('FaceFocus: falta el clasificador');
            }
            self::$cascade = $data;
        }
        return self::$cascade;
    }

    /**
     * Caras de una imagen GD, en fracciones de la imagen: [['x'=>,'y'=>,'w'=>,'h'=>,'n'=>vecinos], …],
     * de mayor a menor.
     */
    public static function detect(\GdImage $src): array
    {
        $sw = imagesx($src);
        $sh = imagesy($src);
        if ($sw < 24 || $sh < 24) return [];
        $k = min(1.0, self::MAX_SIDE / max($sw, $sh));
        $w = max(24, (int) round($sw * $k));
        $h = max(24, (int) round($sh * $k));
        $img = imagecreatetruecolor($w, $h);
        imagecopyresampled($img, $src, 0, 0, 0, 0, $w, $h, $sw, $sh);

        // Imagen integral y de cuadrados, con una fila/columna de ceros delante.
        $W1 = $w + 1;
        $ii = array_fill(0, $W1 * ($h + 1), 0);
        $sq = $ii;
        for ($y = 0; $y < $h; $y++) {
            $row = 0; $rowSq = 0;
            $base = ($y + 1) * $W1;
            $prev = $y * $W1;
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($img, $x, $y);
                $g = (int) ((($c >> 16) & 255) * 0.299 + (($c >> 8) & 255) * 0.587 + ($c & 255) * 0.114);
                $row += $g; $rowSq += $g * $g;
                $ii[$base + $x + 1] = $ii[$prev + $x + 1] + $row;
                $sq[$base + $x + 1] = $sq[$prev + $x + 1] + $rowSq;
            }
        }
        imagedestroy($img);

        $cas = self::cascade();
        $bw = $cas['w']; $bh = $cas['h'];
        $feats = $cas['features'];
        $stages = $cas['stages'];
        $found = [];
        $minSide = min($w, $h);
        $scale = max(1.0, ($minSide * self::MIN_FACE) / $bw);

        for (; $bw * $scale <= $w && $bh * $scale <= $h; $scale *= self::SCALE_STEP) {
            $ww = (int) round($bw * $scale);
            $wh = (int) round($bh * $scale);
            $step = max(1, (int) round($scale * 1.5));
            // Rasgos escalados a esta ventana, con el peso del primer rectángulo corregido
            // para que la suma ponderada siga siendo nula en una zona plana.
            $sf = [];
            foreach ($feats as $i => $rects) {
                $out = []; $acc = 0.0;
                foreach ($rects as $j => $r) {
                    $rx = (int) round($r[0] * $scale); $ry = (int) round($r[1] * $scale);
                    $rw = max(1, min($ww - $rx, (int) round($r[2] * $scale)));
                    $rh = max(1, min($wh - $ry, (int) round($r[3] * $scale)));
                    $out[] = [$rx, $ry, $rw, $rh, $r[4]];
                    if ($j > 0) $acc += $r[4] * $rw * $rh;
                }
                $out[0][4] = -$acc / ($out[0][2] * $out[0][3]);
                $sf[$i] = $out;
            }
            // Rectángulo de normalización: la ventana menos 1 px por lado (como OpenCV).
            $nx = (int) round($scale); $ny = $nx;
            $nw = $ww - 2 * $nx; $nh = $wh - 2 * $ny;
            $na = $nw * $nh;
            if ($na <= 0) continue;

            for ($y = 0; $y + $wh <= $h; $y += $step) {
                for ($x = 0; $x + $ww <= $w; $x += $step) {
                    $a = ($y + $ny) * $W1 + $x + $nx;
                    $b = $a + $nw;
                    $c2 = ($y + $ny + $nh) * $W1 + $x + $nx;
                    $d = $c2 + $nw;
                    $s = $ii[$d] - $ii[$b] - $ii[$c2] + $ii[$a];
                    $s2 = $sq[$d] - $sq[$b] - $sq[$c2] + $sq[$a];
                    $nf = $na * $s2 - $s * $s;
                    $nf = $nf > 0 ? sqrt($nf) : 1.0;

                    $ok = true;
                    foreach ($stages as $st) {
                        $sum = 0.0;
                        foreach ($st[1] as $wk) {
                            $nodes = $wk[0];
                            $idx = 0;
                            while (true) {
                                $nd = $nodes[$idx];
                                $val = 0.0;
                                foreach ($sf[$nd[2]] as $r) {
                                    $p = ($y + $r[1]) * $W1 + $x + $r[0];
                                    $q = $p + ($r[3]) * $W1;
                                    $val += $r[4] * ($ii[$q + $r[2]] - $ii[$p + $r[2]] - $ii[$q] + $ii[$p]);
                                }
                                $next = ($val / $nf < $nd[3]) ? $nd[0] : $nd[1];
                                if ($next <= 0) { $sum += $wk[1][-$next]; break; }
                                $idx = $next;
                            }
                        }
                        if ($sum < $st[0]) { $ok = false; break; }
                    }
                    if ($ok) $found[] = [$x, $y, $ww, $wh];
                }
            }
        }

        $faces = [];
        foreach (self::group($found) as $g) {
            $faces[] = ['x' => $g[0] / $w, 'y' => $g[1] / $h, 'w' => $g[2] / $w, 'h' => $g[3] / $h, 'n' => $g[4]];
        }
        usort($faces, fn($p, $q) => ($q['w'] * $q['h']) <=> ($p['w'] * $p['h']));
        return $faces;
    }

    /** Agrupa detecciones parecidas (como groupRectangles de OpenCV, eps 0,2). */
    private static function group(array $rects): array
    {
        $n = count($rects);
        if ($n === 0) return [];
        $parent = range(0, $n - 1);
        $find = function ($i) use (&$parent) {
            while ($parent[$i] !== $i) { $parent[$i] = $parent[$parent[$i]]; $i = $parent[$i]; }
            return $i;
        };
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                [$x1, $y1, $w1, $h1] = $rects[$i];
                [$x2, $y2, $w2, $h2] = $rects[$j];
                $delta = 0.2 * (min($w1, $w2) + min($h1, $h2)) * 0.5;
                if (abs($x1 - $x2) <= $delta && abs($y1 - $y2) <= $delta
                    && abs($x1 + $w1 - $x2 - $w2) <= $delta && abs($y1 + $h1 - $y2 - $h2) <= $delta) {
                    $parent[$find($i)] = $find($j);
                }
            }
        }
        $cl = [];
        foreach ($rects as $i => $r) {
            $root = $find($i);
            $cl[$root] ??= [0, 0, 0, 0, 0];
            for ($k = 0; $k < 4; $k++) $cl[$root][$k] += $r[$k];
            $cl[$root][4]++;
        }
        $out = [];
        foreach ($cl as $c) {
            if ($c[4] < self::MIN_NEIGHBORS) continue;
            $out[] = [$c[0] / $c[4], $c[1] / $c[4], $c[2] / $c[4], $c[3] / $c[4], $c[4]];
        }
        // Quita las agrupaciones que caen dentro de otra mayor.
        return array_values(array_filter($out, function ($r) use ($out) {
            foreach ($out as $o) {
                if ($o === $r) continue;
                $dx = $o[2] * 0.2; $dy = $o[3] * 0.2;
                if ($r[0] >= $o[0] - $dx && $r[1] >= $o[1] - $dy && $r[0] + $r[2] <= $o[0] + $o[2] + $dx
                    && $r[1] + $r[3] <= $o[1] + $o[3] + $dy && $o[4] > $r[4] && $o[2] > $r[2]) return false;
            }
            return true;
        }));
    }
}
