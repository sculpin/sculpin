<?php

declare(strict_types=1);
namespace Sculpin\Core\Tests\Source;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use League\MimeTypeDetection\FinfoMimeTypeDetector;
use PHPUnit\Framework\TestCase;
use Sculpin\Core\Source\FileSource;
use Symfony\Component\Finder\SplFileInfo;
use Sculpin\Core\Source\DataSourceInterface;

#[AllowMockObjectsWithoutExpectations]
final class FileSourceTest extends TestCase
{
    /*
     * mock analyzer for detectFromFilename, should return text/html
     */

    public function makeTestSource($filename, $hasChanged = true): FileSource
    {
        return new FileSource(
            detector: $this->makeTestDetector(),
            dataSource: $this->makeTestDatasource(),
            file: new SplFileInfo($filename, '../Fixtures', $filename),
            isRaw: false,
            hasChanged: true
        );
    }

    public function makeTestDetector(): MockObject&FinfoMimeTypeDetector
    {
        $detector = $this->createMock(FinfoMimeTypeDetector::class);
        $detector
            ->method('detectMimeType')
            ->willReturn('text/yml');

        return $detector;
    }

    public function makeTestDatasource(): MockObject&DataSourceInterface
    {
        $datasource = $this->createMock(DataSourceInterface::class);

        $datasource
            ->method('dataSourceId')
            ->willReturn('FilesystemDataSource:test');

        return $datasource;
    }

    #[DataProvider('provideTestParseYaml')]
    public function testParseYaml(string $filename, string $msg): void
    {
        $expectedOutput = $this->getErrorMessage($filename, $msg);

        ob_start();
        $this->makeTestSource($filename);
        $output = ob_get_contents();
        ob_end_clean();

        $this->assertEquals($expectedOutput, $output);
    }

    public static function provideTestParseYaml(): array
    {
        return [
            [__DIR__ . '/../Fixtures/valid/no-end-frontmatter.yml', ''],
            [__DIR__ . '/../Fixtures/valid/frontmatter-nocontent.yml', ''],
            [__DIR__ . '/../Fixtures/valid/frontmatter-content.yml', ''],
            [
                __DIR__ . '/../Fixtures/invalid/one-line-edge-case.yml',
                'Yaml could not be parsed, parser detected a string.'
            ],
            [
                __DIR__ . '/../Fixtures/invalid/malformed-yaml.yml',
                'Yaml could not be parsed, parser detected a string.'
            ],
            [
                __DIR__ . '/../Fixtures/invalid/malformed-yaml2.yml',
                'Unable to parse at line 2 (near "first:fsdqf").'
            ],
        ];
    }

    public function getErrorMessage(string $filename, ?string $msg): string
    {
        if ($msg == '') {
            return '';
        }

        return ' ! FileSource:FilesystemDataSource:test:' . $filename . ' ' . $msg . ' !' . PHP_EOL;
    }
}
