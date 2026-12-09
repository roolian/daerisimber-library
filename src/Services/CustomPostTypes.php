<?php

namespace Daerisimber\Services;


use Daerisimber\Config;

class CustomPostTypes
{
    public function __construct()
    {
        add_action('init', [$this, 'create_custom_types']);
        add_filter('use_block_editor_for_post_type', [$this, 'remove_block_editor'], 10, 2);
    }

    public function create_custom_types()
    {
        foreach (Config::get('custom_post_types.post_types', []) as $key => $value) {
            if(!empty($value['auto_labels'])) {
                $value['labels'] = $this->generateLabels($value);
            }

            register_post_type($key, $value);
        }

        foreach (Config::get('custom_post_types.taxonomies', []) as $key => $value) {
            if(!empty($value['auto_labels'])) {
                $value['labels'] = $this->generateLabels($value);
            }
            register_taxonomy($key, [], $value);
        }

        // Post types are registered before the taxonomies they declare, which WordPress ignores:
        // link them now that the taxonomies exist
        foreach (Config::get('custom_post_types.post_types', []) as $key => $value) {
            foreach ($value['taxonomies'] ?? [] as $taxonomy) {
                register_taxonomy_for_object_type($taxonomy, $key);
            }
        }
    }

    public function remove_block_editor($current_status, $post_type)
    {
        foreach (Config::get('custom_post_types.remove_block_editor', []) as $post_type_slug) {
            if ($post_type === $post_type_slug) {
                return false;
            }
        }

        return $current_status;
    }

    public static function generateLabels(array $data)
    {
        $plural = mb_strtolower($data['auto_labels']['plural']);
        $singular = isset($data['auto_labels']['singular']) ? mb_strtolower($data['auto_labels']['singular']) : $plural;
        $gender = isset($data['auto_labels']['gender']) ? strtolower($data['auto_labels']['gender']) : 'm';

        // "l'" and "nouvel" before a vowel; a word starting with "h" only elides when "elision" is true
        // ("l'hôtel" but "le héros"), and "elision" => false turns it off
        $elision = $data['auto_labels']['elision'] ?? (bool) preg_match('/^[aeiouàâäéèêëîïôöùûüœæ]/u', $singular);

        $all = 'Tous';
        $one = 'un';
        $the = $elision ? "l'" : 'le ';
        $new = $elision ? 'Nouvel' : 'Nouveau';
        $find = 'trouvé';
        if ($gender === "f") {
            $all = "Toutes";
            $one = "une";
            $the = $elision ? "l'" : 'la ';
            $new = "Nouvelle";
            $find = "trouvée";
        }

        return  [
            'name' => self::ucfirst($plural),
            'singular_name' => self::ucfirst($singular),
            'all_items' => $all . ' les ' . $plural,
            'add_new' => 'Ajouter',
            'add_new_item' => 'Ajouter ' . $one . ' ' . $singular,
            'edit' => 'Modifier',
            'edit_item' => 'Modifier ' . $the . $singular,
            'new_item' => $new . ' ' . $singular,
            'view_item' => 'Voir ' . $the . $singular,
            'search_items' => 'Rechercher ' . $one . ' ' . $singular,
            'not_found' =>  'Non ' . $find,
            'not_found_in_trash' => 'Non ' . $find . ' dans la corbeille',
            'parent_item_colon' => ''
        ];
    }

    /**
     * ucfirst() for multibyte strings: "événements" => "Événements"
     */
    private static function ucfirst(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

}
