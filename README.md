# Lumora Fiction

Write, share, and get lost in a story.

A self-hosted story archive and publishing platform for fanfiction, original fiction, and serialised stories. Built for writers, readers, and archive administrators, with the tools to create, publish, organise, and discover stories. 

- **Project site:** [coding.unloved-heart.net/scripts/lumorafiction](https://coding.unloved-heart.net/scripts/lumorafiction)
- **GitHub:** [intothisshadow/LumoraFiction](https://github.com/intothisshadow/LumoraFiction)

**Contents:** [Requirements](#requirements) · [Installing](#installing) · [Signing in](#signing-in) · [Features](#features) · [Screenshots](#screenshots) · [More documentation](#more-documentation) · [License](#license)

## Requirements

Lumora Fiction runs on ordinary shared hosting. You need no SSH, Composer or Node.js on the server: it is installed and updated from the browser.

| | Minimum | Tested | Recommended |
| --- | --- | --- | --- |
| PHP | 8.3 | 8.3, 8.4, 8.5, 8.6 | 8.5 |
| MySQL | 5.6.4 | 5.7, 8.0, 8.4 | 8.4 or newer |
| MariaDB | 10.0.5 | 10.4, 10.11, 11.8 | 10.11 or newer |

- **Web server:** Apache with `mod_rewrite` and `.htaccess` files allowed.
- **Required PHP extensions:** `pdo`, `pdo_mysql`, `session`, `json`, `mbstring`, `zip`.
- **Recommended PHP extensions:** `fileinfo`, `gd`, `intl`, `openssl`, `curl`. Story covers and author pictures need `gd`, and PDF downloads need `dom`, `mbstring` and `iconv`.

The minimum is the oldest version the installer accepts. Every release is tested on PHP 8.3 to 8.6 with MariaDB 11.8; the other database versions listed were tested earlier in development, with part of the test suite. Other versions within these ranges are expected to work, but are not necessarily included in the current release test suite.

Only versions their vendor still maintains are actively supported. Of those tested, that is currently PHP 8.3 (security fixes only), 8.4, 8.5 and 8.6, MySQL 8.4, and MariaDB 10.11 and 11.8. See [docs/INSTALLATION.md](docs/INSTALLATION.md) for the details, including writable folders.

## Installing

1. Create an empty database and a database user with full rights on it, using your host's control panel.
2. Upload the Lumora Fiction files to your web space, in the site's root folder or a subfolder.
3. Open the site in your browser. You are taken to the installer automatically; if not, go to `/install/` on your site.
4. Fill in the database details, the site name and address, and the first administrator account, then choose **Install Lumora Fiction**.

The installer checks your server and database first, tells you plainly if something needs fixing, and removes what it created if it fails part-way, so you can correct the problem and try again. When it finishes it deletes its own folder; if your host does not allow that, it tells you to delete the `install` folder yourself, and you should. Details and tips are in [docs/INSTALLATION.md](docs/INSTALLATION.md), and fixes for common problems are in [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md).

## Signing in

Open `/admin/` on your site and sign in with the login name (or email address) and password you chose during installation. Administrators, Editors, and Authors can use the admin area; Readers cannot, and sign in at `/account/sign-in`, as anyone with an account can. Your login name is private and used only to sign in; your display name is what readers see.

Tick **Keep me signed in** to stay signed in after closing the browser; leave it unticked on a shared computer. **My account > Sign out everywhere** ends your sign-in on every device. Administrators set how long a browser is remembered (30 days by default), or switch the box off, under **Settings > Security**, where they can also require the password again before the admin area.

Every account has one of four roles:

- **Administrators:** full access to site configuration and management.
- **Editors:** review and manage submitted stories, write news, and moderate comments.
- **Authors:** write and manage their own stories.
- **Readers:** browse the archive and use reader features.

## Features

### Writing and publishing

- **Stories and chapters.** Authors create and edit stories, organise chapters, and describe their work with classification lists and other details. Every story needs a rating before it is published.
- **Covers and profiles.** Authors can add a cover and an author profile. Covers come from a personal picture library, so one picture can serve several stories.
- **Chapter editor.** Authors can write chapters in a Visual, Markdown, HTML or plain text editor with a live word count and separate **Save draft** and **Publish** buttons. Writers see the existing fandoms, characters, relationships and tags as they type.
- **Drafts and approval.** Authors preview drafts before publishing. Editors and Administrators review stories waiting for approval and can approve them or send them back with a reason.
- **Notes and history.** Chapters can have notes before and after, a whole story can have notes after it, and earlier versions of chapters are kept.
- **Managing your work.** Story copying, trash and recovery, notifications, and bulk actions.
- **Series and collections.** Authors can group their own stories into ordered series. Stories from many authors can be gathered into collections, started by Authors, Editors or Administrators as the site allows; each story is added by its own author.

Four plugins are included with Lumora Fiction. Each is off until an Administrator turns it on.

- **Sweep** shows what a long-running archive can clean out (old chapter versions, expired trash and links, accounts that never confirmed, unused tags and fandoms), previews it and removes it only on confirmation.
- **Visitor Stats** counts story views on your own site without cookies or personal data.
- **eFiction Importer** moves an eFiction 3.5 archive to Lumora Fiction (see [Importing and exporting](#importing-and-exporting)).
- **Dummy Content** fills a test copy of the site with placeholder users, stories and more, and removes it again. It is for development only and does not load on a site installed normally.

### Reading experience

- **Finding stories.** Browse new, updated and completed stories, explore indexes of fandoms, genres, tags, ratings and warnings, and search by words with filters for classification, status, language and length. Only published work is ever shown.
- **Chapters.** Each story has its own page and each chapter its own address, with previous and next links.
- **Single-page reading.** A story with several chapters can be read on one page, in order, with a contents list, searchable and printable. A reader can choose to open stories that way every time.
- **Your place in the archive.** Signed-in readers can bookmark stories and chapters, follow stories, and pick up where they left off.
- **Comfortable reading.** Readers set their own colours, text size and reading width, remembered in their browser, or in their account when signed in. **Reader mode**, a button or the R key, hides everything but the chapter and is remembered.
- **Downloads.** Stories can be downloaded as EPUB, PDF or HTML, unless the administrator or the author turns that off.

### Reader interaction

Anyone, signed in or not, can leave one-click kudos on a story. Each writer, and the administrator for the whole site, can switch that off.

Signed-in readers can comment on chapters and reply to one another, one level deep. Administrators and Editors moderate comments, writers moderate those under their own stories, and writers can turn comments off where the site allows it. News posts keep readers informed about the site, and can take comments too when the administrator and the post allow it.

### Feeds and discovery

Feed readers can follow the site as RSS or JSON Feed. There are feeds for the whole archive and for the news, and separate feeds for an author, a fandom, a category, a character, a relationship, a genre, a tag, a series, a collection or one story's new chapters, plus feeds of a story's comments, which are off until turned on. Administrators choose which kinds to offer. Pages link to their own feed. A feed only ever lists what a visitor can already read.

### Importing and exporting

- **Moving from eFiction.** The bundled eFiction Importer plugin brings an eFiction 3.5 archive across: authors, stories, chapters and, if you choose, reviews, favourites, news and pages. It shows a preview first, gives a report, and offers a way to undo the import.
- **Bringing your own stories.** Authors can import their own work from an archive download or from any HTML file. For Archive of Our Own, Squidgeworld or any other site running the same software, upload the HTML or EPUB download of each work. The fandoms, characters, relationships, tags, rating, warnings, series and dates it carried come with it. There is a preview before you confirm, a report afterwards, and an **Undo this import**.
- **Exporting.** Every author can export their stories, with their chapters, classification and dates, as a documented ZIP. Administrators can also export any author's stories or the whole archive.
- **Reading copies.** Single stories can be [downloaded as EPUB, PDF or HTML](#reading-experience).

### Themes and appearance

Four themes are included, each with light and dark colour schemes that readers can switch between using a button in the header.

- **Storybook** (the default)
- **Rosewine**
- **Lavender Mist**
- **Classic Archive**, a traditional fandom-archive presentation with compact story blurbs, a filter sidebar on the Search page and an optional picture band under the header.

An Administrator can preview any theme on the whole site before using it, can let visitors choose their own theme, and can add a footer text (a disclaimer, say) that every theme prints and that is kept when the theme changes.

### Administration

**Setting up the archive**

- Choose whether it hosts fanfiction, original fiction, or both.
- Decide who may register and who may publish (anyone with an Author account, only approved Authors, or only staff for a single-author site), and how new writers are moderated.
- Set the site's time zone. Each signed-in person can choose their own.

**Classification**

- Manage the classification lists. A new site starts with the common ratings and Not Rated; starter lists for ratings, warnings and relationship categories are optional.
- Give the kinds of classification your own names, such as "Pairings" instead of "Relationships", and limit tags to ones you add yourself.
- Load a vocabulary from a CSV or JSON file under **Classification > Import terms**, and see what would be added before anything is saved. A starter list of about 150 common tags can be downloaded there; it is a starting point to prune, not a standard. A few of its tags, such as Violence, Dubious Consent and Major Character Death, describe content: they are ordinary tags and do not replace ratings or archive warnings. The file format is described in [docs/TERM-IMPORT.md](docs/TERM-IMPORT.md).

**Content and people**

- Manage users, including adding one by hand with an emailed link to choose a password.
- Manage news (with an optional featured picture), uploaded pictures, and moderation of comments on chapters and news posts.
- Write static pages such as About, FAQ, Terms of Service and a Privacy Policy, and link them from the menu or the footer.
- Answer a data request by exporting or deleting an account.

**Site and extensions**

- Manage themes and plugins. A single plugin or theme can be installed or updated from a ZIP, or from its GitHub release when it says where it is published, and a later update of the whole site never replaces it with an older copy. A theme's or plugin's README can be read in the admin.
- See problems with the site in one alerts screen.
- Ask search engines to stay away, or let them find the site through a sitemap.
- Redirect old addresses to new ones.
- Copy a site's settings to another site with a file.

See the [user guide](docs/USER-GUIDE.md) and the [administration guide](docs/ADMINISTRATION.md).

### Security and privacy

- **Sign-in and forms.** Sign-in is throttled after repeated failures, password resets use single-use expiring links, registration forms are protected against automated sign-ups, and security events are logged without recording what visitors typed. HTTPS-only mode and trusted-proxy settings are available. See the [security guide](docs/SECURITY.md).
- **Caching.** Public pages are sent with cache headers and answered with a short "not modified" reply when a visitor already holds them, and LiteSpeed Cache is told which pages to forget when a story, chapter, comment or news post changes (**Settings > Cache**). Nothing is ever cached for a signed-in reader, a draft, the admin or an account page.
- **Install counter.** An anonymous install counter is available and is **off unless an Administrator turns it on** under **Settings > Privacy**. When on, the site sends three things, about once a month and only when an Administrator opens an admin page: a random install ID, the Lumora Fiction version and the PHP version. It never sends the site's address or name, an email address, any story, setting or visitor information. The ID belongs to the site address, so a copy or a move to another address gets its own. Turn the switch off at any time; nothing on the site depends on it.

### Updates and maintenance

- **Updates.** Updating needs no FTP or SSH. Under **Maintenance > Updates** an Administrator sees what is installed and whether a newer release exists, reads its release notes, checks GitHub for it (by hand, or automatically once a day or week if they turn that on) or uploads the release ZIP, reviews what the update will do, and confirms. A release downloaded from GitHub must match its published SHA-256 checksum; for an uploaded ZIP, paste the checksum to have it checked too. The package is also checked against the server. The files and the database are backed up first, visitors see a maintenance notice while it runs, and if anything goes wrong the site is put back as it was. An interrupted update can be resumed or cancelled. Your configuration, uploads, and any plugin or theme the release does not ship are never touched.
- **Backups and maintenance mode.** **Maintenance > Backups** makes, downloads, restores and deletes backups on demand, and a downloaded file is named after its site. A backup holds the application files and the database, but not uploaded pictures (`content/uploads/`) or `config/config.php`, so copy those yourself. **Maintenance > Maintenance mode** takes the public site offline for visitors, now or on a schedule, while Administrators keep working; a banner on every admin screen says when visitors are being turned away, and why.
- **Moving the site.** If the site moves to a new domain, to HTTPS or to another folder, the admin shows an alert that the saved address no longer matches. It leads to a screen that suggests the new address, which you can correct and confirm, or keep the old one for a site that is meant to answer under two names. The saved address is never changed without that confirmation.

## Screenshots

### Themes

| Storybook | Rosewine |
| --- | --- |
| ![Storybook home page: recently published stories with their classification, beside a news column, on warm cream](https://github.com/intothisshadow/LumoraFiction/raw/main/docs/screenshots/theme-storybook.webp) | ![Rosewine home page: the same stories and news under a deep wine gradient header](https://github.com/intothisshadow/LumoraFiction/raw/main/docs/screenshots/theme-rosewine.webp) |
| **Lavender Mist** | **Classic Archive** |
| ![Lavender Mist home page: the same stories and news under a blue to lavender gradient header](https://github.com/intothisshadow/LumoraFiction/raw/main/docs/screenshots/theme-lavender-mist.webp) | ![Classic Archive home page: navy header and menu above compact story blurbs with rating symbols](https://github.com/intothisshadow/LumoraFiction/raw/main/docs/screenshots/theme-classic-archive.webp) |

### Reading experience

![A chapter page with the story and series links, text size and reading width choices, Reader mode button and chapter text](https://github.com/intothisshadow/LumoraFiction/raw/main/docs/screenshots/reading-chapter.webp)

### Writing and publishing

![The chapter editor with author's notes, a choice of Visual, Markdown, HTML or plain text, a word count and the formatting toolbar](https://github.com/intothisshadow/LumoraFiction/raw/main/docs/screenshots/writing-chapter-editor.webp)

### Administration

![The Classification screen listing fandoms, characters, relationships, genres, tags and other lists with the number of terms in each](https://github.com/intothisshadow/LumoraFiction/raw/main/docs/screenshots/admin-classification.webp)

## More documentation

- [docs/INSTALLATION.md](docs/INSTALLATION.md): requirements, installation, and first sign-in.
- [docs/USER-GUIDE.md](docs/USER-GUIDE.md): accounts, writing, publishing, reading, and browsing.
- [docs/ADMINISTRATION.md](docs/ADMINISTRATION.md): classification, users, settings, themes, plugins, and maintenance.
- [docs/SECURITY.md](docs/SECURITY.md): sign-in protection, spam protection, and deployment considerations.
- [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md): fixes for common problems.
- [docs/THEME-DEVELOPMENT.md](docs/THEME-DEVELOPMENT.md) and [docs/DEVELOPER-APIS.md](docs/DEVELOPER-APIS.md): for theme and plugin authors.

## License

GPL-3.0-or-later. See [LICENSE.md](LICENSE.md).
