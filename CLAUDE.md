# Flib'Up — mémoire projet

Extension WordPress de gestion de fenêtres pop-up, développée par Les Flibustiers.
Réponds et commente le code en français.

## Architecture

- `flib-up.php` — amorçage, constantes, autoloader PSR-4 maison (sans Composer).
- `includes/class-popup.php` — **source unique de vérité du schéma des champs** (`Popup::schema()`).
- `includes/class-plugin.php` — chef d'orchestre, instancie les modules.
- `admin/class-admin.php` — menu, assets admin et **sanitisation** (`Admin::sanitize_fields()`).
- `admin/class-meta-boxes.php` — interface à onglets de configuration d'une pop-up.
- `public/class-frontend.php` — collecte, shortcodes, rendu du balisage.
- `includes/class-blocks.php` — éditeur de blocs : conversion des anciennes pop-ups, style de
  bouton « Flib'Up », réglage blocs / classique, aperçu dans l'éditeur.
- `assets/js/editor-sidebar.js` — panneau « Réglages Flib'Up » (PluginSidebar, sans compilation) :
  il accueille le formulaire de la méta-boîte, dont les champs restent rattachés au formulaire
  d'origine par l'attribut HTML `form`. Tout nouveau réglage y apparaît donc sans rien ajouter.
- `flib-update/` — brique commune de mise à jour (ne pas modifier ici).

L'autoloader déduit le fichier du nom de classe : `FlibUp\Admin\Admin` → `admin/class-admin.php`,
`FlibUp\Frontend\Frontend` → `public/class-frontend.php`, tout le reste → `includes/`.

## Deux formats de contenu (depuis 1.3.0)

- **Format blocs** : le corps de la pop-up (titre, images, texte, boutons) est le `post_content`,
  composé dans Gutenberg et rendu par `flibup_render_block_content()`. Méta interne `_flibup_blocks`.
- **Format classique** (≤ 1.2.x, ou éditeur de blocs désactivé) : champs `visible_title`, `content`,
  `image_*`, `button_*` de la méta-boîte, rendus par `Frontend::render_popup()`.
- `Blocks::is_block_popup()` tranche : méta `_flibup_blocks` ou `post_content` non vide.
- Une pop-up classique est convertie **à sa première ouverture dans l'éditeur de blocs**, jamais en
  masse. Les anciens champs (`Blocks::legacy_keys()`) ne sont plus écrasés ensuite : ils servent de
  sauvegarde. Le balisage généré par `Blocks::build_markup()` doit rester valide pour l'éditeur
  (comparer avec la sortie `save` des blocs core si on le modifie).

## Règle absolue : ajouter un réglage

Tout nouveau réglage se déclare à **trois endroits**, sans exception :

1. `Popup::schema()` — la clé et sa valeur par défaut.
2. `Admin::sanitize_fields()` — la règle de sanitisation (`$clean['ma_cle'] = ...`).
3. `Meta_Boxes` — le champ de formulaire, nommé `flibup_ma_cle`.

Un champ absent de l'étape 2 est **silencieusement perdu à l'enregistrement**. Vérifie la
correspondance schéma / sanitisation après toute modification.

Selon l'usage, ajoute aussi la valeur à `Popup::css_vars()` (variable CSS inline) ou à
`Popup::to_frontend_config()` (configuration JSON lue par le JavaScript public).

## Conventions

- Standards de code WordPress, **indentation par tabulations**.
- PHP 8.1 minimum, WordPress 6.3 minimum.
- Toutes les chaînes visibles sont traduisibles, domaine `flib-up`.
- Échappement systématique en sortie (`esc_html`, `esc_attr`, `esc_url`) ; toute exception
  porte un commentaire `phpcs:ignore` justifié.
- JavaScript public en natif, **sans dépendance** (pas de jQuery côté front).
  jQuery est autorisé côté administration uniquement.
- Les valeurs personnalisables passent par des variables CSS définies en inline sur
  `.flibup-overlay`, jamais par du CSS généré à la volée.

## Publier une version

La version se met à jour à **quatre endroits** :

1. En-tête `Version:` dans `flib-up.php`
2. Constante `FLIBUP_VERSION` dans `flib-up.php`
3. `Stable tag:` dans `readme.txt`
4. Section `== Changelog ==` de `readme.txt`

Puis committer et pousser sur `main` : `.github/workflows/build.yml` vérifie que les
quatre numéros concordent, construit `flib-up.zip` (dossier racine `flib-up`) et crée
automatiquement le tag `vX.Y.Z` et la release s'ils n'existent pas encore.

## Mises à jour sur les sites

Brique commune des extensions Flibustiers, embarquée dans `flib-update/`
(source : dépôt `Flibustiers/flib-extensions`, `lib/wp/flib-update` ; ne pas la modifier ici,
la recopier avec `tools/sync-lib.sh`). L'en-tête `Update URI: https://github.com/Flibustiers/wp-flib-up`
relie l'extension au dépôt ; le jeton `FLIB_GITHUB_TOKEN` (wp-config.php) donne accès au dépôt privé.
La release doit contenir `flib-up.zip`.

## Vérifications avant commit

```bash
find . -name "*.php" -not -path "./.git/*" -exec php -l {} \;
node --check assets/js/public.js
node --check assets/js/admin.js
node --check assets/js/editor-sidebar.js
```

Et contrôler que chaque clé de `Popup::schema()` a bien une règle dans
`Admin::sanitize_fields()`, et inversement.

## À ne pas faire

- Ne jamais committer de token, clé d'API ou identifiant.
- Ne pas régénérer `languages/flib-up.pot` à la main : utiliser `wp i18n make-pot`.
- Ne pas remplacer l'autoloader maison par Composer sans en discuter.
