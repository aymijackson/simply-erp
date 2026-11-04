<?php

namespace Modules\Sales\Exports;

use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithDrawings;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use Illuminate\Support\Facades\Storage;

/**
 * Renders the same view-model as the PDF (built once by
 * SalesQuoteController::buildQuoteViewModel()) through a simpler HTML
 * table (sales.quotes.export) that PhpSpreadsheet's HTML reader turns into
 * real merged/styled cells - FromView, not FromCollection, because this is
 * one formatted document, not a tabular list export.
 *
 * Per-line images: the export view deliberately leaves the Image cell
 * empty and this class places each image explicitly via WithDrawings,
 * keyed to the row FromView rendered that line on - embedding <img> tags
 * directly inside a FromView table is not reliably supported by
 * PhpSpreadsheet's HTML-to-sheet conversion.
 */
class SalesQuoteExport implements FromView, WithDrawings
{
    protected array $viewModel;

    public function __construct(array $viewModel)
    {
        $this->viewModel = $viewModel;
    }

    public function view(): \Illuminate\Contracts\View\View
    {
        return view('sales.quotes.export', $this->viewModel);
    }

    public function drawings(): array
    {
        $drawings = [];
        $row = (int) ($this->viewModel['imageStartRow'] ?? 0);

        $allLines = $this->viewModel['ungroupedLines'];
        foreach ($this->viewModel['sections'] as $group) {
            $allLines = $allLines->concat($group['lines']);
        }

        foreach ($this->viewModel['ungroupedLines'] as $line) {
            $row++;
            if ($line->image_path && Storage::disk('uploads')->exists($line->image_path)) {
                $drawing = new Drawing();
                $drawing->setPath(Storage::disk('uploads')->path($line->image_path));
                $drawing->setHeight(50);
                $drawing->setCoordinates('G'.$row);
                $drawings[] = $drawing;
            }
        }

        foreach ($this->viewModel['sections'] as $group) {
            $row++; // section header row
            foreach ($group['lines'] as $line) {
                $row++;
                if ($line->image_path && Storage::disk('uploads')->exists($line->image_path)) {
                    $drawing = new Drawing();
                    $drawing->setPath(Storage::disk('uploads')->path($line->image_path));
                    $drawing->setHeight(50);
                    $drawing->setCoordinates('G'.$row);
                    $drawings[] = $drawing;
                }
            }
        }

        return $drawings;
    }
}
