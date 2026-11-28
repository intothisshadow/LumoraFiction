# Dummy Content

Makes placeholder users, fandoms, tags, stories, chapters, bookmarks, comments, news posts, pages, series, collections and kudos so you can see how themes, lists, search and feeds behave with a lot of content, and removes them again in one step. It is for development and testing copies of the site only.

## Turning it on

1. Open `config/config.php` of the **development** copy of your site and add the line `'environment' => 'development',` (or `'testing'`). The installer writes `'production'`, and a missing line counts as production.
2. Open **Plugins** and press **Turn on** for Dummy Content. On a site that is not flagged for development the plugin refuses to start and says why.
3. A new entry, **Dummy content**, appears under **Maintenance**.

Never set the environment to development on a site with real readers: the plugin would then let an administrator fill the archive with placeholder stories.

## Making content

Choose how much to make and press **Make dummy content**:

- **Users**: most become authors, the rest readers. They are real accounts that appear in lists and have author pages, but nobody knows their password, so none of them can sign in.
- **Fandoms** and **Tags**: new ones are made, and each fandom also gets a few characters and relationships of its own. A few tags and fandoms are used far more than the rest, as on a real archive.
- **Stories**: about 85 of every 100 are published; the others are drafts, waiting for approval, or unpublished. About a third are one chapter, the rest serials up to the length you set, and every work status appears. Ratings, genres, categories, warnings and relationship categories are taken from the ones your site already has (set them up under **Classification** first if you want stories to carry them).
- **Chapters**: made along with the stories. Some published stories have an unpublished last chapter, so you can check that readers do not see it.
- **Bookmarks**: made for the generated users on generated published stories.
- **Comments**: the number of comments in all, replies included. They are made by the generated users under published chapters of generated stories, never under a draft or unpublished chapter, and in every state the **Comments** screen shows: published, waiting for approval, hidden, spam, and published but reported (with real reports from other users, never from the commenter). Some are written by the story's own writer, so the **Author** badge shows, and those are never held. A few are long and a few have line breaks; they are plain text with no links. About a quarter are replies, one level deep, each under a published comment on the same chapter (replies are skipped while **Settings > Comments** has replies turned off). A share of the stories and chapters get comments switched off, as if the writer had turned them off, and nothing is written under those. The first five comments of a run take each state in turn, so even a small run shows all of them.
- **News posts**: published posts and drafts, a few pinned, dated over the last several months, with text that has been through the site's HTML cleaner. They are written by a generated user who may publish news, or by you when there is none (generated users are only ever authors and readers).
- **Pages**: static pages named About, FAQ, Terms of Service, Privacy Policy, Contact and so on, up to sixteen, each made once and in that order, so a small number gives the pages most sites have. Some are drafts, some are in the menu, some in the footer, with an order. A page whose address is already used by one of your pages or by the site itself is skipped, and the report says how many were made.
- **Series**: generated authors group their own generated stories, in the order the stories were made. Most have two to six parts and some only one, a story is only ever in one series, and the first holds a draft or unpublished story when there is one, so you can check what readers see. Fewer are made than you ask for when there are not enough stories left that are not in a series.
- **Collections**: made by generated authors from generated stories. The first is open, with stories accepted and others waiting for approval; the second is closed and holds only its curator's own stories; the third is empty; the rest are a mix that includes private ones.
- **Kudos**: from generated users and guests on published generated stories, a few stories getting far more than the rest, never twice from the same giver on one story and never from the story's own writer. About one story in twelve (at least one of two or more) is set not to take kudos, and gets none.
- **Seed**: with the same seed and numbers you get the same titles, text and links. Leave it empty for something different every time.

Comments, news posts, pages, series, collections and kudos are only made when their number is above 0, which is the starting value, so a run that leaves them alone gives what it always did. Comments need generated stories, and generated users to write them: with none, only your own account comments. Series, collections and kudos need generated users and stories. Switching series, collections or kudos off in the site's settings skips that kind, and collections are also skipped when authors may not start one.

Runs add up. A large run takes a while (about twenty seconds for sixty thousand stories on a laptop) and fills the database, so stay on the page until it reports.

## Removing it

The **Remove dummy content** box deletes everything the plugin made, its chapters, its comments with their replies, reports and comments-off settings, its news posts (with any comments on them) and pages, its series, collections and kudos, and every bookmark, reading place, follow, kudos and series or collection entry that points at a generated story or account, including ones a real person added. Your own series and collections are never deleted: they lose only the generated stories, and a series' parts are numbered again. Then it recounts how many stories each remaining fandom and tag has. Other content you or anyone else wrote is never touched. The plugin keeps its own list of what it made in a table of its own; turning the plugin off does not delete the table or the content.
