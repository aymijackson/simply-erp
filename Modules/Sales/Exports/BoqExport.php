<?php

namespace Modules\Sales\Exports;

use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithDrawings;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use Illuminate\Support\Facades\Storage;

/**
 * Same per-section/summary structure as the PDF, rendered through
 * sales.boqs.export (a simple HTML table PhpSpreadsheet's HTML reader
 * turns into real cells) - FromView because this is one formatted
 * document, not a tabular list export. The PDF's diagonal watermark has
 * no standard Excel equivalent, so this sets the company logo as a
 * faint sheet background image instead (WithDrawings centers one large,
 * semi-transparent-looking copy rather than a true opacity watermark,
 * since PhpSpreadsheet drawings don't support alpha transparency).
 */
class BoqExport implements FromView, WithDrawings
{
    protected array $viewModel;

    public function __construct(array $viewModel)
    {
        $this->viewModel = $viewModel;
    }

    public function view(): \Illuminate\Contracts\View\View
    {
        return view('sales.boqs.export', $this->viewModel);
    }

    public function drawings(): array
    {
        $logoPath = $this->viewModel['company']['logo_path'] ?? null;
        if (! $logoPath || ! Storage::disk('uploads')->exists($logoPath)) {
            return [];
        }

        $drawing = new Drawing();
        $drawing->setPath(Storage::disk('uploads')->path($logoPath));
        $drawing->setHeight(70);
        $drawing->setCoordinates('A1');

        return [$drawing];
    }
}
