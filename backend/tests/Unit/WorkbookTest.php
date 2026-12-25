<?php

namespace Tests\Unit;

use App\Support\Spreadsheet\Workbook;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class WorkbookTest extends TestCase
{
    public function test_text_never_becomes_a_formula_and_the_header_is_frozen_with_a_filter(): void
    {
        $path = Workbook::write('proef', function (Workbook $workbook): void {
            $workbook->sheet('Lijst', ['Naam', '=1+1'], [['=HYPERLINK("https://example.com")', 12]]);
            $workbook->sheet('Uitleg', ['Onderdeel'], [['x']], filter: false);
        });
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $list = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $about = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
            $zip->close();
        } finally {
            unlink($path);
        }

        $this->assertStringNotContainsString('<f>', $list);
        $this->assertStringContainsString('HYPERLINK', $list);
        $this->assertStringContainsString('<autoFilter ref="A1:B2"', $list);
        $this->assertStringContainsString('state="frozen"', $list);
        $this->assertStringNotContainsString('<autoFilter', $about);
    }

    public function test_a_failed_export_leaves_no_file_behind(): void
    {
        $prefix = 'proef-'.bin2hex(random_bytes(4));
        $folders = glob(sys_get_temp_dir().'/xlsx*');
        try {
            Workbook::write($prefix, function (Workbook $workbook): void {
                $workbook->sheet('Lijst', ['Naam'], [['Kim']]);

                throw new RuntimeException('stuk');
            });
            $this->fail('The failure must be passed on.');
        } catch (RuntimeException $failure) {
            $this->assertSame('stuk', $failure->getMessage());
        }

        $this->assertSame([], glob(sys_get_temp_dir().'/'.$prefix.'*'));
        $this->assertSame($folders, glob(sys_get_temp_dir().'/xlsx*'));
    }
}
