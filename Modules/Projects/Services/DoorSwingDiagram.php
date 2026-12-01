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

    /** Thin square door-casing outline, matching the reference icons' frame. */
    private static function frame(float $x, float $y, float $w, float $h): string
    {
        return sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="none" stroke="#333" stroke-width="1.4"/>', $x, $y, $w, $h);
    }

    /**
     * A door leaf as a trapezoid - tall at the hinge edge, short and
     * inset at the far/open edge - the actual convention real "open
     * door" icons use (every common icon set draws it this way), not a
     * rotated rectangle. No rotation transform at all here: it's four
     * fixed points, so there's no rotation-angle guesswork to re-tune
     * and no way for it to read as "falling" - that ambiguity only ever
     * came from mid-rotation poses, which this shape doesn't have.
     * $hingeTop/$hingeBottom are the tall edge; $farTop/$farBottom are
     * the short edge the leaf "recedes" to.
     */
    private static function trapezoidLeaf(array $hingeTop, array $hingeBottom, array $farTop, array $farBottom): string
    {
        $handleX = $farTop[0] + ($hingeTop[0] < $farTop[0] ? -4 : 4);
        $handleY = ($farTop[1] + $farBottom[1]) / 2;

        return sprintf(
            '<polygon points="%.1f,%.1f %.1f,%.1f %.1f,%.1f %.1f,%.1f" fill="#000"/><circle cx="%.1f" cy="%.1f" r="2.2" fill="#fff" stroke="#000" stroke-width="0.7"/>',
            $hingeTop[0], $hingeTop[1], $hingeBottom[0], $hingeBottom[1], $farBottom[0], $farBottom[1], $farTop[0], $farTop[1],
            $handleX, $handleY
        );
    }

    private static function singleSwing(bool $mirror): string
    {
        return self::frame(6, 4, 58, 52)
            .self::trapezoidLeaf(
                self::pt(12, 8, $mirror), self::pt(12, 52, $mirror),
                self::pt(46, 20, $mirror), self::pt(46, 38, $mirror)
            );
    }

    private static function doubleSwing(): string
    {
        return self::frame(4, 4, 62, 52)
            .self::trapezoidLeaf([8, 8], [8, 52], [32, 20], [32, 38])
            .self::trapezoidLeaf(self::pt(8, 8, true), self::pt(8, 52, true), self::pt(32, 20, true), self::pt(32, 38, true));
    }

    private static function oneAndHalfSwing(bool $mirror): string
    {
        // a full-size trapezoid on the hinge-indicated side, a shorter
        // one on the other
        return self::frame(4, 4, 62, 52)
            .self::trapezoidLeaf(
                self::pt(8, 8, $mirror), self::pt(8, 52, $mirror),
                self::pt(38, 20, $mirror), self::pt(38, 38, $mirror)
            )
            .self::trapezoidLeaf(
                self::pt(62, 18, $mirror), self::pt(62, 46, $mirror),
                self::pt(44, 26, $mirror), self::pt(44, 38, $mirror)
            );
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
