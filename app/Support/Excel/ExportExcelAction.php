<?php

namespace App\Support\Excel;

use Closure;
use Filament\Tables\Actions\Action;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Model;

/**
 * "تصدير Excel" on a table: what the table shows now (its filters, search and sort), with the
 * columns given here.
 *
 *   ExportExcelAction::make()->filename('المصروفات')->columns([
 *       'التاريخ' => 'expense_date',
 *       'المشروع' => 'project.name',
 *       'المبلغ' => fn (ProjectExpense $e) => (float) $e->amount,
 *   ])->totals(['المبلغ'])
 */
class ExportExcelAction extends Action
{
    /** @var array<string, string|Closure>|Closure */
    protected array|Closure $exportColumns = [];

    protected string|Closure $exportFilename = 'تصدير';

    /** @var list<string> headings whose column is summed in a last row */
    protected array $totalColumns = [];

    public static function getDefaultName(): ?string
    {
        return 'export_excel';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('تصدير Excel')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->action(fn (HasTable $livewire) => $this->export($livewire));
    }

    /** @param  array<string, string|Closure>|Closure  $columns  heading => attribute (dot notation) or fn (Model) */
    public function columns(array|Closure $columns): static
    {
        $this->exportColumns = $columns;

        return $this;
    }

    public function filename(string|Closure $filename): static
    {
        $this->exportFilename = $filename;

        return $this;
    }

    /** @param  list<string>  $headings */
    public function totals(array $headings): static
    {
        $this->totalColumns = $headings;

        return $this;
    }

    public function export(HasTable $livewire)
    {
        $columns = array_filter((array) $this->evaluate($this->exportColumns), fn ($column) => $column !== null);
        $headings = array_keys($columns);
        $sums = array_fill_keys($this->totalColumns, 0.0);

        $rows = [];
        $livewire->getFilteredSortedTableQuery()->chunk(500, function ($records) use ($columns, &$rows, &$sums) {
            foreach ($records as $record) {
                $row = [];
                foreach ($columns as $heading => $column) {
                    $value = $this->valueOf($record, $column);
                    $row[] = $value;

                    if (array_key_exists($heading, $sums) && is_numeric($value)) {
                        $sums[$heading] += (float) $value;
                    }
                }
                $rows[] = $row;
            }
        });

        $totals = $this->totalColumns === [] ? null : array_map(
            fn (string $heading, int $index) => $index === 0 ? 'الإجمالي' : (array_key_exists($heading, $sums) ? round($sums[$heading], 2) : null),
            $headings,
            array_keys($headings),
        );

        $title = (string) $this->evaluate($this->exportFilename);

        return ExcelExport::download($title, [[
            'title' => $title,
            'headings' => $headings,
            'rows' => $rows,
            'totals' => $totals,
        ]]);
    }

    private function valueOf(Model $record, string|Closure $column): mixed
    {
        return $column instanceof Closure ? $column($record) : data_get($record, $column);
    }
}
