# WP Simple Access Control Pro

![Version](https://img.shields.io/badge/version-0.2.0-blue)
![License](https://img.shields.io/badge/license-GPL--2.0--or--later-green)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![WordPress](https://img.shields.io/badge/WordPress-6.4%2B-21759b)

Restrict access to **single contents** (pages, posts and any public custom post type) **and to single blocks** by user role. Visitors who are not allowed in see a styled login form instead, and every access is written to a log you can browse and export.

![Login form shown instead of a protected page](.github/screenshots/login-form.png)

## Features

- **Content protection from the editor sidebar.** Turn protection on, pick the allowed roles and write an optional login message, all from the document panel of the block editor.
- **Block-level control.** Every block gets an "Access control" panel: show it to everyone, to logged-in users (optionally limited to some roles) or only to logged-out visitors. Wrap a section in a Group or Columns block to protect it as a whole.
- **Inline login form.** Rendered inside your theme (classic and block themes), or as a standalone minimal page. Overridable from your theme.
- **Not just the page.** Protected contents are also kept out of the REST API, feeds and archives.
- **Access log.** Who requested what, with which outcome, filterable, sortable, exportable as CSV, with optional retention and IP anonymization.
- **Login rate limiting** per IP, and compatibility with two-factor plugins.
- **Reserved area (optional).** Registration by user type with manual or automatic approval, reserved content types with default visibility per user type, protected downloads, email notifications and ready-made blocks (registration, login, content grid, dashboard, my account).
- **Multisite ready.** Per-site tables, network activation, new sites and site deletion handled.
- **Translated.** English source strings, complete Italian translation included.

## Screenshots

| | |
|---|---|
| ![Document panel](.github/screenshots/document-panel.png) **Document panel** in the block editor | ![Block panel](.github/screenshots/block-panel.png) **Block panel** with the visibility indicator |
| ![Block indicator](.github/screenshots/block-indicator.png) Restricted blocks are marked in the editor, without changing the layout | ![Teaser](.github/screenshots/block-teaser.png) What a logged-out visitor sees: the open block, and a message where the restricted one is |
| ![Access log](.github/screenshots/access-log.png) **Access log** with filters, bulk delete and CSV export | ![Settings](.github/screenshots/settings.png) **Settings** page |

The standalone login mode:

![Standalone login page](.github/screenshots/login-standalone.png)

## Requirements

- PHP 8.1 or higher
- WordPress 6.4 or higher

## Installation

**From a release zip.** Upload the plugin folder to `wp-content/plugins/` and activate it. The release must include the `vendor/` and `build/` folders.

**From the repository.**

```bash
git clone https://github.com/mavidasnc/wp-simple-access-control-pro.git wp-simple-access-control
cd wp-simple-access-control
composer install --no-dev --optimize-autoloader
npm install && npm run build
```

**With wp-env** (local development): see [Development](#development).

On activation the plugin creates its two tables (`wpsac_access_rules` and `wpsac_access_logs`) and keeps them up to date on plugin updates.

The **reserved area** is off by default: see [Reserved area](#reserved-area).

## Quick start

### Protect a whole content

1. Open a page or post in the editor and open the **Access control** panel in the document sidebar.
2. Turn on **Restrict access**.
3. Tick the roles that may view it. **No role ticked means any logged-in user.**
4. Optionally write a message to show above the login form. Update the content.

| Visitor | Content restricted to the `editor` role |
|---|---|
| Not logged in | Login form |
| Subscriber (logged in) | Login form, with a "not allowed" message |
| Editor | The content |
| Administrator | The content: administrators always get in |

The page answers with a `403` status and is never stored in a public cache.

### Protect a single block

Select any block and open **Access control** in the block sidebar.

| Visible to | Behavior |
|---|---|
| Everyone | No restriction (default) |
| Logged-in users | Only logged-in users. Tick roles to narrow it down; none ticked means any logged-in user. Administrators always see it |
| Logged-out visitors | Only visitors who are not logged in. **Administrators who are logged in do not see it** |

Turn on **Show a message instead of the block** to leave a note where the block would be. The message is plain text: write `[login]log in here[/login]` to turn part of it into a link to the login page. A default message for blocks restricted to logged-in users can be set in the settings.

To protect a whole section, put it inside a **Group** (or Columns/Column) and restrict that block: when it is hidden, nothing inside it is rendered.

## What is protected

| Surface | Behavior for a user who cannot view the content |
|---|---|
| The page itself | Login form, `403` |
| REST API, single item | `403` |
| REST API, collections and search | The item is left out of the results |
| oEmbed | `404` |
| Feeds | Only the excerpt and a "Read more" link |
| Archives and search (main loop) | Themes that print excerpts show the excerpt. Themes that print the full content show an excerpt plus a "reserved content" note |
| Automatic excerpts of restricted blocks | The restricted blocks are removed before the excerpt is built |

Users who can edit a content can still open it in the block editor through the REST API (the `edit` context), even when they are not among the allowed roles. Otherwise authors could not edit their own protected pages.

## Reserved area

An optional module that turns the site into a client portal: visitors register as a **user type** (for example Press, Professional, Private user), an administrator approves them, and they find the **reserved contents** of their type (catalogues, price lists, technical sheets, videos…) with **protected downloads**.

Turn it on in **Settings > Access Control > Reserved area**. When it is off the plugin registers no post types, roles, blocks or download endpoint. The only exception is the login check of pending and rejected users, which always stays active: otherwise turning the module off would let unapproved users in.

### Setup

1. **Reserved area > Configuration > User types.** Add a user type for each audience. Each one becomes a WordPress role (`wpsac_{slug}`), has its own registration form with extra fields (company, VAT number, sector…), a thank-you page, a page to land on after login, and the choice between **manual** and **automatic** approval.
2. **Content types.** Add a content type for each kind of material. Each one becomes a custom post type in the "Reserved area" menu, with the fields you turn on (single file, multiple files with a "Download all" ZIP, YouTube/Vimeo or uploaded video, description, categories) and the user types that see it by default.
3. **Emails** and **General**: notification texts, privacy and login pages, download address and file delivery.
4. Create the pages with the blocks below, and add the items of each content type.

The configuration can be exported and imported as JSON (**Import / Export** tab) to copy it to another site.

### Users and approval

| Status | Login | Role |
|---|---|---|
| Pending (manual approval) | Refused with "Your account is waiting for approval", open sessions closed | None |
| Approved | Allowed | The role of the user type |
| Rejected | Refused, open sessions closed | None |

Users without a status (created before the module, or by hand) count as approved. Approve or reject users from **Users** (row and bulk actions, "Pending" and "Rejected" views, a counter in **Reserved area > Pending users**) or from the user profile. Users of a type with "Keep these users out of the dashboard" are sent back to the site from `wp-admin` and do not see the admin bar.

A user type that still has users can be removed only by choosing the user type to move them to: the items and the content types reserved to the old type move to the new one too. If a content type was visible only to a removed type, the configuration is not saved until you choose who can see it.

### Visibility of the items

Every item of a content type is visible by default to the user types chosen for the type (none chosen: every user type). From the **Access control** panel of a single item you can override it with the usual roles. A reserved item is never public: with no user types at all only administrators see it. The same decision applies to the item page, the REST API, the grid block, the dashboard counts and the downloads.

Reserved items are kept out of the search, of the lists requested with `?post_type=` (for who cannot see them), of feeds and of the sitemaps of WordPress, Yoast SEO and Rank Math, and their pages are `noindex`.

### Blocks

| Block | What it shows |
|---|---|
| **Registration form** | The form of one user type: first and last name, email, password, privacy consent and the extra fields. Protected by a honeypot, a time trap and a limit of 5 attempts per IP per hour (registrations, spam and already registered emails) |
| **Login form** | The login form anywhere. After login: the same page, the page of the user type, or a chosen page. Logged-in users see their name and a log out link |
| **Reserved content grid** | Cards of one content type, only with the items the user can see: image, description, categories, download links, "Download all", video. Optional category filter (subcategories appear in a second row, under the chosen category) and pagination. Visitors who are not logged in see the login form, a message or nothing |
| **Reserved area dashboard** | A greeting and the sections the user can access, with the number of items and a link to the page of each section |
| **My account** | Profile and extra fields, email change (with the current password), password change (closes the other sessions), account deletion (not offered to editors and administrators) |

The pages that contain these blocks are sent with the same no-cache headers as protected pages. The item page shows its video and download links at the end of the content.

### Protected downloads

The files chosen in the **Files** panel of an item are moved, with their generated sizes, to `wp-content/uploads/wpsac-protected/` when the item is saved, and are served only by the download endpoint:

```
/reserved-files/{item ID}/{attachment ID}/   one file
/reserved-files/{item ID}/all/               all the files of the item, as a ZIP
```

The endpoint checks that the file belongs to the item and that the user can see the item. Visitors who are not logged in are sent to the item page (where they find the login form), logged-in users without access get `403`. Single `Range` requests (video seeking) and `HEAD` are supported. Each download is written to the access log with the file, once per download.

The folder is closed by an `.htaccess` file, which **only Apache** reads. On **nginx** add a rule like this to the server block, otherwise the files can be downloaded by anyone who knows the address (the plugin shows a warning in the dashboard when the folder answers):

```nginx
location ^~ /wp-content/uploads/wpsac-protected/ {
    deny all;
}
```

WordPress refuses formats such as `exe`, `msi` or `cab`. Add the extensions you need in **Reserved area > Configuration > General > Additional file types**: editors and administrators can then upload them (authors cannot, because a file is public until it is chosen in an item). Formats that the server or the browser could run (`php`, `html`, `js`, `svg`…) are always refused. On multisite the list of the network settings still applies.

For large files you can let the web server send them (**General > File delivery**):

- **X-Sendfile** needs Apache with `mod_xsendfile` and `XSendFilePath` pointing to the uploads folder.
- **X-Accel-Redirect** needs an `internal` location on nginx, for example:

  ```nginx
  location /wpsac-protected/ {
      internal;
      alias /path/to/wp-content/uploads/wpsac-protected/;
  }
  ```

  and `/wpsac-protected/` as "nginx internal location".
- **X-LiteSpeed-Location** works on LiteSpeed without any configuration: the plugin rewrites the `.htaccess` of the protected folder. Choose it if you have files over 2 GB, because LiteSpeed cuts longer PHP responses.

Files uploaded before you choose them in an item were public until then: anyone who copied their address could have kept a copy.

### Emails

Plain-text emails, each one can be turned off and its subject and text changed (empty fields use the default text, translated in the language of the site). Placeholders: `{site_name}`, `{site_url}`, `{first_name}`, `{last_name}`, `{email}`, `{user_type}`, `{fields}`, `{login_url}`, `{pending_url}`.

| Email | To | When |
|---|---|---|
| New registration | Site administration email and extra addresses | Any registration |
| Registration received | User | Manual approval |
| Account active | User | Automatic approval |
| Registration approved | User | An administrator approves the user |
| Registration rejected (off by default) | User | An administrator rejects the user |

The emails to a user are written in the language of the page where they registered, when that language is installed on the site.

### Multilingual sites (WPML)

With WPML active:

- the pages chosen in the configuration (thank-you, login, privacy, dashboard sections) open in the current language;
- user type and field labels, content type names and the customized email texts are registered in **WPML > String Translation** (context `wp-simple-access-control`) when the configuration is saved, and translated on the site;
- the content types are set as translatable, and `wpml-config.xml` copies the protection and the files of an item to its translations (the login message is translated).

The options of drop-down and radio fields are not translated, because they are also the values stored for the user: write them so that they work in every language.

## Settings

Under **Settings > Access Control**:

| Setting | Default | |
|---|---|---|
| Login form mode | Inline | Inline inside the theme, or a standalone page |
| Remember me / Lost password / Registration | on / on / off | Which links the form shows. Registration also needs "Anyone can register" |
| Default login message | empty | Shown above the form; a message set on a content wins |
| Default block message | empty | Shown in place of blocks restricted to logged-in users |
| Failed attempts allowed | 5 | After this many failures from one IP the next attempt is refused. `0` disables the limit |
| Counting window / Lockout duration | 300 s / 900 s | |
| Anonymize IP addresses | off | Stores IPv4 as `/24` and IPv6 as `/64` |
| Trust proxy headers | off | Reads the IP from `X-Forwarded-For`. Enable it only behind a proxy or CDN you control |
| Protected contents in feeds | on | Excerpt plus link. When off, only title and link |
| Keep the access log for (days) | 0 | `0` keeps everything; otherwise a daily job removes older entries |
| Two-factor authentication | Automatic | |
| Reserved area | off | Enables the [reserved area](#reserved-area), configured from its own menu |
| Delete data on uninstall | off | By default tables and settings are kept when the plugin is deleted. With the reserved area it also removes its roles, settings and user data; reserved items and protected files are kept |

## Access log

**Tools > Access log** lists every request to a protected content and every login attempt: date, content, user, IP address, outcome and user agent. Outcomes are `granted`, `denied (not logged in)`, `denied (wrong role)`, `login successful`, `login failed` and `login rate limited`. With the reserved area also `login refused (pending approval)`, `login refused (registration rejected)`, `download`, `download denied` (the **File** column shows the file), `registration`, `registration blocked`, `user approved` and `user rejected`.

You can filter by content, user, outcome and date range, sort by the main columns, delete entries in bulk and export the current filter as CSV. Cells that could be read as spreadsheet formulas are neutralized in the export.

Requests that hide or show a single *block* are not logged: that would mean one row per block at every page view. Use the `wpsac_block_hidden` action if you need it.

## Two-factor authentication

The login form signs the user in with the standard WordPress function, so two-factor plugins behave as they do on `wp-login.php`: after the password they ask for the second factor, then bring the user back to the protected content. This was tested with the [Two Factor](https://wordpress.org/plugins/two-factor/) plugin. A successful login is written to the log only once the second factor has been verified.

## Overriding the templates

Copy a file from the plugin's `templates/` folder to `wp-simple-access-control/` inside your theme (or child theme) and edit it:

| File | Purpose |
|---|---|
| `login-form.php` | The form shown instead of a protected content |
| `login-page.php` | The standalone page, used when the mode is "Standalone page" |
| `reserved-registration-form.php` | Registration form block |
| `reserved-field.php` | A single field of the registration and account forms |
| `reserved-grid.php`, `reserved-card.php` | Content grid block and its cards |
| `reserved-item.php` | Video and downloads at the end of a reserved item page |
| `reserved-dashboard.php` | Reserved area dashboard block |
| `reserved-account.php` | My account block |
| `reserved-notice.php` | Short messages (registration sent, already logged in…) |

Each template documents the variables it receives in `$args`. The CSS classes follow BEM (`.wpsac-login`, `.wpsac-login-page`, `.wpsac-teaser`, `.wpsac-register`, `.wpsac-field`, `.wpsac-button`, `.wpsac-grid`, `.wpsac-card`, `.wpsac-item`, `.wpsac-dashboard`, `.wpsac-account`, `.wpsac-notice`) and expose custom properties such as `--wpsac-accent` for quick restyling.

## Hooks

### Filters

| Hook | Purpose |
|---|---|
| `wpsac_supported_post_types` | Post types that can be protected (default: all public ones except attachments) |
| `wpsac_block_should_render` | `( bool $visible, array $block, string $mode )` Add your own criteria for blocks |
| `wpsac_block_teaser_html` | `( string $html, array $block, string $mode )` Change the message shown in place of a block |
| `wpsac_template_args` | `( array $args, string $name )` Data passed to a template |
| `wpsac_hide_protected_in_loops` | `( bool $hide )` Return `true` to remove protected contents from the main loop instead of showing an excerpt |
| `wpsac_logs_per_page` | `( int $per_page )` Rows per page in the access log (default 20) |
| `wpsac_twofa_active` | `( bool $detected )` Declare a two-factor plugin the plugin cannot detect |
| `wpsac_effective_rule` | `( ?AccessRule $rule, int $post_id )` The rule applied to a content (the reserved area adds the default of its type) |
| `wpsac_hidden_ids` | `( array $ids, WP_User $user )` IDs hidden from a user in REST collections and loops; only add IDs |
| `wpsac_editor_data` | `( array $data )` Data passed to the editor script (`window.wpsacEditor`) |
| `wpsac_login_redirect` | `( string $url, WP_User $user, bool $by_type )` Where the plugin's login form sends the user |
| `wpsac_reserved_area_validate_config` | `( true\|WP_Error $valid, array $config, array $input )` Refuse a configuration before it is saved |
| `wpsac_reserved_post_type_args` | `( array $args, ContentType $type )` Arguments of the custom post type of a content type |
| `wpsac_page_id` | `( int $page_id )` A page chosen in the configuration (used for translations) |
| `wpsac_config_string` | `( string $value, string $name )` A label of the configuration shown on the site (used for translations) |
| `wpsac_email_texts` | `( array $texts, string $key, bool $custom, WP_User $user )` Subject and text of an email, before the placeholders |
| `wpsac_email` | `( array $email, string $key, WP_User $user )` Recipients, subject, body and headers of an email |
| `wpsac_registration_rate_limit` | `( int $attempts )` Registrations allowed per IP per hour (default 5, `0` = no limit) |
| `wpsac_admin_lockout_redirect` | `( string $url, WP_User $user )` Where users kept out of `wp-admin` are sent |

### Actions

| Hook | Purpose |
|---|---|
| `wpsac_block_hidden` | `( array $block, string $mode )` A block was hidden from the current user |
| `wpsac_after_log` | `( AccessLogEntry $entry, int $id )` An entry was written to the access log |
| `wpsac_reserved_area_config_saved` | `( array $current, array $previous )` The reserved area configuration was saved |
| `wpsac_user_registered` | `( int $user_id, UserType $type, string $status )` A user registered from a registration form |
| `wpsac_user_approved` | `( int $user_id, ?UserType $type )` A user was approved |
| `wpsac_user_rejected` | `( int $user_id, ?UserType $type )` A user was rejected |
| `wpsac_account_deleted` | `( int $user_id )` A user is about to delete their own account |

```php
// Example: let users with a custom capability see restricted blocks.
add_filter( 'wpsac_block_should_render', function ( bool $visible, array $block, string $mode ): bool {
    return $visible || ( 'logged_in' === $mode && current_user_can( 'view_members_content' ) );
}, 10, 3 );
```

## Security notes and known limits

Protection is only as strong as the places it covers. Please read these.

- **Automatic excerpts show the first words.** If a protected content has no manual excerpt, archives, search and feeds show its first ~55 words (or all of it, when it is short). **Write a manual excerpt for protected contents.**
- **Search can reveal that a word exists.** WordPress searches inside the content, so a visitor can find out that a protected content contains a given word, even if they cannot read it.
- **Keep the markup of restricted blocks valid.** WordPress discards the attributes of a block whose comment JSON is malformed, and the block then becomes public. For users without the `unfiltered_html` capability, HTML inside a block attribute is stripped by WordPress and breaks that JSON. This is why the block message is plain text: do not put HTML into the attributes of restricted blocks.
- **Secondary loops are not covered.** Custom `WP_Query` loops, widgets and page builders that print contents outside the main loop do not go through the archive filter. Use `wpsac_hide_protected_in_loops` or check the rule yourself.
- **Themes that print the raw content bypass the archive and feed filters.** Themes and plugins must go through `the_content()` for the filters to apply. The protected page itself is not affected: on classic themes the login form replaces the whole template, and on block themes the content is replaced before the theme prints it.
- **Page caching.** Pages with restricted content send `Cache-Control: private, no-store`, `Vary: Cookie` and define `DONOTCACHEPAGE`. Make sure your page cache honors them. Restricted blocks inside synced patterns or template parts are detected at render time, after some headers may already be out.
- **IP address.** Behind a proxy or CDN enable "Trust proxy headers", otherwise every visitor shares the proxy IP and the login limit applies to all of them. Without a proxy leave it off: the header can be forged.
- **Logged-out blocks and administrators.** A block set to "Logged-out visitors" is hidden from every logged-in user, administrators included.
- **Reserved area on nginx.** The protected files folder is closed by `.htaccess`, which nginx ignores: add the rule shown in [Protected downloads](#protected-downloads).
- **Reserved area on multisite.** Users are shared by the network: the approval status of a user applies to every site. Configuration, roles, contents and files are per site.
- **Editors and reserved items.** As for protected contents, only administrators always get in: editors who are not in an allowed user type can edit reserved items but not view them on the site.

## Development

You need PHP 8.1+, Composer, Node 22+ and Docker (for `wp-env`).

```bash
composer install
npm install
npm run build              # builds the editor, blocks, frontend and admin assets
npm run start              # same, in watch mode
npx wp-env start           # WordPress at http://localhost:8888 (admin / password)
npx wp-env run cli wp ...  # run WP-CLI in the environment
```

Quality checks:

```bash
composer lint              # PHPCS (WordPress standards) + PHPStan level 6
npm run lint:js
npm run lint:css
```

### Multisite environment

```bash
npm run env:multisite -- start    # run it from the repository root; WordPress at http://localhost:8892
npm run env:multisite -- stop
```

### Translations

```bash
npm run i18n:pot    # extract the strings into languages/*.pot
npm run i18n:po     # merge them into the existing .po files
npm run i18n:mo     # compile .mo
npm run i18n:json   # JSON for the editor script (uses tools/i18n-map.json)
```

The source strings are in English. New editor files with translatable strings must be added to `tools/i18n-map.json`.

### Project layout

```
src/Domain          rules and the access decision (AccessPolicy)
src/Infrastructure  database schema, repositories, service container
src/Frontend        gate, login form, REST/feed/archive protection, cache headers
src/Blocks          per-block visibility, teaser, excerpt protection
src/Admin           editor panel, access log page, settings page
src/Security        IP resolution, login rate limiter, two-factor integration
src/Logging         log writer and retention
src/ReservedArea    the optional reserved area: configuration, content types, user types, registration, emails, downloads, blocks, WPML
blocks              block.json of the reserved area blocks
src/js, src/scss    editor, blocks and admin scripts and styles (built with @wordpress/scripts)
templates           overridable templates
```

## Credits

The block-level control builds on the ideas of [wp-access-control-block](https://github.com/miziomon/wp-access-control-block), extended with roles and a few fixes: attributes registered on the server too, no wrapper element in the editor, and restricted wrapper blocks kept out of excerpts.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
