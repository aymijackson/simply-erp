<?php

namespace Modules\Inventory\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;

class ArraySheet implements FromArray, WithTitle
{
    public function __construct(public string $title, public array $rows) {}
    public function array(): array { return $this->rows; }
    public function title(): string { return $this->title; }
}
