<?php

namespace Daerisimber\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

class CreateModuleCommand extends Command
{
    protected function configure()
    {
        $this
            ->setName('module:create')
            ->setDescription('Create a new module.')
            ->setHelp('This command creates a module class in src/modules, optionally with a custom post type, and activates it in src/config/app.php.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $io = new SymfonyStyle($input, $output);
        $helper = $this->getHelper('question');

        $moduleName = $this->studly((string) $helper->ask($input, $output, new Question('Please enter the name of the module (e.g. Events): ')));

        if ($moduleName === '') {
            $io->error('Module name cannot be empty');
            return Command::FAILURE;
        }

        $modulePath = ROOT_THEME_DIR . '/src/modules/' . $moduleName;

        if (is_dir($modulePath)) {
            $io->error('Module already exists');
            return Command::FAILURE;
        }

        $postType = null;

        if ($helper->ask($input, $output, new ConfirmationQuestion('Register a custom post type? (y/N) ', false))) {
            $defaultSlug = substr(strtolower($moduleName), 0, 20);
            $slug = (string) $helper->ask($input, $output, new Question("Post type slug [$defaultSlug]: ", $defaultSlug));

            // WordPress post type keys: lowercase letters, numbers, dashes and underscores, 20 characters max
            if (!preg_match('/^[a-z0-9_-]{1,20}$/', $slug)) {
                $io->error('Post type slug must be 1 to 20 lowercase letters, numbers, dashes or underscores');
                return Command::FAILURE;
            }

            $plural = trim((string) $helper->ask($input, $output, new Question('Plural label (e.g. Événements): ')));

            if ($plural === '') {
                $io->error('Plural label cannot be empty');
                return Command::FAILURE;
            }

            $singular = trim((string) $helper->ask($input, $output, new Question("Singular label [$plural]: ", $plural)));

            $genderQuestion = new ChoiceQuestion('Grammatical gender of the labels (m: un/le, f: une/la)', ['m', 'f'], 0);
            $genderQuestion->setErrorMessage('Gender %s is invalid.');
            $gender = $helper->ask($input, $output, $genderQuestion);

            $icon = (string) $helper->ask($input, $output, new Question('Dashicon [dashicons-admin-post]: ', 'dashicons-admin-post'));

            $postType = compact('slug', 'plural', 'singular', 'gender', 'icon');
        }

        mkdir($modulePath, 0755, true);
        file_put_contents($modulePath . '/' . $moduleName . 'Module.php', $this->moduleClass($moduleName, $postType));

        $class = 'Theme\\Modules\\' . $moduleName . '\\' . $moduleName . 'Module';

        if ($helper->ask($input, $output, new ConfirmationQuestion('Activate the module in src/config/app.php? (Y/n) ', true))) {
            if ($this->registerInAppConfig($class)) {
                $io->text('Module activated in src/config/app.php');
            } else {
                $io->warning("Could not find the modules list in src/config/app.php, add this line to it:\n" . $class . '::class,');
            }
        }

        $io->success('Module created successfully at ' . $modulePath);

        return Command::SUCCESS;
    }

    /**
     * "mes événements" => "MesEvenements"
     */
    private function studly(string $text): string
    {
        $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
        $words = preg_split('~[^A-Za-z0-9]+~', (string) $text, -1, PREG_SPLIT_NO_EMPTY);
        $name = implode('', array_map('ucfirst', $words));

        // A class name cannot start with a digit
        return preg_replace('~^[0-9]+~', '', $name);
    }

    private function moduleClass(string $moduleName, ?array $postType): string
    {
        if ($postType === null) {
            return <<<EOT
<?php

namespace Theme\Modules\\$moduleName;

use Daerisimber\Modules\BaseModule;

class {$moduleName}Module extends BaseModule
{
    public function __construct()
    {
        // Load this module's ACF field groups from its acf-json/ folder
        \$this->registerAcfPaths();
    }
}

EOT;
        }

        $slug = var_export($postType['slug'], true);
        $plural = var_export($postType['plural'], true);
        $singular = var_export($postType['singular'], true);
        $gender = var_export($postType['gender'], true);
        $icon = var_export($postType['icon'], true);

        return <<<EOT
<?php

namespace Theme\Modules\\$moduleName;

use Daerisimber\Modules\BaseModule;
use Daerisimber\Services\CustomPostTypes;

class {$moduleName}Module extends BaseModule
{
    public static \$post_type = $slug;

    public function __construct()
    {
        \$labels = CustomPostTypes::generateLabels([
            'auto_labels' => [
                'plural' => __($plural, 'daerisimber'),
                'singular' => __($singular, 'daerisimber'),
                'gender' => $gender,
            ],
        ]);

        \$this->registerPostType(self::\$post_type, \$labels, [
            'menu_icon' => $icon,
        ]);
    }
}

EOT;
    }

    /**
     * Append the module class to the "modules" list of src/config/app.php
     */
    private function registerInAppConfig(string $class): bool
    {
        $file = ROOT_THEME_DIR . '/src/config/app.php';
        $config = is_file($file) ? file_get_contents($file) : false;

        if ($config === false || !preg_match("/(['\"]modules['\"]\s*=>\s*\[)(.*?)(\n([ \t]*)\])/s", $config, $matches, PREG_OFFSET_CAPTURE)) {
            return false;
        }

        if (str_contains($matches[2][0], $class . '::class')) {
            return true;
        }

        $items = rtrim($matches[2][0]);
        if ($items !== '' && !str_ends_with($items, ',')) {
            $items .= ',';
        }

        $replacement = $matches[1][0] . $items . "\n" . $matches[4][0] . '    ' . $class . '::class,' . $matches[3][0];
        $config = substr_replace($config, $replacement, $matches[0][1], strlen($matches[0][0]));

        return file_put_contents($file, $config) !== false;
    }
}
