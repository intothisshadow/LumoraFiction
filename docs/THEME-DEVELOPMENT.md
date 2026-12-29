# Theme Development

Reference for theme authors. It describes only what exists today and is updated whenever a template tag, a template rule, or a theme option changes.

A theme is a folder of ordinary PHP templates and a stylesheet. There are no blocks, no `theme.json`, and no build step. A theme only draws pages: it never talks to the database, the request, or the configuration, and it never contains logic the application depends on.

## A theme's files

Put the theme in its own folder under `content/themes/`. The folder name is the theme's identifier: lower-case letters, digits and hyphens, starting with a letter.

| File | Required | Purpose |
| ---- | -------- | ------- |
| `style.css` | Yes | The theme's stylesheet. Its first comment holds the theme's details (see below). |
| `index.php` | Yes | The template every view falls back to. |
| `header.php`, `footer.php`, `sidebar.php` | No | Pieces included with `lf_get_header()`, `lf_get_footer()` and `lf_get_sidebar()`. A piece the theme does not have is taken from the built-in theme. |
| `home.php`, `story.php`, `chapter.php`, `author.php`, `archive.php`, `search.php`, `page.php`, `404.php` | No | Templates for one view each (see the hierarchy below). |
| `single.php` | No | Shared by `story` and `chapter` when the theme has no template of its own for them. |
| `parts/*.php` | No | Pieces included with `lf_part()`. |
| `functions.php` | No | Runs once per request before the first template. Use it only to register hooks and declare theme options. |
| `screenshot.webp`, `.jpg` or `.png` | No | The preview picture (see below). |
| `assets/css/responsive.css` | No | The theme's phone and tablet rules (see "The assets folder"). |
| `assets/js/`, `assets/images/`, `assets/fonts/` | No | The theme's own scripts, pictures and locally hosted fonts. |

The theme's PHP files are included by the application. The web server refuses to serve them directly; only the stylesheet, scripts, images and fonts in the folder are sent to browsers.

### The assets folder

Everything a theme sends to browsers apart from `style.css` and the preview picture lives under its own `assets/` folder: `assets/css/`, `assets/js/`, `assets/images/` and `assets/fonts/`. `style.css` and the screenshot stay in the theme's root, because core reads them there to identify, version and preview the theme. Address a file with `lf_theme_url('assets/js/reader.js')`. In a stylesheet, `url()` is relative to the stylesheet itself, so `style.css` names `url("assets/images/band.svg")` and a file in `assets/css/` names `url("../images/band.svg")`.

`assets/css/responsive.css` is optional and has one fixed name; core does not look for other files. When it exists, core links it on every public page straight after `style.css`, with the same `?v=` version, and before the sheets added through `lf_styles` and the Theme Options sheet. Load order decides between two rules of equal specificity, so a rule in `responsive.css` wins over one in `style.css`, and an administrator's Theme Options still win over both. The bundled themes keep every rule that depends on the screen width (`min-width`, `max-width`) there, in the order it had, and leave colour-scheme, reduced-motion, forced-colour and print rules with their components in `style.css`. A theme without the file works as before. The built-in fallback theme never has one.

Shared scripts and pictures that every theme uses belong in the top-level `assets/` folder instead, addressed with `lf_asset_url()`.

### The stylesheet header

The first comment in `style.css` is read, never executed:

```css
/*
Theme Name: Storybook
Version: 1.0.0
Author: Ariane
Description: Warm, readable, generous spacing.
*/
```

`Version` is required and must look like a version (`1`, `1.2`, `1.2.3`, `2.0-beta.1`). A folder without a valid header, or without `index.php`, is not offered as a theme. `Theme Name` is optional: when it is missing or empty, the theme is shown under its folder name. `Author`, `Design URI` and `Description` are optional and are shown on the Appearance screen, escaped; `Design URI` is shown as a link and is kept only when it is a plain `http` or `https` address. `Update URI` is optional and names the GitHub repository a newer release can be fetched from, as exactly `https://github.com/owner/name` (anything else is ignored). To publish an update a site can install, make a GitHub release whose tag is the version (`v1.2.0`) and attach a ZIP named `{folder}-v1.2.0.zip` holding the one theme folder, and, if you can, a `{folder}-v1.2.0.zip.sha256` file whose first 64 characters are the ZIP's SHA-256 so a site can verify it. The site only ever downloads from that repository's own release downloads, and the new version must be higher than the installed one.

Two more optional lines state what the theme needs, as plain version numbers (`8.3`, `0.3.0`): `Requires PHP:` and `Requires at least:` (the Lumora Fiction version). A theme that needs more than the site has is shown with the reason, cannot be switched on, and is refused when uploaded.

### A README

A `README.md`, `README.txt` or `README` in the theme's folder (the first of these that exists, in any case) is offered as **View README** in the theme's Details, for installed themes only. A `.md` file is rendered with the same Markdown rules as chapters and then sanitised: raw HTML is shown as text, pictures become links, tables are not supported, only `http`, `https` and `mailto` links stay links, and headings are moved under the panel's own. The other two are shown as plain text. Only the first 256 KB is read.

### The preview picture

A theme may carry a picture that the Appearance screen shows on its card and in its details: `screenshot.webp`, `screenshot.jpg` or `screenshot.png` in the theme folder (the first one found, in that order). The file must really be that kind of image, at most 1 MB, and between 100 and 4,000 pixels on each side; anything else is ignored and the card shows a plain placeholder. About 800 by 600 works well. The picture is sent to administrators only, from a fixed address, with a type worked out from its contents.

### Packaging a theme as a ZIP

An administrator can add a theme from a ZIP, and update an installed one from a newer ZIP, on the Appearance screen (a host can switch this off with `theme_uploads` in `config/config.php`). Pack the theme **folder**, so the ZIP holds exactly one top-level folder whose name is the theme's identifier:

```
storybook-2.zip
└── storybook/
    ├── style.css
    ├── index.php
    └── …
```

The ZIP is refused, with a reason and nothing written, when it holds files outside that folder or a second folder, has no `index.php` or no valid `style.css` header, has a folder name that is not a valid identifier, contains a path that is absolute or uses `..`, a symbolic link, or a server settings file (`.htaccess`, `.user.ini`, `php.ini`, `web.config`), or is too big (20 MB zipped, 30 MB unpacked, 10 MB for one file, 1,500 entries). Leftovers from file managers (`__MACOSX/`, `.DS_Store`, `Thumbs.db`) are skipped.

An update replaces the theme's files and nothing else. The options saved for the theme and whether it is the theme in use are kept, because they are stored by the theme's folder name, not in the folder. The update needs a higher `Version` than the installed one unless the administrator ticks the box to allow the same or an older one, and the old files are kept until the new ones are in place. Deleting a theme removes its folder and its saved options.

## The template hierarchy

Each view tries its templates in this order and uses the first one the theme has:

| View | Tried in order |
| ---- | -------------- |
| `home` | `home.php`, `index.php` |
| `story` | `story.php`, `single.php`, `index.php` |
| `chapter` | `chapter.php`, `single.php`, `index.php` |
| `author` | `author.php`, `archive.php`, `index.php` |
| `archive` | `archive.php`, `index.php` |
| `series` | `series.php`, `archive.php`, `index.php` |
| `collection` | `collection.php`, `archive.php`, `index.php` |
| `collections` | `collections.php`, `archive.php`, `index.php` |
| `search` | `search.php`, `archive.php`, `index.php` |
| `browse` | `browse.php`, `archive.php`, `index.php` |
| `page` | `page.php`, `index.php` |
| `account` | `account.php`, `page.php`, `index.php` |
| `bookmarks` | `bookmarks.php`, `archive.php`, `index.php` |
| `continue` | `continue.php`, `bookmarks.php`, `archive.php`, `index.php` |
| `updates` | `updates.php`, `bookmarks.php`, `archive.php`, `index.php` |
| `news-archive` | `news-archive.php`, `index.php` |
| `news-single` | `news-single.php`, `index.php` |
| `404` | `404.php`, `index.php` |
| `maintenance` | `maintenance.php`, `404.php`, `index.php` |

A view can name a variant, and then `{view}-{variant}.php` is tried first: the archive of a fandom tries `archive-fandom.php` before `archive.php`.

If the chosen theme is missing, cannot be read, or fails while drawing a page (an exception, a syntax error, a call to a function that does not exist), the problem is written to the error log and the page is drawn again by the built-in theme. Whatever the broken template had already printed is thrown away. A visitor never sees a half-drawn page.

## A page, start to finish

```php
<?php lf_get_header(); ?>

<article class="lf-story">
    <h1 class="lf-story__title"><?php lf_field('story.title'); ?></h1>
    <p class="lf-story__byline">by <?php lf_field('story.author'); ?></p>

    <?php if (lf_has('story.summary')): ?>
        <p><?php lf_field('story.summary'); ?></p>
    <?php endif; ?>

    <ol>
        <?php foreach (lf_items('chapters') as $chapter): ?>
            <li><a href="<?= lf_e($chapter['url']) ?>"><?= lf_e($chapter['title']) ?></a></li>
        <?php endforeach; ?>
    </ol>
</article>

<?php lf_get_footer(); ?>
```

A header usually looks like this:

```php
<!DOCTYPE html>
<html lang="en">
<head>
<?php lf_head(); ?>
</head>
<body class="<?php lf_body_class(); ?>">
<?php lf_body_open(); ?>
<header><a href="<?php lf_site_url(); ?>"><?php lf_site_name(); ?></a> <?php lf_navigation(); ?></header>
<main id="lf-main">
```

and a footer ends with `</main>`, then `<?php lf_footer(); ?>`, then `</body></html>`.

## Template tags

Tags that print, print escaped text. A tag that returns a value returns it already escaped. Called when no page is being drawn, every tag does nothing.

### Page structure

| Tag | Purpose |
| --- | ------- |
| `lf_head()` | Everything inside `<head>`: character set, viewport, the title, a noindex notice when needed, the theme's own stylesheet, stylesheets that features add, the theme options stylesheet, and the `lf_head` action. A theme does not link its own stylesheet. |
| `lf_body_open()` | Right after `<body>`: the preview notice on a preview, and the `lf_body_open` action. |
| `lf_footer()` | Just before `</body>`: scripts that features add and the `lf_footer` action. |
| `lf_body_class()` | The classes for `<body>`: `lf-view-{view}`, plus `lf-is-preview` on a preview. |
| `lf_get_header()`, `lf_get_footer()`, `lf_get_sidebar()` | Include `header.php`, `footer.php` or `sidebar.php`, from the theme or else from the built-in theme. |
| `lf_part(string $name, array $data = [])` | Include `parts/{name}.php`. The keys of `$data` become the variables of the part, so pass one array and let the part unpack it. A name may only hold lower-case letters, digits and hyphens. |
| `lf_downloads()` | The story page's download menu, drawn by the theme's `parts/downloads.php` (or the built-in theme's when the theme has none). Prints nothing when the story cannot be downloaded, because core decides that: the site switch, the story's own choice and its Author's default are all applied before the theme sees anything. Call it once on `story.php`, for example after the follow button. |
| `lf_kudos()` | The kudos button and count, drawn by the theme's `parts/kudos.php`. Prints nothing when kudos is off for the site or for the story, because core decides that and the part only draws what it is given. Call it once on `story.php` (the bundled themes put it in the row of story tools) and on `chapter.php` after the last chapter (`if (!lf_has('next.url'))`). Data: `kudos` is `{count, count_label, given, own, forms}`, where `count_label` is the printed text such as "12 kudos", `given` is true only for a signed-in reader who has given, `own` is true for the story's writer, and `forms` is a list of at most one form `{kind, action, csrf_token, hidden, submit}` with `kind` "give" or "withdraw" (empty for the writer). Post the form as it is; a guest's token needs no session, so never replace it. The page never says whether a guest has given, so it can be cached. After a click the reader returns with `?kudos=word` and core adds the answer to `notices`. Classes: `lf-kudos` (with `lf-kudos--given`), `lf-kudos__form`, `lf-kudos__button` (with `--give` or `--withdraw`), `lf-kudos__given` and `lf-kudos__count`. |
| `lf_comments()` | The comments under a chapter, drawn by the theme's `parts/comments.php` (or the built-in theme's when the theme has none): the count, the list, the closed notice, the sign-in link and the form. Prints nothing when comments are off for the site. Call it once at the end of `chapter.php`, and of `story.php` for a one-chapter story read on the story page. The form is the bundled `account-form` part, which carries the form token and the spam-guard fields, so a theme never re-implements them. The data is the `comments` array: `anchor`, `count`, `count_label`, `closed`, `closed_text`, `items`, `forms` (a list of one, or empty), `signin` and `pagination`. Each item has `anchor`, `name`, `is_author`, `author_label`, `is_guest`, `guest_label` (an imported guest review: `name` is the reviewer's own name, `guest_label` is the short text, "Administrator", that says which account it came in through, empty otherwise; print `name` as plain text and never link it or show an avatar for it), `body_html`, `posted`, `datetime`, `zone` (empty unless the reader chose their own time zone; pass all three to `lf_time()`), `edited`, `pending`, `pending_label`, `edit_url`, `report_url`, `reply_url` (empty unless this person may reply to it), `reply_label`, `is_reply`, `reply_to_label` ("Reply to {name}" on a reply, empty otherwise), `reply_count`, `replies` (the same shape, one level deep and oldest first) and `delete`; `delete.confirm_url` is set when the comment has replies, and then the theme links to that page instead of posting a form, because deleting asks first and says how many replies go with it. The list is drawn by `parts/comments.php`, which prints each comment through `parts/comment.php` (its replies go through the same part), so a theme restyles a comment in one file. The stable classes are `lf-comments`, `lf-comment`, `lf-comment--author`, `lf-comment--pending`, `lf-comment__badge`, `lf-comment__guest`, `lf-comment__replies`, `lf-comment__reply` and `lf-comment__action--reply`; the badge is real text, not colour alone. The `account-form` part now also draws a field of type `textarea`. `news-single.php` calls it too, after the post, and the same `comments` array is handed to it when the post takes comments (empty otherwise, so nothing prints); the form posts to the post's own address plus `/comment`. |
| `lf_navigation(string $label = 'Main', ?string $area = null)` | The main menu as a list of links in a `nav` element. With the area `'account'` only the Sign in, Register, My account and Admin links print (with `lf-nav--account` on the `nav`); with `'main'` only the other links (`lf-nav--main`). A theme that prints one area must print the other too, so every link shows once; leaving the area out prints them all in one menu. An item that has `children` (pages grouped under it) is printed as `li.lf-nav__item.lf-nav__item--has-children` holding the link, a `button.lf-nav__toggle` (printed `hidden`, with `aria-expanded`, `aria-controls` and a screen-reader label, and `data-lf-nav-toggle`) and a `ul.lf-nav__children` of `li.lf-nav__child > a.lf-nav__child-link`; the current page is `lf-nav__child--current` with `aria-current="page"`, and its parent gets `lf-nav__item--current-section`. The tag loads the shared `assets/js/navigation.js` once (never per theme), which un-hides the button, adds `lf-nav--enhanced` to the `nav` and toggles `lf-nav__item--open` and `aria-expanded`. Without the script the list is simply open under its parent, so a theme styles the plain list first and the drop-down panel only under `.lf-nav--enhanced`, and gives the panel its own colours (it is not inside the header gradient), `.lf-nav__toggle-icon` an arrow, and a narrow-screen rule that puts the list inline. The footer list is never nested. |
| `lf_theme_switch()` | The theme switcher, drawn by the theme's `parts/theme-switch.php` (or the built-in theme's when the theme has none). Prints nothing while the administrator has not let visitors choose a theme, or when only one theme is offered, so call it unconditionally in the header, with the other header tools. The part receives `switch`: `action` (the address to post to), `token`, `label`, `submit`, `return` (where to go back to) and `options`, a list of `{value, label, selected}`. Print a form that posts `token`, `return` and `theme` (the chosen `value`) to `action`; it must work without a script, and a theme never builds the token or the cookie itself. Classes: `lf-theme-switch`, `lf-theme-switch__label`, `lf-theme-switch__select` and `lf-theme-switch__button`. Core loads the shared `assets/js/theme-switch.js` once after the part, so a theme writes no script: choosing a theme submits the form at once (a keyboard user walking through the options with the arrow keys submits on Enter or when the list loses focus), announces "Switching theme" to a screen reader, adds `lf-theme-switch--auto` to the form and sets `hidden` on the submit button, which stays in the page for a visitor without the script. A theme's stylesheet must therefore let `hidden` win: `.lf-theme-switch__button[hidden] { display: none; }`. |
| `lf_theme_preview_banner()` | The notice shown while an Administrator previews a theme, drawn by `parts/theme-preview-banner.php`. Prints nothing for everyone else, so call it once near the top of the page, after the skip link. The part receives `banner`: `text`, `token`, `activate_action`, `activate_label`, `exit_action`, `exit_label` and `return`. Print two small forms that post `csrf_token` and `return` to `activate_action` and to `exit_action`. Classes: `lf-theme-preview`, `lf-theme-preview__text`, `lf-theme-preview__form` and `lf-theme-preview__button`. |
| `lf_footer_links(string $label = 'Footer')` | The footer link list: the static pages an administrator placed in the footer, plus anything a plugin adds through the `lf_footer_items` filter, as a `nav.lf-footer-links` holding a list. Prints nothing when there are none, so call it unconditionally inside the footer. |
| `lf_footer_text()` | The site's footer text (a disclaimer, say) as `div.lf-footer-text` holding one `p.lf-footer-text__paragraph` per paragraph, with single line breaks kept, all escaped. Prints nothing while the administrator left the text empty, so call it unconditionally in the footer, after `lf_footer_links()`. The text is a **site** setting saved under **Appearance > Theme options**, not a theme option: it is the same in every theme and survives a switch of theme, so a theme must never declare an option of its own for it. |
| `lf_footer_area()` | Fires the `lf_footer_area` action, where features print their own markup inside the footer (a webring, say). Call it unconditionally inside the footer element, after `lf_footer_text()`; it prints nothing unless something is listening. |
| `lf_whole_story_link(string $before = '', string $after = '')` | A paragraph (`p.lf-whole-link`) holding a link (`a.lf-whole-link__anchor`) to the whole story on one page, with your own words around it. Prints nothing for a story with one chapter, or while the administrator has switched the page off. Call it on the story page and on the chapter page. |
| `lf_privacy_link(string $before = '', string $after = '')` | A paragraph (`p.lf-privacy-link`) holding a link to the privacy policy page the administrator chose, with your own words around it, such as `lf_privacy_link('Please read our ', '.')`. Prints nothing while no published page is chosen. |
| `lf_feed_link(string $before = '', string $after = '')` | A paragraph (`p.lf-feed-link`) holding a link (`a.lf-feed-link__anchor`) to the feed of the page being shown: an author's stories, a fandom, character, relationship, genre or tag, a story and its chapters (the story's feed) or the news. The link reads "Feed for" and the name of the author, term, story or news (`span.lf-feed-link__text`), so it is distinct from the site's own "Feed" link in the footer list. Prints nothing when the page has no feed on offer (a page of another kind, a switched-off kind, a closed archive), so call it once, unconditionally; the bundled themes call it right after the `h1` of the `archive`, `story`, `chapter`, `news-archive` and `news-single` templates (the author and term pages use `archive`). Core already writes the autodiscovery `<link>` elements in the head, and adds a "Feed" and a "News feed" link to the footer list through `lf_footer_items`, so a theme that calls `lf_footer_links()` shows them without any other change. |
| `lf_pagination()` | Previous and next links with a window of page numbers. Prints nothing when there is one page. |
| `lf_is(string $view): bool` | Whether the page is the given view. |
| `lf_time(mixed $text, mixed $datetime = '', mixed $zone = '', string $class = '')` | A date or time as a `<time>` element: the text to show, its full machine value (such as `story.updated_datetime`), the zone note that becomes the element's `title` (such as a comment's `zone`, empty unless the reader chose their own time zone) and an optional class. Everything is escaped, so pass raw values from the data. Without a machine value only the text is printed (in a `span` when a class is given). |

### Site facts and addresses

| Tag | Purpose |
| --- | ------- |
| `lf_site_name()` | The site's name. |
| `lf_title()` | The title of this page, without the site name. |
| `lf_site_url(string $path = '')` | An address on this site, with the install's base directory. Anything that could name another site is dropped. |
| `lf_news_url()` | The address of the News page. It answers only while news is switched on in the settings, so print a link to it only inside `lf_has('news.posts')` or when the page's data gave you a news link. |
| `lf_theme_url(string $path = '')` | The address of a file in the theme's folder, such as `lf_theme_url('img/logo.svg')`. |
| `lf_asset_url(string $path)` | The address of a file in the shared `assets/` folder, with a version for cache busting. |

### The page's data

The application hands each page its data as one array of plain values. Read it by dotted name:

| Tag | Purpose |
| --- | ------- |
| `lf_field(string $path)` | Print a value, escaped. Numbers are printed as they are. A value the application marked as sanitised markup, such as a chapter's text, is printed as markup. |
| `lf_value(string $path): string` | The same, returned, for building an attribute. |
| `lf_has(string $path): bool` | Whether there is a non-empty value. |
| `lf_items(string $path): array` | The entries of a list, to loop over. The values inside are **not** escaped: print them with `lf_e()`. |
| `lf_term_links(string $path, string $separator = ', ')` | A list of `{name, url}` entries as links. An entry with no address is printed as plain text. |
| `lf_e(mixed $value): string` | Escape a value for HTML text or a quoted attribute. |

Never print a value from `lf_items()` without `lf_e()`.

### Theme options

The page links the options stylesheet of the theme it is drawn in, by name: `/theme-options.css?theme={folder}&v={hash}`. An address that names no installed theme serves the site's theme, so one theme's options are never served under another's.

| Tag | Purpose |
| --- | ------- |
| `lf_option(string $key)` | Print the value of one of the theme's options. |
| `lf_option_class(string $key)` | Print an option's value as the end of a CSS class name (letters, digits and hyphens only). A picture choice such as `file:banner-sea.jpg` prints its kind, `file`; `upload` prints `upload`. |
| `lf_option_enabled(string $key): bool` | Whether a checkbox option is on. |

## The data each view receives

### Story (`story`)

| Name | Contents |
| ---- | -------- |
| `story.title`, `story.author`, `story.summary`, `story.notes`, `story.disclaimer` | Text. The author is the display name. |
| `story.end_notes` | The author's closing note for the whole story, plain text. Print it after the chapter list in an element with the class `lf-story__end-notes`. On a chapter page the same field is empty unless the chapter is the last one of a finished story, so a chapter template prints it the same way without knowing the rule. |
| `story.author_url` | The address of the author's page. Empty on a preview, so check it with `lf_has('story.author_url')` and print the name as plain text when it is empty. |
| `story.status` | Where the story stands, such as "Ongoing". |
| `story.words` | The word count, formatted. |
| `story.language` | The language code, upper-case. |
| `story.published`, `story.updated` | Dates such as "2 January 2026", in the reader's time zone, else the site's. `published` is empty until the story is first published; check it with `lf_has('story.published')`. |
| `story.published_datetime`, `story.updated_datetime` | The same moments as full machine values (such as `2026-01-02T14:30:00+02:00`) for `<time datetime="…">`, as in `<time datetime="<?php lf_field('story.updated_datetime'); ?>"><?php lf_field('story.updated'); ?></time>`. |
| `story.url` | The address of the story. |
| `story.cover.thumb`, `story.cover.full`, `story.cover.alt`, `story.cover.width`, `story.cover.height`, `story.cover.thumb_width`, `story.cover.thumb_height`, `story.cover.orientation` | The story's cover: a small picture for lists (400 pixels on its longer side at most), a larger one for the story page (1200 at most), the text alternative the author wrote, the stored pixel sizes of both files (print them as `width` and `height` on the image so the page does not jump while it loads; 0 when unknown) and the shape, `landscape`, `portrait` or `square` (empty when there is no cover). A cover is never forced into a frame: print the `orientation` as an `lf-cover--landscape`, `lf-cover--portrait` or `lf-cover--square` class on the image and size each shape in CSS (the bundled themes cap a landscape cover at 720 pixels, a portrait one at 420 wide and 560 high and a square one at 480), and let a list card keep a tall slot, filled by a portrait picture and with `object-fit: contain` for the others. Covers saved before these limits may be smaller than the maximum. |
| `term_groups` | A list of `{label, type, terms}`. `label` is the name the site shows for the kind, which an Administrator can change (for example "Pairings" for relationships), so print it and never write the fixed name into a template; `type` is always the fixed kind name, so style and test by `type`. `terms` is a list of `{name, url}`. Use `lf_term_links('term_groups.0.terms')`, with the index of the group. Only the kinds of term the archive mode allows are listed. A story without a rating gets a `rating` group holding one term named "Not rated" with an empty `url`; `lf_term_links()` prints it as plain text. |
| `chapters` | A list of `{number, title, url, edit_url, words, note}`. `note` is empty except on a preview, where it names a chapter that is not yet published. `edit_url` is the admin address of the chapter and is empty unless the viewer may change the story, so print an **Edit** link only when it is not empty (with the chapter title in the link's accessible name), and the address never reaches anyone else's markup. |
| `chapter` | Only on a finished story that has a single readable chapter, where the story page is also the place to read it. It holds the same fields as on a chapter page (`chapter.html`, `chapter.notes`, and so on). When `lf_has('chapter.html')` is true, print the text under the details and leave out the chapter list and the start-reading link. |
| `downloads` | The download menu, or an empty list when the story cannot be downloaded: `{label, formats, show_counts}`. `formats` is a list of `{key, label, description, url, count}`, in the order the administrator set; `count` is the number of downloads for that format, or null while the site does not show counts. Draw it with `lf_downloads()` rather than by hand, so a field added later reaches the theme without editing it. The bundled themes draw a `details` element (it opens without scripts and works from the keyboard) with one link per format. The download addresses are always the ones given in `url`. |
| `series` | Where the story stands in its series, or an empty list when it is in none or series are off: `{title, url, position, total, label, previous, next}`. `label` is the ready sentence "Part 2 of 3", `position` and `total` count only the stories a visitor can open, and `previous` and `next` are `{title, url}` or empty at the ends. Check with `lf_has('series.title')` and `lf_has('series.next.url')`. |
| `collections` | The public collections the story is in: a list of `{title, url}`, empty when there are none or collections are off. The bundled themes print `series` and `collections` together with the `story-groupings` part, called after the byline, so a theme that wants them should call `lf_part('story-groupings')` or print the two keys itself. |
| `whole_link` | `{url, label}` when the story has more than one published chapter and the whole-story page is on, otherwise empty. Print it with `lf_whole_story_link()`, or as the bundled themes do, an **Entire work** button (`a.lf-reader-controls__view-link`) in the `lf-story__actions` row beside Start reading on the story page and in the `lf-reader-mode` row of the `reader-controls` part on a chapter; it is also in the `chapter` view's data. |
| `bookmarks`, `follow`, `notices`, `continue` | The reader features below. `continue` is `{title, url}` for a signed-in reader who has started the story, and nothing otherwise; check it with `lf_has('continue.url')`. |

### Chapter (`chapter`)

| Name | Contents |
| ---- | -------- |
| `story.title`, `story.url` and the other story fields above | The story the chapter belongs to. |
| `chapter.number`, `chapter.title`, `chapter.words`, `chapter.notes` | Text. A chapter without a title gets "Chapter N". |
| `chapter.end_notes` | The author's note after the chapter, plain text, empty when there is none (check with `lf_has('chapter.end_notes')`). Print it below `chapter.html` and before the bottom chapter navigation, in an element with the class `lf-chapter__end-notes`. `chapter.notes` stays above the text. |
| `chapter.position`, `chapter.total` | Where the chapter stands among the chapters a reader can open, counting from one, and how many there are. Both are empty on a preview, so check `lf_has('chapter.total')`. A chapter that is hidden leaves no gap, so `position` can differ from `number`. |
| `chapter.html` | The chapter's text, already sanitised. Print it with `lf_field('chapter.html')`. |
| `previous`, `next` | `{title, url}`, or nothing at the ends of the story. Check with `lf_has('previous.url')`. |
| `bookmarks`, `notices`, `resume` | The reader features below. |

### Whole story (`story`, variant `full`)

A chaptered story can be read on one page at `/story/{slug}/full`. It is drawn as the `story` view with the variant `full`, so a theme supplies `story-full.php` and a theme without it falls back to `story.php` (which shows the chapter list instead). It receives the story fields and `term_groups` as the story view does, plus `whole`:

| Name | Contents |
| ---- | -------- |
| `whole.chapters` | A list, in order, of the chapters that fit under the administrator's word cap: `{number, position, anchor, title, url, words, notes, end_notes, html, comments_label, comments_url}`. `html` is already sanitised: print it with `lf_field('whole.chapters.N.html')` inside `div.lf-chapter__text`. `anchor` is the `id` to put on each chapter's section (`lf-chapter-N`). `comments_label` ("3 comments") and `comments_url` are empty when there are none or comments are off: the page links to each chapter's comments instead of repeating them. |
| `whole.contents` | Every published chapter for the contents list: `{number, title, url, words, on_page}`. `url` is an anchor (`#lf-chapter-N`) for a chapter on the page and the chapter's own address for one the cap left out. |
| `whole.truncated`, `whole.notice` | True and a sentence when the cap cut the story short, otherwise false and empty. Always print the notice, so text is never dropped without saying. |
| `whole.next` | `{title, url}` of the first chapter left out, or nothing. |
| `whole.back_url` | The story page, with `?view=chapters` so it is not sent straight back for a reader who opens stories as one page. Print it as **Back to chapter by chapter**; the bundled themes show it as a **By chapter** button in the `reader-controls` part beside Reader mode, and keep the full link at the foot of the page. |
| `whole.total`, `whole.shown`, `whole.words` | How many chapters the story has, how many are on the page, and the words on it. |

`story.end_notes` is empty on this page when the cap cut the story short or the story is not finished. Keep the story title as the page heading and the chapters as the next level, give the contents list a skip link, start each chapter on a new page in the print rules, and include the `reader-controls` part. The page is not indexed on its own: core names the story page as its canonical address. There is no `lf_comments()` here.

### Other views

| View | Data |
| ---- | ---- |
| `page` | A static page (About, FAQ, the privacy policy): `page.title`, `page.slug`, `page.html` (the text, already sanitised), `page.updated` and `page.updated_datetime`. The page's meta description and canonical address are printed into `<head>` by core, so the template only prints the title and `page.html`. The view is also used for the administrator's preview of a draft, which sets `lf-is-preview`. |
| `series` | One series, with the archive's list data (`stories`, `total`, `description` holding the summary, `pagination`) plus `series`: `{author, author_url, status, stories, words, chapters}`, the totals counting only stories a visitor can open. The stories are in the author's order, so the bundled themes number them with the class `lf-story-list--series`. A theme without `series.php` falls back to `archive.php`, which still prints the title, summary and stories. |
| `collection` | One collection, with the archive's list data plus `collection`: `{curator, curator_url, private}`. `description` holds the collection's description. `private` is true only when the curator or staff are looking at a private collection. |
| `collections` | The list of public collections: `collections`, a list of `{title, url, description, curator, curator_url, count}` (`count` reads "3 stories"), plus `total`, `description` and `pagination`. A theme should supply `collections.php`, because `archive.php` does not draw this list. |
| `404` | `message`. |
| `maintenance` | `message`, the administrator's text for visitors (plain text, escaped by `lf_field()`). The page is drawn with status 503 and is not indexed; the theme prints only the notice, with no link into the site, since every public page is closed to the visitor. A theme without `maintenance.php` shows its `404.php`, which prints the same title and message. During an update the site shows a plain page instead of any theme, because the database may be changing underneath it. |
| `home` | `stories` (the most recently published), `updated_stories` (the most recently changed), each a list of story cards, and `news`, the latest announcements (see "News" below). Either story list is empty on a new site, and `news` is empty when there is no news, when the home page block is set to 0, or when news is switched off, so test it with `lf_has('news.posts')`. The list of places a signed-in reader left off is no longer part of the home page: it lives on the **Continue reading** page (`continue`), and a theme that still prints `continue_reading` simply finds the key missing. |
| `author` | The list data below. The page title is "Stories by" and the author's display name. It also receives `author_name`, `author_avatar` (the address of the author's 100 by 100 picture, or empty) and `author_about` (the author's own text as sanitised markup, headings already moved below the page's own, or empty). Print both only when they are not empty (`lf_has()`), in a section above the page title; the picture is decorative, so give it `alt=""` and its size of 100 by 100. A theme that does not print them simply omits the section. |
| `archive` | The list data below, for one term. The variant is the kind of term, so the fandom page tries `archive-fandom.php` first; a kind written with an underscore uses a hyphen (`archive-relationship-category`). The page title is the kind and the term, such as "Fandom: Good Omens". |

A story card is `{title, url, author, author_url, summary, status, words, chapters, term_groups, series, collections, updated, updated_datetime, cover}` (print `updated` with `lf_time($story['updated'], $story['updated_datetime'] ?? '')`; `cover` has the same fields as `story.cover`). `series` is `{title, url, label}` (`label` is ready-to-print text such as "Part 2 of 4", counted over public stories) or an empty array when the story is in no series, in a series with only this one public story, or while series are switched off; `collections` is a list of `{title, url}` for the public collections the story is in with approved membership, empty when none or while collections are switched off. Both are read for the whole list at once, so a theme only prints them: the bundled `story-card` part draws one `p.lf-story-card__groupings` holding `span.lf-story-card__series` ("Part 2 of 4 in" and a link) and `span.lf-story-card__collections` ("In the collection" and links, the first two and "and N more"), and leaves the line out when both are empty. The chapter page and the whole-story page also receive `series` and `collections` as on the story page (the fuller form with previous and next links), and the bundled themes print them there with the `story-groupings` part. Where `term_groups` is a short classification summary, a list of `{label, type, terms, more}` for the rating, archive warnings, fandoms, characters, relationships and tags the story has (in that order; kinds it has none of, or the archive mode has switched off, are left out, except the rating: a story that has none, which only a story from before ratings were required can be, gets a rating group whose one term is `{name: "Not rated", url: ""}`, so a theme prints plain text when `url` is empty). `terms` is a list of `{name, url}`, cut short for a long list, and `more` says how many were left out. The bundled `story-card` part prints them as a `dl` with the classes `lf-story-card__terms`, `lf-story-card__term-group`, `lf-story-card__term-label`, `lf-story-card__term-list`, `lf-story-card__term` and `lf-story-card__term-more`. `chapters` is ready-to-print text such as "12 chapters" (the story's published chapters, or empty when unknown, so test it before printing), and where `cover` is `{thumb, full, alt}` as for a story. Print the values with `lf_e()`, and leave the author as plain text when `author_url` is empty. When `cover.thumb` is empty, draw a placeholder so a list keeps its rhythm. A cover beside a title link repeats it, so a list may hide the picture from assistive technology with `alt=""` and let the story page carry the description.

A view with a list of stories receives:

| Name | Contents |
| ---- | -------- |
| `stories` | A list of story cards for this page. |
| `total` | How many public stories the list holds, formatted. |
| `sorts` | The ways to order the list, each `{label, url, current}`. Show them as links and mark the current one in a way that does not rely on colour alone. |
| `pagination` | `{page, pages, url}`, where `url` is an address with a `{page}` marker. `lf_pagination()` reads it. |

### News (`news-archive`, `news-single` and the home block)

News posts are announcements from the staff, kept apart from stories. A theme draws them with two templates and a small block on the home page. Unlike most views, a theme with only `index.php` draws a news page as just a title, so a theme should supply `news-archive.php` and `news-single.php`. A post that is not published, or any post while news is switched off, is never in the data; there is nothing for a theme to check.

A news card is `{title, url, date, datetime, author, excerpt, pinned, image, comments}`. `comments` is ready-to-print text such as "3 comments" on the News page for a post that takes comments and has at least one, and empty otherwise (the home page block leaves it empty); link it to `url` with `#comments` added, as the bundled card does with the `lf-news-card__comments` class. `image` is the post's featured picture, or an empty array for a post without one: `{url, thumb, width, height, thumb_width, thumb_height, alt, type}`. A card prints `thumb` with `thumb_width` and `thumb_height` (so the page does not jump while it loads) and `loading="lazy"`; the post page prints `url` with `width` and `height` and no `loading` attribute, since it is at the top of the page. `alt` is the post's own description and is empty on purpose for a decorative picture, so always print the attribute (`alt=""`). The bundled themes style it with `.lf-news-image` (`--card`, `--single`) and `.lf-news-image__img`, with dark-mode rules; a theme that prints nothing for `image` simply shows no picture. In a template, test `lf_has('post.image.url')` and print the fields with `lf_field('post.image.url')`; in a card part read `$post['image']`. `date` reads "23 October 2026" and `datetime` is the full machine value of the same moment, such as `2026-10-23T09:00:00+03:00`, for a `<time>` element. `author` is the display name only. `excerpt` is plain text of about two hundred characters, so print it with `lf_e()`. `pinned` is the word "Pinned" for a post kept at the top and empty otherwise; mark it in a way that does not rely on colour alone.

| View | Data |
| ---- | ---- |
| `home` | `news` is `{posts, url}`: a list of news cards and the address of the News page, or an empty array. Draw a block only when `lf_has('news.posts')` and link to `lf_field('news.url')`. |
| `news-archive` | `posts`, a list of news cards (pinned first, then newest), and `pagination` as for the story lists. The page title is "News". |
| `news-single` | `post` is `{title, url, date, datetime, author, pinned, body, list_url, image}` (`image` as for a news card). `body` is sanitised markup: print it with `lf_field('post.body')`. A staff preview of a draft uses the same data, with the usual preview notice. |

The main menu gets a **News** link from core while news is on, so a theme does not add one.

Both bundled themes draw the home page in two columns: the stories on the left and the news in a narrower column on the right, inside `lf-home__columns` (`lf-home__main` and `lf-home__aside`). The stories come first in the source so a narrow screen, which stacks the columns, reads them before the news. When `news.posts` is empty the page has no aside and carries `lf-home--single`, so the stories keep a comfortable single-column width. A theme is free to lay the page out differently; nothing in the data depends on it.

### Browse (`browse`)

The **Browse** page in the main menu and the indexes under it use the `browse` view, which tries `browse.php`, then `archive.php`, then `index.php`. A theme with no `browse.php` falls back to `archive.php`, which does not draw these lists, so a theme should supply one. One template draws two kinds of page, told apart by which keys are present: the hub has `lists` and `kinds`, and an index of one kind of term has `terms`. The plain lists **New stories**, **Recently updated stories** and **Completed stories** are not this view: they use `archive` with the story-list data above, except that they have no `sorts` because each has its own order.

| Name | Contents |
| ---- | -------- |
| `title`, `description` | The heading and a sentence under it. |
| `lists` | (Hub) The story lists, each `{label, url, description}`. |
| `kinds` | (Hub) The indexes that have something to show, each `{label, url, count, count_label}`. A kind the archive mode switches off, or with nothing listed, is absent. |
| `total` | (Index) How many terms the index lists, already formatted. |
| `terms` | (Index) One page of terms, each `{name, url, count, count_label}`; `count_label` reads "3 stories". Only reviewed terms with at least one public story are listed. Empty when there is nothing to show. |
| `letters` | (Index) The first-letter links, each `{label, url, current}`, beginning with **All** and with `#` for digits and symbols. Empty when there is only one letter. Draw them as a list of links and mark the current one with `aria-current`. |
| `sorts` | (Index) **A to Z** and **Most used**, each `{label, url, current}`. |
| `pagination` | As for the story lists. |

A fandom's page (`archive-fandom.php`, or `archive.php`) also receives `related`: groups of the fandom's most used characters and relationships, each `{label, terms}` where a term is `{name, url, count_label}`. It is empty for every other kind of term, so a theme can loop over it unconditionally.

### Account pages (`account`)

Sign-in, registration, email confirmation, password reset and the profile are all the `account` view, told apart by the variant: `sign-in`, `register`, `resend`, `forgot`, `reset`, `profile` and `message` (a page that only reports a result). A theme can draw every one of them with a single `account.php`, or give one page its own look with `account-{variant}.php`. A theme that has no `account.php`, or no `account-form` part, uses the built-in theme's, so the pages always work.

| Name | Contents |
| ---- | -------- |
| `intro` | A sentence of introduction, or empty. |
| `notices` | Messages to show, each `{type, text}` where the type is `success`, `info`, `warning` or `error`. Give errors `role="alert"` and the rest `role="status"`. |
| `forms` | The forms on the page, each a bundled description. Hand each one to `lf_part('account-form', ['form' => $form])` and let the part draw it. |
| `links` | Links to other account pages, each `{label, url}`, drawn below the forms. |
| `shortcuts` | Links a signed-in member uses often, such as **My bookmarks** on the profile page, plus **Post New Story**, **My stories** and (for those who review stories) **Awaiting approval** for writers, each `{label, url}`. Draw them above the forms, under a small **Quick links** heading, and keep them quieter than the page's buttons. Empty on every other page. |

A form is `{id, action, csrf_token, submit, heading, fields, errors}`, and may also carry `intro`, a sentence to print under the heading (the **Your data and privacy** page uses it for a form that has no fields). The part prints the hidden `csrf_token` field itself, which every form must carry, and then fires `do_action('lf_form_fields', $form['id'])` once, inside the `<form>` and before the first field. Core uses that action to print the hidden spam-trap and timing fields on the registration, password-reset and confirmation-email forms; a theme that leaves the call out cannot register anyone, because those forms are then refused as sent without their timing check. Give the trap's wrapper, `lf-form__trap`, a rule that takes it off the screen without `display: none` (some programs skip fields that are not displayed): position it far off to the left, one pixel square, as Storybook's stylesheet does. A theme without the rule still works, but visitors see two odd extra fields. A field is `{name, id, label, type, value, autocomplete, hint, error, options}`; the type is `text`, `email`, `password` or `select`, and a select's `options` are `{value, label, selected}`. Print every value with `lf_e()`. Link each hint and error to its field with `aria-describedby`, and mark a field that has an error with `aria-invalid`. Passwords are never sent back to the page, so `value` is always empty for them. The form's `errors` are messages about the form as a whole, each `{message}`.

After the last field and before the button, the part fires `do_action('lf_form_options', $form['id'])` once. Core prints the **Keep me signed in** box there on the sign-in form, as `div.lf-form__field.lf-form__choice` holding `input.lf-form__checkbox` and its label; style those two classes. A theme that leaves the call out has no box, and nothing else changes.

Do not change the field names or the form's `action`: the account controller reads them.

### Search (`search`)

The search page tries `search.php`, then `archive.php`, then `index.php`. A theme that has no `search.php` falls back to `archive.php`, which has no form, so a theme should supply one (the built-in theme draws a form of its own if a theme has none). It receives the story-list data above, except that the page has no `sorts` (sorting is a field of the form) and `total` can read "More than 1,000", because a search counts no further than that and offers no page past the thousandth result.

| Name | Contents |
| ---- | -------- |
| `forms` | A list holding the one search form, `{action, submit, reset_url, filtered, fields}`. It is a plain `GET` form with no `csrf_token`. Hand it to a part such as `search-form`. A field is `{id, name, label, type, value, hint, options}`; the type is `search`, `text`, `number` or `select`, and a select's `options` are `{value, label, selected}`. Print every value with `lf_e()` and do not change the field names: the page reads them from the address. `filtered` is true while anything narrows the search, which is the time to open a disclosure of filters and to show **Clear search**. |
| `filters` | What the search is narrowed by, each `{label, remove_url}`. Show them as links that remove just that filter. |
| `notices` | Messages, each `{type, text}`. A search that is too long, too wide, or made only of one-letter words is refused and explained here instead of run. |
| `total` | How many stories matched, formatted; empty until a search has been made, so print it only when it is there. `stories` is empty too until a search has been made (words or filters), so a fresh Search page shows only the form; do not print a "no stories yet" message there. |
| `searched` | True when words or filters are in use. Use it to say "no stories match" instead of "no stories yet". |

### Reader features: bookmarks, progress and preferences

Signed-in readers can bookmark a story or a chapter, continue where they left off, and keep their reading choices in their account. Every action is a plain form with a token, so it works without scripts, and a theme never learns who is signed in: a guest simply receives empty lists.

| Name | Contents |
| ---- | -------- |
| `bookmarks` | On a story or chapter page, the buttons to draw, each `{scope, saved, label, form}`. `scope` is `story` or `chapter`, and `saved` says whether the reader already has the bookmark (the form then removes it). Empty for guests. Draw each with `lf_part('bookmark-form', ['form' => $button['form'], 'saved' => $button['saved']])`, or draw the whole group with a `bookmark-buttons` part. |
| `follow` | On a story page, a list of one `{following, label, form}` (empty for guests): the **Follow this story** or **Stop following** button. Draw it with `lf_part('bookmark-form', ['form' => $button['form'], 'saved' => $button['following']])`, or with a `follow-button` part. |
| `notices` | On a story or chapter page, what to tell the reader about their last action, each `{type, text}`; a notice may also carry `url` and `link` (an address and the words for it, empty when there is none), which the `notices` part prints after the text, for example "2 new chapters since you last read." with **Read the first new chapter**. Empty for guests, and drawn once. |
| `resume` | On a chapter page (and on a story page that holds its single chapter), `{label, percent}` when the signed-in reader has a saved place in that chapter, otherwise empty. Draw it with a `resume-button` part: a paragraph marked `data-lf-resume` and `hidden`, holding a button. The reading-position script shows the paragraph only when the saved place is further down than the first screen, so a theme never decides that. |
| `form` | A bookmark form is `{action, csrf_token, submit, hidden}`, and a form that adds a bookmark may also carry `option`, `{name, label}`: a tick box to print inside the form (`<input type="checkbox" name="{name}" value="1">`), which follows the story with the bookmark. Print a `csrf_token` field and one hidden input for each `hidden` entry, and do not change any name or value: the controller reads them. |

The **bookmarks** page (`bookmarks.php`, falling back to `archive.php`) receives the story-list data, with `notices`, and each story card also carries `chapter_title` and `chapter_url` (empty when the whole story is bookmarked) and `remove`, a bookmark form to draw next to the card. A theme without `bookmarks.php` still shows the list through `archive.php`, but with no way to remove a bookmark, so supply one. Each card also carries `follow`, `{following, label, form}`, a form that follows or stops following the story.

The **Continue reading** page (`continue.php`, falling back to `bookmarks.php`) receives the story-list data with `notices` and `clear` (`{url, label}`, a link to the confirmation page, empty when the list is empty). Each card carries `chapter_title` and `chapter_url` (where to resume), `read_on` (a date) with `read_on_datetime` (its machine value), `finished` (true when the last published chapter was reached), `progress` (such as "37% through", empty when none or finished), `whats_new` (such as "2 new chapters", empty unless the reader follows the story and asked to be told), and `forget`, a bookmark-style form to draw next to the card.

The **Updated stories** page (`updates.php`, falling back to `bookmarks.php`) receives the story-list data with `notices` and `stop_all` (`{url, label}`). Each card carries `whats_new`, `new_url` (the first new chapter, empty when only a chapter was revised) and `stop`, a bookmark-style form. The confirmation pages that ask before **Clear the list** and **Stop tracking all** reuse the `account` view with one form that has no fields.

The reading-position script (`assets/js/reading-position.js`) is loaded by core on chapter pages for a signed-in reader, from the `lf_footer` hook, and finds the chapter text by the class `lf-chapter__text`, so a theme must keep that class on the element that holds `chapter.html`. It stores how far down that element the reader got, as a whole number from 0 to 1000, and does nothing when the element is missing, when the chapter fits on the screen, or for a guest.

A signed-in reader's saved colour scheme, text size and reading width reach a theme's script as three `<meta>` tags that core writes into the head, before the theme's own `lf_head` output: `lf-reader-prefs` (a JSON object of the saved choices, empty when none), `lf-reader-save` (the address to post a change to) and `lf-reader-token` (a token that works once). A script that stores its own preferences, like Storybook's `js/reader.js`, applies the saved choices first and posts `csrf_token`, `script=1`, `scheme`, `size` and `width` to that address after each change; the reply is JSON holding the token for the next change. The accepted values are `system`, `light`, `dark` for `scheme`; `default`, `small`, `large`, `xlarge` for `size`; and `default`, `narrow`, `wide` for `width`. A theme that ignores the tags still works, and readers can set the same choices on their account page.

The colour choice in the header is one button, drawn by `parts/scheme-switch.php`: a `<button type="button">` inside a `lf-js-only` wrapper, carrying `data-lf-pref="scheme"` (the hook the reader script finds), `data-lf-cycle="system dark light"` (the order of the presses), `data-lf-name`, and for each of the three values `data-lf-state-*`, `data-lf-press-*` and `data-lf-label-*` (the words for the accessible name and the visible label). Three inline SVG icons drawn in `currentColor` sit inside, and the label is in a `data-lf-scheme-label` span. The script sets `data-lf-mode` on the button to the current value and rewrites its `aria-label` ("Colours: matching your device. Press for dark") on every press, with no live region, and the stylesheet shows only the icon for the current mode. The part holds markup only; the cycling is in `js/reader.js`, which saves to the account once after a short pause, so several quick presses make one save. The stored value is always one of `system`, `light` and `dark`. The size and width controls are still dropdowns in `parts/reader-controls.php`.

**Reader mode** is a quiet layout of a chapter that a reader switches on and off with one button (in the `reader-controls` part) or the `r` key, and that is remembered for them: in the browser, and in the account of a signed-in reader. The reader script sets `data-lf-reader-mode="on"` on the root element from the stored choice before the first paint (it is the same mechanism as `data-lf-size`, `data-lf-width` and `data-lf-scheme`), and a theme styles it with plain CSS. Nothing is removed from the page's markup: the stylesheet only hides parts, and only on a page that has the button, so write the rules as `html[data-lf-reader-mode="on"]:has([data-lf-reader-exit]) :is(.lf-site-header-wrap, .lf-site-footer, …)`. Hide the site header and footer, the feed link, bookmark, follow and download buttons, comments and the reader controls; keep the title, the notes, the text, the end notes and the previous and next links; cap the measure with the reading-width variable and give the text generous spacing. The part prints the **Reader mode** button (`data-lf-reader-toggle`, `aria-pressed`, `aria-keyshortcuts="r"`) and a bar (`.lf-reader-bar`) that stays reachable while the controls are hidden, with **Leave reader mode** (`data-lf-reader-exit`) and **Reading settings** (`data-lf-reader-settings`, which sets `data-lf-reader-controls="open"` on the root so the hidden controls come back). Keep those attributes, because `reader.js` finds the elements by them; a theme that does not print the part simply never offers the mode, and the stored choice does nothing there.

The account's **How to open a story** choice (`view`: `chapters` or `whole`) is applied by core, on the server, so a theme needs no code for it. A signed-in reader who chose `whole` is sent with a temporary redirect from a chaptered story's page to its whole-story page, unless the whole story is over the word cap, the page is switched off, or the address carries `?view=chapters`.

Later views add their own data here as they are built.

## Hooks for features

A feature adds what it needs in one place, and every theme gets it.

| Hook | Kind | Purpose |
| ---- | ---- | ------- |
| `lf_head` | Action, receives the view | Print markup inside `<head>`. |
| `lf_body_open` | Action, receives the view | Print markup right after `<body>`. |
| `lf_footer` | Action, receives the view | Print markup before `</body>`. |
| `lf_form_fields` | Action, receives the form's `id` | Fired by the `account-form` part inside each form. Prints the hidden fields of a protected form. A theme calls it once per form and prints nothing itself. |
| `lf_form_options` | Action, receives the form's `id` | Fired by the `account-form` part before the button. Prints the **Keep me signed in** box on the sign-in form. |
| `lf_styles` | Filter, `array<handle, path>` | Add stylesheets. |
| `lf_scripts` | Filter, `array<handle, path>` | Add scripts, loaded with `defer`. |
| `lf_body_class` | Filter, `list<string>` | Add classes to `<body>`. |
| `lf_document_title` | Filter, `string` | Change the whole `<title>`. |
| `lf_navigation_items` | Filter, list of `{label, url, current?, children?, section?}` | Add items to the main menu (`children` is an optional list of `{label, url, current?}` for a drop-down, one level). Core uses it to append an **Admin** item for signed-in people who may use the admin area, so `lf_navigation()` can show one more item for staff than for readers; a theme needs no code for it and must not hide or reorder it by who is signed in. |
| `lf_footer_items` | Filter, list of `{label, url, current?}` | Add links to the footer list that `lf_footer_links()` prints. Core adds the pages an administrator placed in the footer. Addresses must be paths on this site, like menu items. |
| `lf_privacy_policy` | Filter, `{label, url}` or null | The privacy policy link that `lf_privacy_link()` prints. Core supplies it from the page the administrator chose. |
| `theme_option_fields` | Filter, list of field definitions | Declare theme options (see below). |

Stylesheets and scripts must be paths on this site, starting with a single `/`. Anything else is ignored, so the Content-Security-Policy, which allows only this site's own files, keeps meaning what it says. A theme that needs more calls the `csp_directives` filter and takes responsibility for it.

```php
add_filter('lf_styles', function (array $styles): array {
    $styles['my-feature'] = '/content/plugins/my-feature/style.css';

    return $styles;
});
```

## Theme options

Declare options in `functions.php`. They appear on **Appearance > Theme options** and are read in templates with `lf_option()`.

```php
add_filter('theme_option_fields', function (array $fields): array {
    $fields[] = [
        'key' => 'accent',
        'label' => 'Accent colour',
        'type' => 'color',
        'css_variable' => '--lf-accent',
        'hint' => 'Used for links and buttons.',
    ];
    $fields[] = [
        'key' => 'width',
        'label' => 'Reading width',
        'type' => 'select',
        'css_variable' => '--lf-reading-width',
        'choices' => ['38rem' => 'Narrow', '46rem' => 'Medium', '60rem' => 'Wide'],
    ];
    $fields[] = ['key' => 'show_sidebar', 'label' => 'Show the sidebar', 'type' => 'checkbox'];

    return $fields;
});
```

| Key | Meaning |
| --- | ------- |
| `key` | Lower-case letters, digits and underscores, starting with a letter. |
| `label` | The label on the screen. |
| `type` | `color` (a `#rrggbb` value), `select`, `checkbox`, or `image` (one uploaded picture). |
| `choices` | For `select`: value => label. |
| `css_variable` | Optional, for `color`, `select` and `image`: a custom property such as `--lf-accent`. For `image` it holds `url("…")` of the uploaded picture. |
| `pictures` | Optional, for `select`: `['variable' => '--lf-header-picture', 'upload' => 'header_upload']`. See "Pictures" below. |
| `default` | The starting value, for options without a CSS variable. An `image` never has one. |
| `hint` | Help text under the field. |

### Pictures

An `image` field gives the administrator a file input on the options screen. The picture goes through the same checks as a story cover (a real JPEG, PNG or WebP, never SVG; re-encoded under a generated name; at most 1600 pixels wide, with a smaller preview), and is stored under `content/uploads/theme-headers/uploaded/`. The form becomes a file form on its own while the theme has an image field. Replacing or removing the picture deletes the old files, and an upload that fails keeps the previous picture. Nothing is printed, and no custom property is written, until a picture is set.

A `select` with a `pictures` setting also offers the pictures an administrator has added by FTP to `content/uploads/theme-headers/`, which a theme update never touches. A file is listed when its name is `banner-{words}.{jpg|jpeg|png|webp|svg}` in lower case (`banner-sea-glass.jpg` is "Sea glass"), a picture is really the kind its extension says, and an SVG carries no script, event handler or reference to another file. When `upload` names an `image` field that holds a picture, the select lists **Uploaded picture** as well.

The chosen picture reaches the stylesheet as the custom property named in `variable`, in the generated options stylesheet. Its address is never written into a template. The select's value is `file:{file name}` for a picture from the folder and `upload` for the uploaded one, and a value that no longer matches a file (it was deleted) falls back to the field's default. In a template print the kind with `lf_option_class('header_image')`, which gives `file` or `upload` for these two and the plain value for any other choice, so one rule per kind is enough:

```css
.lf-site-banner--file,
.lf-site-banner--upload { background-image: var(--lf-header-picture); }
```

A settings file (**Settings > Export and import**) never carries a picture: pictures are left as they are on import.

**An option with a CSS variable never has a default of its own.** It starts as "use the theme's own value", and nothing is written to the stylesheet until an administrator picks something. The options stylesheet loads after the theme's, so a default would silently replace the design you chose. Put your real default in `style.css`, and let the variable override it only when chosen:

```css
:root { --lf-accent: #7a3b1f; }
a { color: var(--lf-accent); }
```

Select values for an option with a CSS variable may only use letters, digits and `. % , ( ) _ -` and spaces, because they are written into a stylesheet.

## What belongs in a theme and what does not

A theme is presentation only. If an experienced theme author could not safely rewrite a file from a blank page using only this document, something in it belongs in core.

- Do not define functions in a theme file for anything the application depends on: no security checks, no token handling, no sanitising, no hashing.
- Do not copy markup that depends on a feature being switched on. The application fires an action at the right place (`lf_body_open`, `lf_footer`) and the feature prints its own markup there.
- Do not declare a Theme Option for something that belongs to the site, such as the footer text: theme options are stored per theme and would be lost to view when the theme is switched. Print site-wide text with its tag (`lf_footer_text()`).
- Do not copy shared scripts or images into each theme. Shared files belong in the top-level `assets/` folder and are addressed with `lf_asset_url()`.
- Do not read the database, configuration, request, cookies or session. A template receives the data its view defines, and nothing else.
- Do not use inline `style` attributes, inline `<style>` blocks, or inline scripts. The Content-Security-Policy refuses them.
- Class names use the `lf-` prefix, so another theme can restyle every part without editing a template.
- Pages for a signed-out visitor are cached (Settings > Cache), so the same HTML may be sent to many people. Print nothing in a template that differs from one signed-out visitor to the next (a name, an address, a token, the time); anything that does is added by the application or by a plugin through the hooks, which already take care of it.

The template tags are the boundary between a theme and the application. PHP cannot stop a theme that deliberately reaches around them, so only install themes you trust.

## Phone layout and horizontal rules

Every bundled theme follows three conventions that a theme of your own should share. On a narrow screen (up to `40rem`) the header is compact: a smaller title, a main menu on as few rows as it fits, and the account links, colour button and theme list sharing one row of tools instead of one row each. Tap targets there, including the menu's drop-down button and the colour button, are at least 44 pixels. Nothing may push the page sideways at 320 pixels or with text enlarged to 200 percent: the bundled themes set `overflow-wrap: anywhere` on `body`, give multi-column grids one `minmax(0, 1fr)` column, and let buttons and the download menu wrap. A story card in a listing puts the cover beside its title, author and facts, and everything after them (ratings, warnings, fandoms, characters, relationships, tags, summary) runs across the whole card; this is done with a floated cover and `clear: both` on `.lf-story-card__terms` and `.lf-story-card__summary`, so it needs no change to the card's markup. And `hr` is styled at every width, not only in the responsive rules, in light and dark colours from the theme's own tokens, with a plain thin rule when printed; a scene break inside a chapter (`.lf-chapter__text hr`) keeps its own short line.

## Bundled themes

**Storybook** (`content/themes/storybook/`) is the default theme and the fuller example. It shows two patterns worth copying:

- **Reader preferences without inline code.** A small script in `assets/js/reader.js`, added from `functions.php` with the `lf_head` action, stores the reader's colour scheme, text size and reading width in the browser and sets `data-lf-scheme`, `data-lf-size` and `data-lf-width` on the root element. The stylesheet answers those attributes with custom properties, so no style or script is ever written into a template. The colour control is one button that steps through Auto, Dark and Light (see above). Controls that need the script carry `lf-js-only` and stay hidden until the script has added `lf-js` to the root element, so the page works without scripts.
- **Light and dark colours as tokens.** All colours are custom properties on `:root`, redefined under `@media (prefers-color-scheme: dark)` guarded by `:root:not([data-lf-scheme="light"])` and again under `:root[data-lf-scheme="dark"]`, so a reader's manual choice wins over their device setting.

**Rosewine** (`content/themes/rosewine/`) and **Lavender Mist** (`content/themes/lavender-mist/`) start from Storybook's templates and show three more patterns:

- **Gradients as tokens.** Each colour scheme block also defines `--lf-grad-header`, `--lf-grad-page`, `--lf-grad-card`, `--lf-grad-accent`, `--lf-grad-button`, `--lf-grad-button-hover`, `--lf-grad-wash`, `--lf-grad-tag` and `--lf-grad-rule`, and `--lf-header-text` for text on the header and footer. A gradient section near the end of the stylesheet applies them, so a restyle changes the tokens and dark mode follows. Check text against every colour a gradient passes through, not only its first stop; the theme tests do this for these two themes.
- **A scripted dropdown as an enhancement.** Browsers that support `appearance: base-select` style the select's own list from the stylesheet, inside `@supports`. For the others, `assets/js/select-menu.js` (added from `functions.php` after the reader script) hides each `select.lf-select` and `select.lf-form__input`, draws a button and a listbox with the `lf-menu` classes, and writes the choice back into the real select and fires its `change` event, so the reader script and forms keep working. Without the script the plain select shows.
- **A page or post as one card.** The chapter, page and news post templates keep their ordinary markup; the stylesheet turns the outer element into a rounded card and lets the heading and the chapter links run to its edges with negative margins taken from one `--lf-chapter-pad` custom property.

**Classic Archive** (`content/themes/classic-archive/`) also starts from Storybook's templates, with the same files and parts, and shows two patterns:

- **An optional decorative picture.** Three pictures ship in the theme's `assets/images/` folder. A `checkbox` option (`show_header_image`, default off) decides whether `header.php` prints the band, and a `select` option without a `css_variable` (`header_image`) supplies a modifier class through `lf_option_class()`, so `lf-site-banner--dusk` is the rule that names `assets/images/banner-dusk.svg`. The same select has a `pictures` setting and a sibling `image` field (`header_upload`), so it also lists pictures added by FTP and the administrator's own upload, which one rule per kind (`--file`, `--upload`) draws from `--lf-header-picture`. Nothing is injected over the stylesheet unless one of those two is chosen, and no template carries an inline style. The band is `aria-hidden` and left out of the print rules.
- **A card drawn from the same data in another layout.** `parts/story-card.php` reads the same `story` array and sorts its `term_groups` by `type`: the first rating becomes a square, fandoms become a bold line, and every other group becomes one tag list with an `lf-tag--{type}` class. It derives nothing about meaning (a rating's colour, whether a warning "applies"), because the vocabulary is the site's own.

## The built-in theme

When no theme is chosen, or the chosen one is missing or broken, a plain built-in theme draws the site. It is a complete, small example of the rules above and is a good place to start. It is never listed as an installed folder and cannot be replaced by a folder with the same name.
