# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.6.0] - 2026-12-09

### Added
- `BaseModule::registerTaxonomy($taxonomy, $post_types, $labels, $args)`: registers a module taxonomy attached to its post types. ACF field groups for a module taxonomy are saved in the module's `acf-json/` folder (dev only), like its post types.

### Fixed
- Taxonomies listed in a config post type's `taxonomies` (`custom_post_types.php`) were not attached to it, because post types are registered before taxonomies: no taxonomy menu or meta box in the admin. They are now attached after registration. Existing themes get the fix with the update, without changes.

## [1.5.1] - 2026-12-09

### Fixed
- French labels from `auto_labels` (`CustomPostTypes::generateLabels()`):
  - accented first letters are lowercased inside sentences ("Tous les événements", not "Tous les Événements") and uppercased in titles;
  - elision before a vowel: "Modifier l'article", "Voir l'image", "Nouvel événement".
- Labels of post types whose names start with a consonant are unchanged.

### Added
- `auto_labels.elision`: `true` to elide before a mute h ("l'hôtel", "Nouvel hôtel"), `false` to never elide. By default, only words starting with a vowel are elided.

### Notes
- ACF PRO 6.8.1 to 6.8.11 trigger a PHP 8.5 deprecation ("Using null as an array offset", `class-acf-data.php` line 159) when rendering blocks without data. Fixed in ACF PRO 6.8.12: update the plugin in each site.

## [1.5.0] - 2026-12-09

### Added
- `module:create` command: creates `src/modules/{Name}/{Name}Module.php` extending `BaseModule`, optionally with a custom post type (French labels from `CustomPostTypes::generateLabels()`), and adds it to the `modules` list of `src/config/app.php`. To use it in an existing theme, add `Daerisimber\Console\CreateModuleCommand::class` to the `commands` list of `src/config/app.php`.

### Fixed
- `block:create`: module choices are numbered without gaps (a file in `src/modules` left a missing index).

## [1.4.0] - 2026-12-09

### Changed
- `block:create` now generates blocks that follow the theme conventions:
  - block namespace taken from the theme's existing blocks (most frequent), `daeris` by default;
  - `block.json` with `apiVersion: 3`, ACF `blockVersion: 3`, `supports` (`align`, `jsx` off) and an editor `example`; no more `renderTemplate`, which the library ignores;
  - a short Twig template using `id`, `class` and `fields`;
  - the PHP model is optional (asked, no by default) and no longer exposes the server path;
  - module blocks ask for a registered inserter category instead of the unregistered `drs_module`.
- Existing blocks are not affected.

## [1.3.4] - 2026-12-09

### Fixed
- `Customizer`: no more `foreach()` warning on every page when the theme has no `customizer.customize_register` config.

### Changed
- `BaseModule` only writes module ACF JSON files in dev environments (`development`, `local`), like block field groups. A file written on a production server was not in git and was overwritten by the next deploy. Field group changes made in production admin must now be made locally and committed.

## [1.3.3] - 2026-12-09

### Fixed
- Saving an ACF post type, taxonomy or options page threw a `TypeError` in `BlockFinder` (no `location` key). These now keep ACF's default JSON file name and path.
- A field group for a block from another namespace with the same name as a theme block (e.g. `other/hero`) was saved into the theme block's `acf.json`, overwriting its fields. Only groups whose block name matches the theme block's `block.json` name are saved in the block folder now.
- Field groups without location rules or for unknown blocks no longer raise warnings or get an empty save path. Same guard in `OptionPage`.

## [1.3.2] - 2026-12-09

### Fixed
- `view:publish` copied views to `theme/views`, which Timber does not read in `src/` themes, so published views were silently ignored. It now targets `src/views` for `src/` themes and keeps `theme/views` for the legacy `theme/` layout.

## [1.3.1] - 2026-12-09

### Fixed
- `BlockModel`: one instance renders every block of a type, and state leaked from one render to the next. `is_thumbnail` stayed `true` after the first block without fields, and `timber_context` keys set by `before_render()` in one block showed up in the following ones. Each render now starts from the context left by the constructors (so `variant_path` is kept) with `is_thumbnail` reset.

## [1.3.0] - 2026-12-09

### Changed
- Dev assets (Vite HMR) are now loaded only when a `hot` file exists at the theme root, written by the Vite dev server with its URL. Without it, production assets from the manifest are always used.
- `vite.json` `environment` is no longer read, so a theme deployed with `"environment": "development"` no longer loads its assets from `localhost`.

### Upgrade notes
- Production sites: nothing to do.
- Local development on existing themes: to keep HMR, make the Vite dev server write its URL (e.g. `http://localhost:3000`) to a `hot` file at the theme root while running, remove it on exit, and add `/hot` to `.gitignore`. See `vite.config.js` in the daerisimber theme. Without it, the local site uses the built `dist/` assets.

## [1.2.7] - 2026-12-09

### Fixed
- Restore the 1.2.3 default `layout/base/header.twig`: the mobile menu added in 1.2.4 called `display_icon()`, which only exists in themes with the Icons module, and relied on Alpine and theme Tailwind classes. Themes that want the mobile menu ship their own `header.twig`.
- `allowed_block_types_all` filter no longer changes anything when `site.blocks_blacklist` is empty, and now removes blacklisted blocks from an existing allowed list instead of replacing it.

### Notes
- Since 1.2.5, `BlockModel::render()` is declared `render(array $block, string $content = '', bool $is_preview = false, int $post_id = 0, ?\WP_Block $wp_block = null, array|false $context = [])`, because ACF passes `false` as context when a block has none. A theme block model that overrides `render()` must use a compatible signature (typing `$context` as `array` causes a fatal error). Overriding `before_render()` or `custom_construct()` is unaffected.

## [1.2.6] - 2026-11-19

### Changed
- Allow phlak/config ^10.0 (fixes PHP 8.4+ implicitly nullable parameter deprecations)

## [1.2.5] - 2026-11-04

### Fixed
- PHP 8.4+ deprecation on `BlockModel::render()` implicitly nullable `$wp_block`
- `BlockModel::render()` no longer fails when ACF passes `false` as block context

## [1.2.4] - 2026-11-04

### Added
- Mobile menu in base header layout
- `site.blocks_blacklist` config to remove block types from the editor
- `site.themes_remove_supports` config to remove theme supports
- `site.should_load_remote_block_patterns` config
- `is_thumbnail` flag in block context when rendering block previews

### Changed
- BlockModel throws an exception when block.json is unreadable or invalid

## [1.2.2]

### Added
Add dedicated admin js file
Read dist var from vite.json

## [1.2.0] - 2026-01-05

### Changed
- Updated to support iframe editor with apiVersion 3 for Gutenberg blocks

## [1.1.6] - 2026-01-05

### Added
- Initial library release for Daerisimber theme
- Timber 2.2+ integration
- PSR-4 autoload for `Daerisimber\` namespace
- Phlak Config 8.0 for configuration management
- Services architecture (Assets, Blocks, etc.)
- Base models and helpers for theme development
- Symfony Console 6.4 for CLI tools
- Timber Dump Extension for debugging
