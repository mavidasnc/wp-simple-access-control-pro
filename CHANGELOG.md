# Changelog

Tutte le modifiche rilevanti a questo progetto sono documentate in questo file.

Il formato segue [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) e il progetto aderisce al [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.2.1] - 2026-12-18

### Changed

- Card della griglia dell'area riservata: ogni file è un pulsante a tutta larghezza con l'icona del tipo di file (dashicons ricavate dall'estensione: archivio, PDF, documento, testo, foglio di calcolo, immagine, video, audio, programma) e, se il file si chiama come l'elemento, l'etichetta "Download" al posto del titolo ripetuto (il nome del file resta per gli screen reader, in `.screen-reader-text`); le categorie con lo stesso nome dell'elemento non vengono più mostrate. Nuove chiavi `label` e `icon` nei file passati ai template `reserved-card` e `reserved-item` (anche la pagina dell'elemento mostra l'icona).

### Fixed

- Tipo e peso dei file (card e pagina dell'elemento) in grigio scuro (`--wpsac-muted`) invece che con `opacity: .7`, che con un colore di accento chiaro scendeva sotto il contrasto minimo AA.

## [0.2.0] - 2026-12-18

### Added

- **Area riservata (modulo opzionale, fase 1 — fondamenta)**: impostazione `reserved_area_enabled` (spenta per default); menu di primo livello "Reserved area" con la pagina di configurazione (app React: tipologie utente con campi extra del form, tipi di contenuto, impostazioni generali, import/export JSON); endpoint `wpsac/v1/reserved-area/config` (GET/PUT, solo `manage_options`) con validazione unica in `ConfigSanitizer`; opzioni `wpsac_user_types`, `wpsac_content_types`, `wpsac_ra_general`; azione `wpsac_reserved_area_config_saved` e filtro `wpsac_reserved_area_validate_config`.
- **Area riservata, fase 2 — tipi di contenuto e visibilità**: un CPT `wpsac_{slug}` per ogni tipo di contenuto (sotto il menu "Reserved area", escluso dalla ricerca, senza archivio, con tassonomia opzionale non pubblica); visibilità predefinita per tipologia utente con override per singolo elemento dal pannello "Access control" (un elemento riservato non diventa mai pubblico); esclusione dalle sitemap (core, Yoast SEO, Rank Math), dai feed anche con `?post_type=` e `noindex` sulle pagine degli elementi; rigenerazione delle regole di rewrite solo quando cambiano gli slug.
- **Area riservata, fase 3 — tipologie utente e approvazione**: un ruolo `wpsac_{slug}` per tipologia (creato, rinominato e rimosso col salvataggio della configurazione; una tipologia con utenti si elimina solo indicando dove spostarli); stati `pending` / `approved` / `rejected` (user meta `_wpsac_status`, assente = approvato) con il ruolo assegnato solo all'approvazione; colonne Tipologia, Approvazione e campi extra nell'elenco utenti, viste "In attesa" / "Rifiutati", azioni di gruppo e di riga Approva / Rifiuta, voce "Pending users" con contatore; sezione "Reserved area" nel profilo; utenti delle tipologie riservate tenuti fuori da wp-admin e senza admin bar (`wpsac_admin_lockout_redirect`), con redirect dopo il login alla pagina della tipologia.
- **Area riservata, fase 4 — registrazione ed email**: blocco "Registration form" (una tipologia per blocco, campi base + campi extra, consenso privacy salvato con data e URL dell'informativa, errori per campo con Post/Redirect/Get); anti-spam con honeypot, time-trap firmato e limite di 5 registrazioni per IP all'ora (`wpsac_registration_rate_limit`); utenti creati senza ruolo e in attesa (approvazione manuale) o con il ruolo della tipologia (automatica), senza le email standard di WordPress; email di notifica in testo semplice (nuova registrazione agli amministratori e ai destinatari extra, ricevuta, benvenuto, approvazione, rifiuto) con oggetto e testo modificabili e segnaposto, filtri `wpsac_email_texts` e `wpsac_email`; scheda "Emails" e pagina di login nella configurazione; blocco "Login form" con redirect alla pagina corrente, alla pagina della tipologia o a una pagina scelta (`wpsac_login_redirect`); azione `wpsac_user_registered`; filtro `wpsac_page_id` per le pagine scelte nella configurazione.
- **Area riservata, fase 5 — file e download protetti**: pannello "Files" nell'editor degli elementi (file singolo, più file, video YouTube/Vimeo o caricato; meta `_wpsac_file`, `_wpsac_files`, `_wpsac_video`); al salvataggio i file scelti (con anteprime e originale delle immagini) si spostano in `uploads/wpsac-protected/`, chiusa da `.htaccess`, con avviso in amministrazione se la cartella risulta raggiungibile; endpoint `/{base}/{elemento}/{allegato}/` e `/{base}/{elemento}/all/` (ZIP senza ricompressione, con limite di dimensione) che riusa la decisione di accesso della pagina, accetta solo allegati dell'elemento, supporta HEAD e Range (206/416) e l'invio con X-Sendfile o X-Accel-Redirect; ospiti mandati al login, utenti senza permesso 403; pagina dell'allegato in 404, file protetti esclusi da `wp/v2/media` per chi non gestisce i media, `wp_get_attachment_url()` verso l'endpoint.
- **Area riservata, fase 6 — griglia, dashboard, account**: blocco "Reserved content grid" (card con immagine, descrizione, categorie, download, "Scarica tutto" e video; filtro per categoria e paginazione; solo gli elementi visibili all'utente; agli ospiti form di login, messaggio o niente); blocco "Reserved area dashboard" (saluto, tipologia, sezioni con il numero di elementi accessibili e link alla pagina della sezione); blocco "My account" (profilo e campi extra, cambio email con password, cambio password che chiude le altre sessioni, cancellazione dell'account con conferma, non disponibile a chi gestisce contenuti; azione `wpsac_account_deleted`); video e file in fondo alla pagina di ogni elemento; nuovi template `reserved-grid`, `reserved-card`, `reserved-item`, `reserved-dashboard`, `reserved-account` e il parziale `reserved-field` condiviso dai form.
- **Area riservata, fase 7 — multilingua e documentazione**: integrazione WPML (pagine della configurazione nella lingua corrente con `wpml_object_id`, etichette di tipologie, campi e tipi di contenuto ed email personalizzate registrate in String Translation e tradotte sul frontend, CPT traducibili, regole riallineate quando WPML copia i meta), `wpml-config.xml` per i meta `_wpsac_*`; email all'utente nella lingua della pagina in cui si è registrato (`switch_to_user_locale()`); filtro `wpsac_config_string`; traduzione italiana completa delle nuove stringhe; README (sezione "Reserved area", regole nginx, hook) e skill aggiornati.
- **Registro accessi**: nuova colonna `object_id` (schema 1.1.0) con il file scaricato, mostrata come colonna "File" e nell'export CSV; esiti `download_granted` / `download_denied` (un solo record per download, anche con le richieste Range dei video).
- **Blocco del login** per utenti in attesa o rifiutati (wp-login.php, form del plugin, XML-RPC, application password), attivo anche con l'area riservata spenta; il rifiuto chiude le sessioni aperte. Nuovi esiti del registro: `login_pending`, `login_rejected`, `user_approved`, `user_rejected` (più quelli di download e registrazione usati nelle fasi successive). Azioni `wpsac_user_approved` e `wpsac_user_rejected`.
- Filtri `wpsac_effective_rule` (regola da applicare a un contenuto, usata da Gate, REST, feed e archivi), `wpsac_hidden_ids`, `wpsac_editor_data` e `wpsac_reserved_post_type_args`.

- **Formati di file aggiuntivi** per l'area riservata: in "Configurazione > Generali" si scelgono le estensioni che WordPress non accetta (es. exe, msi, cab). Possono caricarle solo editor e amministratori; i formati eseguibili dal server o dal browser (php, html, js, svg e simili) sono sempre rifiutati.
- **Invio dei file con LiteSpeed** (`X-LiteSpeed-Location`) tra le modalità di "Invio dei file": LiteSpeed tronca a 2 GB le risposte generate da PHP.

### Changed

- Il plugin si chiama **WP Simple Access Control Pro**, autore Mavida, repository `mavidasnc/wp-simple-access-control-pro`. Cartella, slug e text domain restano `wp-simple-access-control`: chi lo ha già installato lo aggiorna sovrascrivendo i file.
- Blocco "Reserved content grid": il filtro mostra le categorie principali e, sotto quella scelta, le sue sottocategorie (prima un unico elenco piatto). Nuovo argomento `subfilters` nel template `reserved-grid`.
- L'import della configurazione accetta solo file con `format: wpsac-reserved-area`: un JSON qualsiasi azzerava la configurazione.
- Il rate limiter è stato generalizzato in `Security\RequestRateLimiter` (ambiti separati per uso); `LoginRateLimiter` ne è un caso particolare con le stesse chiavi di transient.
- **Disinstallazione** (con cancellazione dei dati attiva): rimuove anche ruoli, configurazione, meta utente e transient dell'area riservata; gli elementi riservati e i file della cartella protetta restano.
- Il form di login autentica tramite `Security\Authenticator`, unico punto che chiama `wp_signon()` (predisposizione per la 2FA nativa). Comportamento invariato.

### Fixed

- URL dell'area riservata in 404 dopo aver spento e riacceso il modulo o il plugin, se nel frattempo WordPress aveva rigenerato le regole di rewrite.
- `wp_get_attachment_url()` di un file protetto puntava al primo elemento che lo aveva usato, anche se non lo usava più: ora a un elemento che lo contiene.
- Anteprime delle immagini protette con indirizzo errato: ora passano dall'endpoint di download (`?wpsac_size=`), senza contare come download.
- Form "My account" inviato a sessione scaduta: si torna alla pagina con un avviso, invece di un errore 400.

### Security

- **Cartella dei file protetti raggiungibile**: se il `.htaccess` di una cartella superiore riammette alcune estensioni (`<Files> Allow from all` per zip, pdf, immagini), quei file si scaricavano senza login. Il divieto ora vale anche per i singoli file, il `.htaccess` si aggiorna sulle installazioni esistenti e il controllo in amministrazione prova più estensioni (prima solo `.txt`).
- **Registrazione**: gli invii con un'email già registrata contano per il limite per IP (rivelavano senza limiti quali email hanno un account).
- **Registro dei download**: una richiesta Range che salta il primo byte non evita più la registrazione.
- **File degli elementi riservati**: a un elemento si possono agganciare solo allegati che l'utente può modificare (403 dalla REST, scrittura dei meta rifiutata dalle altre vie). Prima chi poteva creare una bozza leggeva i file degli altri elementi, o toglieva dal sito un media pubblico, indicandone l'ID. I file già presenti nell'elemento restano ammessi.
- **Utenti riportati "In attesa" dal profilo**: perdono il ruolo dell'area riservata e le sessioni aperte (`RoleManager::set_pending()`), come per il rifiuto.
- **Eliminazione di una tipologia utente**: la visibilità predefinita dei tipi di contenuto e le regole dei singoli elementi passano alla tipologia in cui si spostano gli utenti. Un tipo di contenuto visibile solo a tipologie eliminate non diventa più visibile a tutte (il salvataggio chiede di scegliere), e una regola con soli ruoli inesistenti non apre più il contenuto a qualsiasi utente loggato.
- **Titoli e riassunti per chi non può vedere il contenuto**: gli elementi riservati non compaiono più in `?post_type=`; i contenuti protetti non compaiono più in `wp/v2/search` e nei dati oEmbed.

## [0.1.0] - 2026-10-28

Prima versione (MVP).

### Added

- **Protezione dei contenuti interi** per page, post e CPT pubblici: pannello "Access control" nella sidebar del documento (attivazione, ruoli, messaggio di login) con salvataggio nella tabella `wpsac_access_rules` su `wp_after_insert_post`.
- **Controllo per singolo blocco**: attributi di visibilità (`wpsacVisibility`, `wpsacRoles`, `wpsacShowTeaser`, `wpsacTeaserMessage`) aggiunti a tutti i blocchi, registrati anche lato server; modalità tutti / solo loggati (con ruoli) / solo non loggati; messaggio sostitutivo in testo semplice con `[login]testo[/login]`; indicatore nell'editor senza elemento wrapper.
- **Protezione degli estratti automatici** dei blocchi contenitore (Group, Columns, Column, List), che il core genera senza passare dal contenitore.
- **Form di login inline** per temi classici e block theme, e modalità **pagina autonoma**; override dei template dal tema; stato HTTP 403 e header anti-cache (`DONOTCACHEPAGE`, `Cache-Control: private`, `Vary: Cookie`).
- **Protezione di REST API, feed e archivi**: 403 sul singolo contenuto, esclusione dalle collezioni, solo estratto nei feed, estratto con nota negli archivi; filtro `wpsac_hide_protected_in_loops`.
- **Registro accessi** (`wpsac_access_logs`) con IP in binario (IPv4/IPv6), anonimizzazione opzionale, retention con WP-Cron, pagina "Strumenti > Access log" con filtri, ordinamento, cancellazione multipla ed export CSV con neutralizzazione delle formule.
- **Rate limiting** dei login falliti per IP e integrazione con i plugin 2FA (provato con Two Factor).
- **Pagina impostazioni** con la Settings API.
- **Multisite**: attivazione di rete, hook sui nuovi siti, eliminazione delle tabelle insieme al sito, pulizia del cron, disinstallazione per sito.
- **Disinstallazione** che conserva i dati salvo l'opzione `wpsac_drop_data_on_uninstall`.
- **Traduzione italiana** completa (stringhe sorgente in inglese) e workflow `npm run i18n:*`.
- Ambienti di sviluppo `wp-env` (singolo sito e multisite), PHPCS (WordPress), PHPStan livello 6, ESLint e stylelint.
