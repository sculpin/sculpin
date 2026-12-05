<?php

declare(strict_types=1);

/*
 * This file is a part of Sculpin.
 *
 * (c) Dragonfly Development Inc.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Sculpin\Bundle\SculpinBundle\Command;

use React\EventLoop\Loop;
use Sculpin\Bundle\EditorBundle\InBrowserEditorContentFetcher;
use Sculpin\Bundle\SculpinBundle\Console\Application;
use Sculpin\Bundle\SculpinBundle\HttpServer\DefaultContentFetcher;
use Sculpin\Bundle\SculpinBundle\HttpServer\HttpServer;
use Sculpin\Core\Io\ConsoleIo;
use Sculpin\Core\Io\IoInterface;
use Sculpin\Core\Output\HtmlMinifier;
use Sculpin\Core\Sculpin;
use Sculpin\Core\Source\DataSourceInterface;
use Sculpin\Core\Source\SourceSet;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Filesystem\Exception\IOException;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

/**
 * Generate the site.
 *
 * @author Beau Simensen <beau@dflydev.com>
 */
class GenerateCommand extends AbstractCommand
{
    protected bool $throwExceptions;

    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        $prefix = $this->isStandaloneSculpin() ? '' : 'sculpin:';

        $this
            ->setName($prefix.'generate')
            ->setDescription('Generate a site from source.')
            ->setDefinition([
                new InputOption(
                    'clean',
                    null,
                    InputOption::VALUE_NONE,
                    'Cleans the output directory prior to generation.'
                ),
                new InputOption(
                    'watch',
                    null,
                    InputOption::VALUE_NONE,
                    'Watch source and regenerate site as changes are made.'
                ),
                new InputOption(
                    'server',
                    null,
                    InputOption::VALUE_NONE,
                    'Start an HTTP server to host your generated site'
                ),
                new InputOption(
                    'editor',
                    null,
                    InputOption::VALUE_NONE,
                    'Enable the In-Browser Development Editor <comment>(CAUTION: EXPERIMENTAL)</comment>'
                ),
                new InputOption('url', null, InputOption::VALUE_REQUIRED, 'Override URL.'),
                new InputOption('port', null, InputOption::VALUE_REQUIRED, 'Port'),
                ServeCommand::getHostInputOption(),
                new InputOption('output-dir', null, InputOption::VALUE_REQUIRED, 'Output Directory'),
                new InputOption('source-dir', null, InputOption::VALUE_REQUIRED, 'Source Directory'),
                new InputOption(
                    'minify',
                    null,
                    InputOption::VALUE_NONE,
                    'Minifies the generated HTML after a single-run generation.'
                ),
            ])
            ->setHelp(<<<EOT
            The <info>generate</info> command generates a site.

            The command can also watch your sources for any changes,
            and can serve your site locally to your browser, by using
            the <info>generate --watch --server</info> parameters.

            EOT
            );
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $application = $this->getApplication();
        if ($application instanceof Application) {
            foreach ($application->getMissingSculpinBundlesMessages() as $message) {
                $output->writeln($message);
            }
        }

        $writer  = $this->getContainer()->get('sculpin.writer');
        $docroot = $writer->getOutputDir();
        if ($input->getOption('clean')) {
            $this->clean($input, $output, $docroot);
        }

        $watch = $input->getOption('watch') ?: false;
        $sculpin = $this->getContainer()->get('sculpin');
        $dataSource = $this->getContainer()->get('sculpin.data_source');
        $sourceSet = new SourceSet();

        $config = $this->getContainer()->get('sculpin.site_configuration');
        if ($url = $input->getOption('url')) {
            $config->set('url', $url);
        }

        $consoleIo = new ConsoleIo($input, $output);

        if ($input->getOption('server')) {
            $this->throwExceptions = false;
            $output->isDebug();
            $this->runSculpin($sculpin, $dataSource, $sourceSet, $consoleIo);

            if ($input->getOption('editor')) {
                $fetcher = new InBrowserEditorContentFetcher(
                    $sourceSet,
                    $docroot,
                    $this->getContainer()->getParameter('sculpin.source_dir'),
                    $this->getContainer()->get('sculpin.mime.detector')
                );
            } else {
                $fetcher = new DefaultContentFetcher();
            }

            $kernel = $this->getContainer()->get('kernel');

            $hostIp = (string) ($input->getOption('host') ?? HttpServer::DEFAULT_HOST);

            if ($hostIp && !ServeCommand::validateInterfaceIp($hostIp)) {
                $output->writeln(
                    '<error>Invalid Host IP Provided. Must be a valid IPv4 or [IPv6] string, or "localhost".</error>',
                );

                return Command::FAILURE;
            }

            $httpServer = new HttpServer(
                output: $output,
                fetcher: $fetcher,
                docroot: $docroot,
                env: $kernel->getEnvironment(),
                debug: $kernel->isDebug(),
                host: $hostIp,
                port: (int) ($input->getOption('port') ?? HttpServer::DEFAULT_PORT),
            );

            if ($watch) {
                Loop::addPeriodicTimer(
                    1,
                    function () use ($sculpin, $dataSource, $sourceSet, $fetcher, $consoleIo): void {
                        clearstatcache();
                        $sourceSet->reset();
                        $fetcher->buildPathMap($sourceSet);
                        $this->runSculpin($sculpin, $dataSource, $sourceSet, $consoleIo);
                    }
                );
            }

            $httpServer->run();
        } else {
            if ($input->getOption('editor')) {
                throw new \InvalidArgumentException(
                    'Experimental Live Editor is only available in Server mode'
                    . ' (generate --watch --server --editor)'
                );
            }

            $this->throwExceptions = !$watch;
            do {
                $this->runSculpin($sculpin, $dataSource, $sourceSet, $consoleIo);

                if ($watch) {
                    sleep(2);
                    clearstatcache();
                    $sourceSet->reset();
                }
            } while ($watch);
        }

        if (!$watch && $input->getOption('minify')) {
            $this->minifyOutput($docroot, $consoleIo);
        }

        return Command::SUCCESS;
    }

    /**
     * Cleanup an output directory by deleting it.
     *
     * @param string $dir The directory to remove
     */
    private function clean(InputInterface $input, OutputInterface $output, string $dir): void
    {
        $fileSystem = $this->getContainer()->get('filesystem');

        if ($fileSystem->exists($dir)) {
            if ($input->isInteractive()) {
                // Prompt the user for confirmation.
                /** @var QuestionHelper $helper */
                $helper = $this->getHelper('question');
                $question = new ConfirmationQuestion(sprintf(
                    'Are you sure you want to delete all the contents of the %s directory?',
                    $dir
                ), false);

                if (!$helper->ask($input, $output, $question)) {
                    return;
                }
            }

            $output->writeln(sprintf('Deleting %s', $dir));
            $fileSystem->remove($dir);
        }
    }

    /**
     * @throws \Throwable
     */
    protected function runSculpin(
        Sculpin $sculpin,
        DataSourceInterface $dataSource,
        SourceSet $sourceSet,
        IoInterface $io
    ): void {
        $messages = [];
        $errPrint = fn(\Throwable $e) => $e->getMessage()
            . PHP_EOL
            . ' at '
            . str_replace(getcwd() . DIRECTORY_SEPARATOR, '', $e->getFile());

        try {
            $sculpin->run($dataSource, $sourceSet, $io);

            return;
        } catch (LoaderError | RuntimeError | SyntaxError $e) {
            $messages[] = '<error>Twig exception: ' . $errPrint($e) . '</error>';
        } catch (IOException $e) {
            $messages[] = '<error>Filesystem exception: ' . $errPrint($e) . '</error>';
        } catch (\Throwable $e) {
            $messages[] = '<error>Exception: ' . $errPrint($e) . '</error>';
        }

        if ($this->throwExceptions) {
            throw $e;
        }

        if ($io->isDebug()) {
            $messages[] = '<comment>Exception trace:</comment>';

            foreach ($e->getTrace() as $trace) {
                $messages[] = sprintf(
                    '<comment>  %s at %s:%s</comment>',
                    isset($trace['class']) ? $trace['class'] . '->' . $trace['function'] : $trace['function'],
                    $trace['file'],
                    $trace['line']
                );
            }
        }

        $io->write('<error>[FAILED]</error>');
        foreach ($messages as $message) {
            $io->write($message);
        }

        $io->write('');
    }

     /**
     * Minify the generated HTML documents in the output directory.
     *
     * @param string $dir The directory to minify
     */
    private function minifyOutput(string $dir, ConsoleIo $io): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $count = 0;
        $bytes = 0;
        $minifier = new HtmlMinifier();

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') {
                continue;
            }

            $path = (string) $file->getPathname();
            $original = (string) file_get_contents($path);
            $minified = $minifier->minify($original);

            if ($minified !== $original && file_put_contents($path, $minified) !== false) {
                $count++;
                $bytes += strlen($original) - strlen($minified);
            }
        }

        $io->write(
            sprintf(
                'Minified %d HTML file%s (saved %s).',
                $count,
                $count === 1 ? '' : 's',
                number_format((float) $bytes)
            )
        );
    }
}
