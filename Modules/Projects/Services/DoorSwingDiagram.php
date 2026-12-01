<?php

namespace Modules\Projects\Services;

/**
 * Renders a small schematic (door type/mechanism + opening direction)
 * for one Door Schedule row, so a printed PDF shows a quick visual cue
 * (e.g. a double-leaf "V", a sliding arrow, roller-shutter slats)
 * instead of making the reader parse "Double Swing" as text.
 * Deliberately simple geometry (straight lines only, no arcs) to stay
 * safely inside the SVG feature set dompdf actually supports.
 *
 * dompdf does NOT render a raw inline <svg> tag dropped into the HTML
 * flow - it only paints SVG when it's the source of an <img> (a data
 * URI or file path, resolved through its bundled dompdf/php-svg-lib).
 * render() therefore returns a base64 data-URI <img>, not a bare
 * <svg>...</svg> string - the first version of this class returned
 * raw <svg> and silently rendered nothing on every row in production.
 *
 * Only used by MeasurementScheduleController::pdf() for the "Door
 * Schedule" template - every other template is unaffected.
 */
class DoorSwingDiagram
{
    private const W = 70;
    private const H = 60;

    public static function render(array $values): string
    {
        $doorType = trim((string) ($values['door_type'] ?? ''));
        $swingType = trim((string) ($values['swing_type'] ?? ''));
        $direction = trim((string) ($values['opening_direction'] ?? ''));
        $mirror = strtolower($direction) === 'left';

        $body = match (self::family($doorType, $swingType)) {
            'double_swing'   => self::doubleSwing(),
            'one_half_swing' => self::oneAndHalfSwing($mirror),
            'sliding'        => self::sliding($mirror),
            'pocket_sliding' => self::pocketSliding($mirror),
            'bifold'         => self::bifold(),
            'pivot'          => self::pivot(),
            'roller_shutter' => self::rollerShutter(),
            'revolving'      => self::revolving(),
            'single_swing'   => self::singleSwing($mirror),
            default          => null,
        };

        if ($body === null) {
            return '';
        }

        $svg = '<svg width="'.self::W.'" height="'.self::H.'" viewBox="0 0 '.self::W.' '.self::H.'" xmlns="http://www.w3.org/2000/svg">'
            .'<rect x="0.5" y="0.5" width="'.(self::W - 1).'" height="'.(self::H - 1).'" fill="none" stroke="#ccc" stroke-width="0.5"/>'
            .$body
            .'</svg>';

        return '<img src="data:image/svg+xml;base64,'.base64_encode($svg).'" width="46" height="33" style="display:block;margin:0 auto;">';
    }

    /**
     * door_type carries the more specific mechanism (Sliding, Pivot,
     * Roller Shutter...) but also duplicates the plain swing labels
     * (Single/Double/One and a Half Swing) for doors where that's all
     * that was recorded; swing_type is the fallback when door_type is
     * something material-based (French, Flush, Panel...) that doesn't
     * say how it actually opens.
     */
    private static function family(string $doorType, string $swingType): ?string
    {
        $dt = strtolower($doorType);
        $st = strtolower($swingType);

        if (str_contains($dt, 'pocket')) return 'pocket_sliding';
        if (str_contains($dt, 'sliding')) return 'sliding';
        if (str_contains($dt, 'bi-fold') || str_contains($dt, 'fold')) return 'bifold';
        if (str_contains($dt, 'pivot')) return 'pivot';
        if (str_contains($dt, 'roller')) return 'roller_shutter';
        if (str_contains($dt, 'revolving')) return 'revolving';
        if (str_contains($dt, 'double swing') || str_contains($st, 'double swing')) return 'double_swing';
        if (str_contains($dt, 'one and a half') || str_contains($st, 'one and a half')) return 'one_half_swing';
        if (str_contains($dt, 'single swing') || str_contains($st, 'single swing')) return 'single_swing';

        // real-world shorthand seen in practice: DL/SL ("Double Leaf" /
        // "Single Leaf") as the whole door_type value - exact match only,
        // not str_contains, since 2 letters are too short to safely match
        // as a substring of something else
        if ($dt === 'dl') return 'double_swing';
        if ($dt === 'sl') return 'single_swing';

        return null;
    }

    private static function pt(float $x, float $y, bool $mirror): array
    {
        return [$mirror ? self::W - $x : $x, $y];
    }

    private static function ln(array $p1, array $p2, bool $dash = false): string
    {
        $dashAttr = $dash ? ' stroke-dasharray="2,2"' : '';

        return sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#333" stroke-width="1.6"%s/>', $p1[0], $p1[1], $p2[0], $p2[1], $dashAttr);
    }

    private static function dot(array $p): string
    {
        return sprintf('<circle cx="%.1f" cy="%.1f" r="1.8" fill="#333"/>', $p[0], $p[1]);
    }

    /**
     * A bold solid-black door leaf swung open, almost all the way, like
     * a flap standing out from its frame - the simple "anyone can read
     * it" pictogram the user asked for (matching a reference door
     * schedule's own icon style), not the thin technical arc-diagram
     * convention only architects read at a glance. A frame outline
     * marks the closed/at-rest footprint; the leaf itself is that same
     * (narrow, door-thickness-wide) rectangle rotated open about the
     * hinge corner, with a hollow handle dot carried along in the same
     * rotation group. $hingeOnRight flips which corner it pivots from
     * (and which way it swings) without needing a separate mirrored
     * copy of the shape.
     *
     * The rotation angle is large on purpose - two earlier attempts
     * (10-14 degrees, then 35-45) both still read as the leaf toppling
     * over rather than swinging open: ANY mid-rotation tilt of a tall
     * panel pivoting on a bottom corner looks like it's falling, not
     * just a shallow one. Only once the leaf is swung almost all the
     * way out (65-80 degrees - closer to lying flat out from the hinge
     * than standing up) does it stop reading as "leaning" and start
     * reading as "open," matching how door/flap pictograms are
     * universally drawn. Corner positions for every call below were
     * checked numerically (rotating each corner through the same
     * matrix dompdf's SVG library will apply) to confirm nothing lands
     * outside the 70x60 canvas and gets silently clipped.
     */
    private static function doorSlot(float $hingeX, float $hingeY, float $topY, float $width, float $height, float $angle, bool $hingeOnRight): string
    {
        $x = $hingeOnRight ? $hingeX - $width : $hingeX;
        $rotate = $hingeOnRight ? -$angle : $angle;
        $handleX = $hingeOnRight ? $x + 3 : $x + $width - 3;
        $handleY = $topY + $height * 0.5;

        $frame = sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="none" stroke="#333" stroke-width="1.2"/>', $x, $topY, $width, $height);

        $leaf = sprintf(
            '<g transform="rotate(%.1f, %.1f, %.1f)"><rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="#000"/><circle cx="%.1f" cy="%.1f" r="2.2" fill="#fff" stroke="#000" stroke-width="0.7"/></g>',
            $rotate, $hingeX, $hingeY,
            $x, $topY, $width, $height,
            $handleX, $handleY
        );

        return $frame.$leaf;
    }

    private static function singleSwing(bool $mirror): string
    {
        return self::doorSlot($mirror ? 54 : 16, 44, 10, 12, 34, 75, $mirror);
    }

    private static function doubleSwing(): string
    {
        return self::doorSlot(6, 44, 12, 10, 30, 68, false)
            .self::doorSlot(64, 44, 12, 10, 30, 68, true);
    }

    private static function oneAndHalfSwing(bool $mirror): string
    {
        // a full-size leaf on the hinge-indicated side, a narrower half-
        // leaf on the other - both swinging toward the centre
        if ($mirror) {
            return self::doorSlot(60, 44, 8, 12, 36, 72, true)
                .self::doorSlot(10, 44, 16, 8, 28, 72, false);
        }

        return self::doorSlot(10, 44, 8, 12, 36, 72, false)
            .self::doorSlot(60, 44, 16, 8, 28, 72, true);
    }

    private static function sliding(bool $mirror): string
    {
        $frameStart = self::pt(6, 42, false);
        $frameEnd = self::pt(64, 42, false);
        $panelStart = self::pt(14, 32, $mirror);
        $panelEnd = self::pt(50, 32, $mirror);
        $arrowTip = self::pt(58, 32, $mirror);
        $arrowA = self::pt(52, 28, $mirror);
        $arrowB = self::pt(52, 36, $mirror);

        return self::ln($frameStart, $frameEnd)
            .self::ln($panelStart, $panelEnd)
            .self::ln($arrowTip, $arrowA)
            .self::ln($arrowTip, $arrowB);
    }

    private static function pocketSliding(bool $mirror): string
    {
        $rectX = $mirror ? 6 : 50;

        return self::sliding($mirror)
            .sprintf('<rect x="%d" y="26" width="10" height="14" fill="none" stroke="#333" stroke-width="1" stroke-dasharray="2,2"/>', $rectX);
    }

    private static function bifold(): string
    {
        $points = [[6, 42], [20, 14], [35, 42], [50, 14], [64, 42]];
        $out = '';
        for ($i = 0; $i < count($points) - 1; $i++) {
            $out .= self::ln($points[$i], $points[$i + 1]);
        }

        return $out;
    }

    private static function pivot(): string
    {
        return self::ln([35, 10], [35, 42])
            .self::ln([35, 26], [15, 15], true)
            .self::ln([35, 26], [55, 15], true)
            .self::dot([35, 42]);
    }

    private static function rollerShutter(): string
    {
        $out = self::ln([6, 42], [64, 42]);
        for ($y = 10; $y <= 36; $y += 6) {
            $out .= self::ln([10, $y], [60, $y]);
        }

        return $out
            .self::ln([35, 8], [35, 2])
            .self::ln([35, 2], [31, 7])
            .self::ln([35, 2], [39, 7]);
    }

    private static function revolving(): string
    {
        return '<circle cx="35" cy="25" r="18" fill="none" stroke="#333" stroke-width="1.6"/>'
            .self::ln([17, 25], [53, 25])
            .self::ln([35, 7], [35, 43]);
    }
}
