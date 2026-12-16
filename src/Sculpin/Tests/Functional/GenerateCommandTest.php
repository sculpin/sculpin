<?php

declare(strict_types=1);

namespace Sculpin\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;

final class GenerateCommandTest extends FunctionalTestCase
{
    public const string CONFIG_FILE = DIRECTORY_SEPARATOR . 'app'
        . DIRECTORY_SEPARATOR . 'config'
        . DIRECTORY_SEPARATOR . 'sculpin_kernel.yml';

    protected function tearDown(): void
    {
        parent::tearDown();

        $this->writeToProjectFile(self::CONFIG_FILE, '');
    }

    #[Test]
    public function shouldGenerateInSpecifiedOutputDir(): void
    {
        $this->copyFixtureToProject(__DIR__ . '/Fixture/source/blog_index.html', '/source/index.html');
        $this->addProjectDirectory('/source/_posts');

        $outputDir = 'custom_test_dir';
        $this->executeSculpin(['generate', '--output-dir', $outputDir]);

        $filePath = '/' . $outputDir . '/index.html';
        $msg      = sprintf('Expected project to have generated file at path %s.', $filePath);

        $this->assertProjectHasFile($filePath, $msg);
    }

    #[Test]
    public function shouldGenerateUsingSpecifiedSourceDir(): void
    {
        $filePath  = '/output_test/index.html';
        $sourceDir = 'custom_source_dir';

        $this->assertProjectLacksFile(
            $filePath,
            sprintf('Expected project to NOT have generated file at path %s.', $filePath)
        );

        // set up test scenario
        self::$fs->rename(
            $this->projectDir() . '/source',
            $this->projectDir() . '/' . $sourceDir
        );
        $this->copyFixtureToProject(
            __DIR__ . '/Fixture/source/blog_index.html',
            '/' . $sourceDir . '/index.html'
        );
        $this->addProjectDirectory('/' . $sourceDir . '/_posts');

        // generate the site
        $this->executeSculpin(['generate', '--source-dir', $sourceDir]);

        // check that it worked
        $this->assertProjectHasFile(
            $filePath,
            sprintf('Expected project to have generated file at path %s.', $filePath)
        );
    }

    #[Test]
    public function shouldExposeWebpackManifestInTwig(): void
    {
        $this->configureForWebpack();
        $this->copyFixtureToProject(__DIR__ . '/Fixture/webpack_manifest/manifest_test.md', '/source/test.md');
        $this->copyFixtureToProject(__DIR__ . '/Fixture/webpack_manifest/manifest.json', '/source/build/manifest.json');

        $this->executeSculpin(['generate']);

        $filePath = '/test/index.html';
        $msg      = sprintf('Expected project to have generated file at path %s.', $filePath);

        $this->assertProjectHasFile('/output_test' . $filePath, $msg);
        $this->assertGeneratedFileHasContent($filePath, 'Testing CSS /build/css/app.9141cd43.css');
        $this->assertGeneratedFileHasContent($filePath, 'Testing JS /build/js/app.43dcc737.js');
    }

    #[Test]
    public function shouldGenerateUsingSiteVariables(): void
    {
        $this->copyFixtureToProject(__DIR__ . '/Fixture/config/sculpin_site.yml', '/app/config/sculpin_site.yml', true);
        $this->copyFixtureToProject(__DIR__ . '/Fixture/source/hello_world.md', '/source/hello_world.md');

        $this->executeSculpin(['generate']);

        $filePath = '/hello_world/index.html';
        $msg      = sprintf('Expected project to have generated file at path %s.', $filePath);

        $this->assertProjectHasFile('/output_test' . $filePath, $msg);
        $this->assertGeneratedFileHasContent($filePath, '<p>title: "Test Project"</p>');
        $this->assertGeneratedFileHasContent($filePath, '<p>subtitle: "Test Project Subtitle"</p>');
    }

    private function configureForWebpack(): void
    {
        $this->writeToProjectFile(
            self::CONFIG_FILE,
            'sculpin_twig:' . "\n"
            . '    webpack_manifest: build/manifest.json' . "\n"
        );
    }
}
