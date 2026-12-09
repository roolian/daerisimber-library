<?php

namespace Daerisimber\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

class CreateBlockCommand extends Command
{
    protected static $defaultName = 'block:create';

    protected function configure()
    {
        $this
            ->setDescription('Create a new block.')
            ->setHelp('This command allows you to create a new block...');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $io = new SymfonyStyle($input, $output);
        $helper = $this->getHelper('question');

        $question = new Question('Please enter the name of the block: ');
        $blockName = $helper->ask($input, $output, $question);

        if (empty($blockName)) {
            $io->error('Block name cannot be empty');
            return Command::FAILURE;
        }

        $categories = [
            'Layout' => 'drs_layout',
            'Component' => 'drs_component',
            'Query' => 'drs_query',
        ];

        $question = new ChoiceQuestion(
            'Please select the block category',
            [...array_keys($categories), 'Module'],
            0
        );
        $question->setErrorMessage('Category %s is invalid.');

        $categoryName = $helper->ask($input, $output, $question);
        $categoryKey = $categories[$categoryName] ?? null;
        $categorySlug = strtolower($categoryName);

        $slug = $this->slugify($blockName);

        if ($categoryName === 'Module') {
            $modulesPath = ROOT_THEME_DIR . '/src/modules';
            $modules = array_values(array_filter(glob($modulesPath . '/*'), 'is_dir'));
            $modules = array_map('basename', $modules);

            if (empty($modules)) {
                $io->error('No modules found in src/modules');
                return Command::FAILURE;
            }

            $moduleQuestion = new ChoiceQuestion(
                'Please select the module',
                $modules,
                0
            );
            $moduleQuestion->setErrorMessage('Module %s is invalid.');
            $moduleName = $helper->ask($input, $output, $moduleQuestion);

            $blockPath = ROOT_THEME_DIR . '/src/modules/' . $moduleName . '/blocks/' . $slug;

            // Module blocks go in one of the registered inserter categories
            $categoryQuestion = new ChoiceQuestion(
                'Please select the inserter category',
                array_keys($categories),
                2
            );
            $categoryQuestion->setErrorMessage('Category %s is invalid.');
            $categoryKey = $categories[$helper->ask($input, $output, $categoryQuestion)];
        } else {
            $blockPath = ROOT_THEME_DIR . '/src/blocks/' . $categorySlug . '/' . $slug;
        }

        if (is_dir($blockPath)) {
            $io->error('Block already exists');
            return Command::FAILURE;
        }

        $modelQuestion = new ConfirmationQuestion('Create a PHP model class for this block? (y/N) ', false);
        $withModel = $helper->ask($input, $output, $modelQuestion);

        $namespace = $this->detectNamespace();

        mkdir($blockPath, 0755, true);

        $this->createBlockJson($blockPath, $blockName, $slug, $categoryKey, $namespace);
        if ($withModel) {
            $this->createBlockModel($blockPath, $slug);
        }
        $this->createTwigTemplate($blockPath, $blockName, $slug);
        $this->createAcfJson($blockPath, $blockName, $slug, $namespace);

        $io->success('Block created successfully at ' . $blockPath);

        return Command::SUCCESS;
    }

    private function slugify($text)
    {
        $text = preg_replace('~[^\pL\d]+~u', '-', $text);
        $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
        $text = preg_replace('~[^-\w]+~', '', $text);
        $text = trim($text, '-');
        $text = strtolower($text);

        if (empty($text)) {
            return 'n-a';
        }

        return $text;
    }

    /**
     * Block namespace used by the theme's existing blocks (most frequent), "daeris" by default
     */
    private function detectNamespace(): string
    {
        $counts = [];
        $directory = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(ROOT_THEME_DIR . '/src', \FilesystemIterator::SKIP_DOTS));

        foreach ($directory as $file) {
            if ($file->getFilename() !== 'block.json') {
                continue;
            }
            $name = json_decode((string) file_get_contents($file->getPathname()), true)['name'] ?? '';
            if (str_contains($name, '/')) {
                $namespace = explode('/', $name)[0];
                $counts[$namespace] = ($counts[$namespace] ?? 0) + 1;
            }
        }

        if (empty($counts)) {
            return 'daeris';
        }

        arsort($counts);

        return array_key_first($counts);
    }

    private function createBlockJson($path, $name, $slug, $category, $namespace)
    {
        $content = json_encode([
            'apiVersion' => 3,
            'name' => $namespace . '/' . $slug,
            'title' => $name,
            'description' => $name,
            'category' => $category,
            'icon' => 'admin-comments',
            'keywords' => [$slug],
            'acf' => [
                'blockVersion' => 3,
            ],
            'supports' => [
                'align' => false,
                'jsx' => false,
            ],
            'example' => [
                'attributes' => [
                    'mode' => 'preview',
                    'data' => [
                        'is_preview' => true,
                    ],
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        file_put_contents($path . '/block.json', $content);
    }

    private function createTwigTemplate($path, $name, $slug)
    {
        $content = <<<EOT
{#
/**
 * Block Name: $name
 */
#}

<div id="{{ id }}" class="{{ class }}">
    {{ fields.title }}
</div>

EOT;
        file_put_contents($path . '/' . $slug . '.twig', $content);
    }

    private function createBlockModel($path, $slug)
    {
        $className = str_replace('-', '', ucwords($slug, '-')) . 'BlockModel';
        
        $content = <<<EOT
<?php

use Daerisimber\Services\Plugins\ACF\BlockModel;

class $className extends BlockModel
{
    public function before_render(): void
    {
        // Prepare data for the template, e.g. \$this->timber_context['items'] = [];
    }
}

EOT;
        file_put_contents($path . '/' . $className . '.php', $content);
    }

    private function createAcfJson($path, $name, $slug, $namespace)
    {
        $groupKey = 'group_' . uniqid();
        $fieldKey = 'field_' . uniqid();

        $content = json_encode([
            'key' => $groupKey,
            'title' => $name,
            'fields' => [
                [
                    'key' => $fieldKey,
                    'label' => 'Title',
                    'name' => 'title',
                    'type' => 'text',
                    'instructions' => '',
                    'required' => 0,
                    'conditional_logic' => 0,
                    'wrapper' => [
                        'width' => '',
                        'class' => '',
                        'id' => '',
                    ],
                    'default_value' => '',
                    'placeholder' => '',
                    'prepend' => '',
                    'append' => '',
                    'maxlength' => '',
                ],
            ],
            'location' => [
                [
                    [
                        'param' => 'block',
                        'operator' => '==',
                        'value' => $namespace . '/' . $slug,
                    ],
                ],
            ],
            'menu_order' => 0,
            'position' => 'normal',
            'style' => 'default',
            'label_placement' => 'top',
            'instruction_placement' => 'label',
            'hide_on_screen' => '',
            'active' => true,
            'description' => '',
            'modified' => time(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        file_put_contents($path . '/acf.json', $content);
    }
}
