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

use Sculpin\Bundle\ContentTypesBundle\ContentCreateService;
use Sculpin\Bundle\SculpinBundle\Console\Application;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/**
 * Initialize default website configuration and structure.
 */
final class InitCommand extends AbstractCommand
{
    public const int PROJECT_FOLDER_NOT_EMPTY = 101;
    public const string DEFAULT_SUBTITLE = 'A Static Site Powered By Sculpin';
    public const string DEFAULT_TITLE    = 'My Sculpin Site';

    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        $prefix = $this->isStandaloneSculpin() ? '' : 'sculpin:';

        $this
            ->setName($prefix . 'init')
            ->setDescription('Initialize a default site configuration.')
            ->setDefinition([
                new InputOption(
                    'title',
                    't',
                    InputOption::VALUE_REQUIRED,
                    'Title for your new website',
                ),
                new InputOption(
                    'subtitle',
                    's',
                    InputOption::VALUE_REQUIRED,
                    'Sub-title for your new website',
                    self::DEFAULT_SUBTITLE
                ),
                new InputOption(
                    'posts',
                    'p',
                    InputOption::VALUE_NONE,
                    'Configure the website as a blog'
                ),
                new InputOption(
                    'no-posts',
                    null,
                    InputOption::VALUE_NONE,
                    'Disable blog posts (default)'
                ),
            ])
            ->setHelp(<<<EOT
            The <info>init</info> command initializes a default site configuration.

            If title/subtitle are not provided, the command will ask the user for input.

            Once the site has been created, the `content:create` command can be used
            to create custom Content Types, such as Blog Posts.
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

        $projectDir = $this->getContainer()->getParameter('sculpin.project_dir');

        // Ensure we're operating on a clean slate
        if (!$this->ensureCleanSlate($projectDir, $output)) {
            $output->writeln('<error>This command can only be run in an empty folder.</error>');

            return self::PROJECT_FOLDER_NOT_EMPTY;
        }

        $title    = $input->getOption('title');
        $subTitle = $input->getOption('subtitle');
        $enablePosts = $input->getOption('posts');
        $disablePosts = $input->getOption('no-posts');

        $questionHelper = new QuestionHelper();

        $question = new Question('Title for your website: ', self::DEFAULT_TITLE);
        $title ??= $questionHelper->ask($input, $output, $question);

        $question = new Question('Sub-heading for your website: ', self::DEFAULT_SUBTITLE);
        $subTitle ??= $questionHelper->ask($input, $output, $question);

        $posts = false;
        if (!$enablePosts && !$disablePosts) {
            $question = new ChoiceQuestion(
                'Will your website have blog posts? ',
                ['y' => 'yes', 'n' => 'no (default)'],
                'n'
            );

            $posts = match ($questionHelper->ask($input, $output, $question)) {
                'y' => true,
                default => false,
            };
        } elseif ($enablePosts) {
            $posts = true;
        }

        $output->writeln('Project Directory: <info>' . $projectDir . '</info>');

        $output->writeln('Initializing <info>./app</info> and <info>./source</info> for Sculpin' . "\n");

        // Actions:

        // 1. Create default Kernel
        $this->createDefaultKernel($projectDir);

        // 2. Create default Site config files
        $this->createSiteKernelFile($projectDir, $posts);
        $this->createSiteConfigFile($projectDir, $title, $subTitle);

        // 3. Create source folder (with or without posts)
        $this->createSourceFolder($projectDir, $posts);

        // 4. Create a .gitignore file.
        $this->createGitignoreFile($projectDir);

        $output->writeln('<info>Success!</info>');
        $output->writeln(
            'Run "sculpin run" or "sculpin generate --watch --server --editor" to see your static site in action.'
        );
        $output->writeln('');

        if (!$posts) {
            $output->writeln(
                'Or, use the `sculpin content:create` command to create a custom Content Type, such as Blog Posts.'
            );
        }

        return self::SUCCESS;
    }

    private function ensureCleanSlate(string $projectDir, OutputInterface $output): bool
    {
        $fs = new Filesystem();
        if ($fs->exists($projectDir . '/app')) {
            $output->writeln('<info>/app folder exists.</info>');

            return false;
        }

        if ($fs->exists($projectDir . '/source')) {
            $output->writeln('<info>/source folder exists.</info>');

            return false;
        }

        return true;
    }

    private function createDefaultKernel(string $projectDir): void
    {
        $fs = new Filesystem();
        $fs->copy(__DIR__ . '/../Resources/init/app/SculpinKernel.php', $projectDir . '/app/SculpinKernel.php');
    }

    private function createSiteKernelFile(string $projectDir, bool $posts = false): void
    {
        $fs = new Filesystem();
        $src = __DIR__ . '/../Resources/init/app/config/'
            . ($posts ? 'sculpin_kernel_posts.yaml' : 'sculpin_kernel_no_posts.yaml');

        $fs->copy($src, $projectDir . '/app/config/sculpin_kernel.yaml');
    }

    private function createSiteConfigFile(
        string $projectDir,
        string $title,
        string $subTitle
    ): void {
        $this->template(
            __DIR__ . '/../Resources/init/app/config/sculpin_site.yaml',
            $projectDir . '/app/config/sculpin_site.yaml',
            ['title' => $title, 'subTitle' => $subTitle],
        );
    }

    private function createSourceFolder(string $projectDir, bool $posts = false): void
    {
        $fs = new Filesystem();

        $sourceDir = __DIR__ . '/../Resources/init/';
        $sourcePath = $sourceDir . ($posts ? 'source_with_posts' : 'source');

        $files = new Finder()->files()->ignoreVCS(true)->ignoreDotFiles(false)->in($sourcePath);

        foreach ($files as $file) {
            echo sprintf("Creating File: %s\n", $projectDir . '/source/' . $file->getRelativePathname());
            $fs->dumpFile(
                $projectDir . '/source/' . $file->getRelativePathname(),
                $file->getContents(),
            );
        }
    }

    private function createGitignoreFile(string $projectDir): void
    {
        $this->createFile(
            $projectDir . '/.gitignore',
            <<<EOT
            /output_*/
            /vendor/
            EOT,
        );
    }

    private function createFile(string $path, string $contents): void
    {
        $fs = new Filesystem();
        $fs->dumpFile($path, $contents);
    }

    private function template(string $src, string $dest, array $args): void
    {
        $fs = new Filesystem();
        $tpl = $fs->readFile($src);

        foreach ($args as $key => $value) {
            $tpl = str_replace('##' . $key . '##', $value, $tpl);
        }

        $fs->dumpFile($dest, $tpl);
    }
}
