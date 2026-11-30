<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\LegerGradeController;
use Tests\TestCase;

class LegerGradeHeaderTest extends TestCase
{
    public function test_leger_header_places_logo_on_the_left_with_academic_year_and_exam_type(): void
    {
        $logoPath = public_path('img/logo.png');

        $this->assertFileExists($logoPath);

        $reflection = new \ReflectionClass(LegerGradeController::class);
        $method = $reflection->getMethod('pdf');
        $file = file($method->getFileName());
        $source = implode('', array_slice($file, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        $this->assertStringContainsString('DefHTMLHeaderByName', $source);
        $this->assertStringContainsString("view('leger-grades.header'", $source);
        $this->assertStringContainsString("'school' => \$schoolReport['name']", $source);
        $this->assertStringContainsString("'academic_year' => \$labels['academic_year'] ?? '-'", $source);
        $this->assertStringContainsString("'exam_type' => \$labels['exam_type'] ?? '-'", $source);
        $this->assertStringContainsString("'logo_path' => \$logoPath", $source);
        $this->assertStringContainsString("'margin_header' => 4", $source);
        $this->assertStringContainsString("'margin_top' => 16", $source);

        $headerHtml = view('leger-grades.header', [
            'school' => 'SMA Nusantara',
            'academic_year' => '2026/2027 - Ganjil',
            'exam_type' => 'Ujian Akhir Semester',
            'logo_path' => $logoPath,
        ])->render();

        $this->assertStringContainsString('src="'.$logoPath.'"', $headerHtml);
        $this->assertStringContainsString('width: 10mm; height: 10mm;', $headerHtml);
        $this->assertStringContainsString('text-align: left', $headerHtml);
        $this->assertStringContainsString('SMA Nusantara', $headerHtml);
        $this->assertStringContainsString('Tahun Ajaran: 2026/2027 - Ganjil', $headerHtml);
        $this->assertStringContainsString('Jenis Ujian: Ujian Akhir Semester', $headerHtml);
    }
}
