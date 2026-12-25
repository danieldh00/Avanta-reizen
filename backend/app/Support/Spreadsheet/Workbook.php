<?php

namespace App\Support\Spreadsheet;

use DateTimeInterface;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Throwable;

/**
 * Every Excel file (.xlsx) of the app is written here, so all exports look and behave the same: a bold, frozen header
 * row, a filter and columns as wide as their content. Text is always written as text: a value a visitor typed that
 * starts with "=" never becomes a formula (OpenSpout does that by default). When writing fails the half-written
 * files, which can hold personal data, are removed.
 */
final class Workbook
{
    private const MIN_WIDTH = 10;

    private const MAX_WIDTH = 60;

    /** Width of a date or a date with time. */
    private const DATE_WIDTH = 20;

    private bool $first = true;

    private function __construct(private readonly Writer $writer) {}

    /**
     * Writes a workbook to a new temporary file and returns its path; the caller removes it after sending.
     *
     * @param  callable(self): void  $fill  adds the sheets
     */
    public static function write(string $prefix, callable $fill): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix.'-');
        if ($path === false) {
            throw new RuntimeException('No temporary file for the export.');
        }
        // OpenSpout collects the rows in a folder of its own and only removes it after a successful close.
        $folder = $path.'-parts';
        try {
            File::makeDirectory($folder, 0700);
            $writer = new Writer(new Options(tempFolder: $folder));
            $writer->openToFile($path);
            $fill(new self($writer));
            $writer->close();
        } catch (Throwable $failure) {
            @unlink($path);

            throw $failure;
        } finally {
            File::deleteDirectory($folder);
        }

        return $path;
    }

    /**
     * Adds a sheet and returns the number of data rows.
     *
     * @param  list<string>  $headers
     * @param  iterable<array<int, bool|DateTimeInterface|float|int|string|null>>  $rows
     * @param  array<int, string>  $formats  Excel number format per column index, for dates and amounts
     */
    public function sheet(string $name, array $headers, iterable $rows, array $formats = [], bool $filter = true): int
    {
        $sheet = $this->first ? $this->writer->getCurrentSheet() : $this->writer->addNewSheetAndMakeItCurrent();
        $this->first = false;
        $sheet->setName($name);
        $sheet->setSheetView((new SheetView)->withFreezeRow(2));

        $styles = array_map(fn (string $format): Style => (new Style)->withFormat($format), $formats);
        $bold = (new Style)->withFontBold(true);
        $this->writer->addRow(new Row(array_map(fn (string $header): Cell => Cell::fromValue($header, $bold, detectFormulas: false), $headers)));
        // Room for the filter arrow next to the header text.
        $widths = array_map(fn (string $header): int => mb_strlen($header) + 4, $headers);
        $count = 0;
        foreach ($rows as $row) {
            $cells = [];
            foreach (array_values($row) as $column => $value) {
                $cells[] = Cell::fromValue($value, $styles[$column] ?? null, detectFormulas: false);
                $widths[$column] = max($widths[$column] ?? 0, self::widthOf($value));
            }
            $this->writer->addRow(new Row($cells));
            $count++;
        }
        foreach ($widths as $column => $width) {
            $sheet->setColumnWidth(min(self::MAX_WIDTH, max(self::MIN_WIDTH, $width)), $column + 1);
        }
        if ($filter && $headers !== []) {
            $sheet->setAutoFilter(new AutoFilter(0, 1, count($headers) - 1, $count + 1));
        }

        return $count;
    }

    private static function widthOf(bool|DateTimeInterface|float|int|string|null $value): int
    {
        return $value instanceof DateTimeInterface ? self::DATE_WIDTH : mb_strlen((string) $value) + 2;
    }
}
