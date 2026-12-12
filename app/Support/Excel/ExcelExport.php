<?php

namespace App\Support\Excel;

use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Support\Contracts\HasLabel;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Writes real .xlsx files (right to left, a bold header row, numbers left as numbers so Excel
 * can add them up) and hands them to the browser.
 *
 *   ExcelExport::download('مصروفات', [
 *       ['title' => 'المصروفات', 'headings' => ['التاريخ', 'المبلغ'], 'rows' => [[...], ...], 'totals' => ['الإجمالي', 1500]],
 *   ]);
 */
class ExcelExport
{
    /**
     * @param  list<array{title: string, headings: list<string>, rows: iterable<array>, totals?: ?array, meta?: list<string>}>  $sheets
     */
    public static function download(string $filename, array $sheets): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        static::write($path, $sheets);

        return response()
            ->download($path, static::filename($filename), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
            ->deleteFileAfterSend();
    }

    /** @param  list<array{title: string, headings: list<string>, rows: iterable<array>, totals?: ?array, meta?: list<string>}>  $sheets */
    public static function write(string $path, array $sheets): void
    {
        $options = new Options;
        $options->DEFAULT_COLUMN_WIDTH = 18;

        $writer = new Writer($options);
        $writer->openToFile($path);

        $header = (new Style)->setFontBold()->setFontColor(Color::WHITE)->setBackgroundColor('B45309')->setShouldWrapText();
        $bold = (new Style)->setFontBold();
        $total = (new Style)->setFontBold()->setBackgroundColor('FEF3C7');

        foreach (array_values($sheets) as $index => $sheet) {
            if ($index > 0) {
                $writer->addNewSheetAndMakeItCurrent();
            }

            $current = $writer->getCurrentSheet();
            $current->setName(static::sheetName($sheet['title']));
            $current->setSheetView((new SheetView)->setRightToLeft(true));

            foreach ($sheet['meta'] ?? [] as $line) {
                $writer->addRow(Row::fromValues([$line], $bold));
            }

            if (($sheet['meta'] ?? []) !== []) {
                $writer->addRow(Row::fromValues([]));
            }

            $writer->addRow(Row::fromValues($sheet['headings'], $header));

            foreach ($sheet['rows'] as $row) {
                $writer->addRow(Row::fromValues(array_map(static::cell(...), array_values($row))));
            }

            if (! empty($sheet['totals'])) {
                $writer->addRow(Row::fromValues(array_map(static::cell(...), array_values($sheet['totals'])), $total));
            }
        }

        $writer->close();
    }

    /** A value Excel understands: numbers stay numbers, enums show their label, dates read d/m/Y. */
    public static function cell(mixed $value): string|int|float|bool|null
    {
        return match (true) {
            $value === null => null,
            is_int($value), is_float($value) => $value,
            is_bool($value) => $value ? 'نعم' : 'لا',
            $value instanceof HasLabel => (string) $value->getLabel(),
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof CarbonInterface => $value->format('d/m/Y'),
            $value instanceof \DateTimeInterface => $value->format('d/m/Y'),
            is_numeric($value) && ! preg_match('/^0\d/', (string) $value) => (float) $value,
            default => strip_tags((string) $value),
        };
    }

    private static function filename(string $name): string
    {
        $name = trim(preg_replace('/[\\\\\/:*?"<>|]+/u', '-', $name));

        return $name.' '.now()->format('Y-m-d').'.xlsx';
    }

    /** Excel sheet names: 31 characters, none of []:*?/\ */
    private static function sheetName(string $title): string
    {
        return mb_substr(trim(preg_replace('/[\[\]:*?\/\\\\]+/u', ' ', $title)), 0, 31) ?: 'Sheet';
    }
}
