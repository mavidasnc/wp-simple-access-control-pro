# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Contesto

Plugin WordPress che limita l'accesso a singoli contenuti e a singoli blocchi in base al ruolo, con form di login inline, registro accessi e supporto multisite. PHP 8.1+, WordPress 6.4+.

- **Prima di modificare il codice carica la skill `wp-simple-access-control`** (`.claude/skills/wp-simple-access-control/SKILL.md`): contiene le procedure passo-passo (nuovo servizio, impostazione, attributo blocco, colonna del log, esito, stringhe tradotte) e l'elenco completo delle trappole già incontrate. Questo file non la ripete.
- `wp-simple-access-control-prompt.md` è la specifica originale del progetto (vincoli, criteri di accettazione, roadmap).
- `README.md` documenta comportamento, impostazioni e hook pubblici: va aggiornato quando cambiano.

## Comandi

```bash
composer install && npm install
npm run build                 # entry: editor, frontend, admin, editor-canvas → build/
npm run start                 # watch
composer lint                 # PHPCS (WordPress + Extra + Docs) + PHPStan livello 6
composer phpcs -- src/Frontend/Gate.php   # PHPCS su un singolo file
composer phpcbf               # fix automatici PHPCS
npm run lint:js && npm run lint:css
npx wp-env start              # http://localhost:8888 (admin / password)
npx wp-env run cli wp <cmd>   # WP-CLI nel container
npm run env:multisite -- start   # multisite su :8892, dalla radice del repo
npm run i18n:pot && npm run i18n:po   # poi tradurre il .po it_IT, quindi i18n:mo e i18n:json
```

**Non ci sono test automatici** (PHPUnit/Jest esclusi per scelta in questa fase). La verifica si fa in wp-env con script usa e getta via `wp eval-file` (vedi la skill). `vendor/` e `build/` non sono versionati: senza `composer install` il plugin mostra solo un avviso admin.

## Architettura

- **Bootstrap**: `wp-simple-access-control.php` definisce le costanti `WPSAC_*`, carica l'autoload PSR-4 (`WPSimpleAccessControl\` → `src/`) e su `plugins_loaded` chiama `Plugin::boot()`. Attivazione → `Schema::activate()` (anche network-wide); disattivazione → `LogRetention::unschedule()`.
- **Container e servizi**: `Plugin::boot()` registra factory lazy in `Infrastructure\Container` e invoca `register()` su ogni servizio. Ogni servizio aggancia i propri hook nel suo `register()`: non esiste un registro centrale degli hook, quindi per capire chi reagisce a un hook serve un grep su `src/`.
- **Una sola decisione di accesso**: `Domain\AccessPolicy` (`check()` per i contenuti, `can_view_block()` per i blocchi). Tutte le superfici la riusano: `Frontend\Gate` (pagina), `RestGate`, `FeedGate`, `LoopGate` (archivi), `Blocks\BlockVisibility`/`ExcerptGuard`. Le superfici diverse dalla pagina passano da `Frontend\ContentAccess`, che carica le regole attive con una sola query per richiesta.
- **Fonte di verità**: la tabella `{prefix}wpsac_access_rules`. I meta `_wpsac_*` esistono solo come ponte con il pannello Gutenberg e vengono copiati nella tabella da `Admin\BlockEditor\RuleSynchronizer` su `wp_after_insert_post` (non `save_post`: col block editor i meta arrivano dopo).
- **Blocchi**: la visibilità per blocco vive negli attributi `wpsac*` del commento di blocco (registrati sia in PHP sia in `src/js/editor/blocks/constants.js`, con nomi e default identici) ed è applicata su `render_block`; non usa la tabella delle regole.
- **Schema DB**: tabelle per sito (`wpsac_access_rules`, `wpsac_access_logs`, date UTC). Cambi di schema = modifica in `Schema::install()` + incremento di `Schema::DB_VERSION`; `Migrations::maybe_upgrade()` riesegue `dbDelta` al boot.
- **JS editor**: un solo bundle `build/editor.js` (pannello documento + controlli per blocco + store). I pacchetti `@wordpress/*` sono external forniti da WordPress, non dipendenze npm. I file con JSX usano estensione `.js` (`wp i18n make-json` ignora i `.jsx`); ogni nuovo file JS con stringhe va aggiunto a `tools/i18n-map.json`.
- **SCSS**: BEM rigoroso, un blocco per file in `src/scss/{frontend,editor,admin}/`. Gli stili visibili nel canvas dell'editor (iframe) stanno nell'entry `editor-canvas`, caricata con `enqueue_block_assets`.
- **Template**: `templates/*.php` ricevono `$args` già pronti da `Support\Template` e fanno solo escaping; il tema può sovrascriverli in `wp-simple-access-control/`.

## Convenzioni specifiche (prevalgono sul CLAUDE.md globale)

- **Metodi di classe in `snake_case`** (stile WordPress, es. `find_enabled()`, `can_view_block()`), non camelCase: seguire il codice esistente. Le classi sono PascalCase in file PSR-4 (`src/Area/NomeClasse.php`), non `class-*.php`.
- `declare(strict_types=1);` in ogni file PHP. Prefissi `wpsac_` / `WPSAC_` / `wpsac-`, text domain `wp-simple-access-control`.
- Commenti in italiano; **stringhe traducibili e README in inglese** (mai testo italiano nel sorgente: l'italiano sta in `languages/*.po`).
- Commit in inglese, Conventional Commits. `CHANGELOG.md` (Keep a Changelog, in italiano) sotto `## [Unreleased]`.
- I callback su filtri come `the_content` e `get_the_excerpt` devono tollerare argomenti mancanti o `null` (parametri `mixed`, cast): un TypeError lì è un fatal su una pagina protetta.
- Per escludere contenuti da una query usare sempre `ContentAccess::exclude_from_query()`: `post__in` vince su `post__not_in` e la REST mappa `?include=` su `post__in`.

## Attenzione in wp-env

- **Mai `wp plugin uninstall wp-simple-access-control`**: cancella la cartella montata, cioè il repository.
- In Git Bash, `wp-env run` richiede `MSYS_NO_PATHCONV=1`.
- Ogni login di prova conta per il rate limiter: azzerare con `npx wp-env run cli wp transient delete --all`.
