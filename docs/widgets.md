# Appearance, widgets and readers

Version 1.1 adds a picture and logo for you, custom links, widgets, a newsletter list, reader accounts and Google Analytics. Everything is in the admin menu: **Appearance**, **Widgets** and **Audience**.

## Your picture and logo

Under **Appearance** you can upload a picture of yourself (cropped to a square) and a site logo (shrunk to fit). Only themes that show them use them; the page tells you whether yours does. The pictures are kept when you switch themes. Both are saved under `uploads/site/`.

## Links

A link gives a post, page, topic, another address on your server or another website a short address on your blog, such as `/docs`. Visitors who open it are redirected (302, or 301 if you choose permanent). Tick "Show in the menu" to list it next to your pages. Links cannot reuse the address of a post, a page or a reserved word like `admin`.

## Widgets

Widgets fill the areas a theme offers. Open **Widgets**, choose where to put one, add it, fill it in and drag it where you want it. Save when you are done. Widgets are stored in `data/widgets.php` by area name, so they stay when you switch to a theme that has an area with the same name.

| Widget | What it does |
| --- | --- |
| Text | Markdown, with the Themestrap Markdown editor |
| Custom HTML | Your own HTML. Scripts and styles are removed; the site's security rules block them anyway |
| About me | Your picture, name and bio |
| Newsletter | Collects email addresses (list and CSV export under Audience). The blog does not send email |
| Share | Share buttons and a copy-link button |
| Follow me | Links to your profiles, email and RSS |
| Search | A search box |
| Recent posts, Popular posts | Newest posts; most read (needs analytics) |
| Topics | Tag cloud or list |
| Related posts, Contents | For posts: shared topics; a list of headings that highlights as you read |
| Recent comments | The latest approved comments |
| Link list | `Name \| https://address` per line |
| Button | A message with a button |
| Reader account | Sign in, sign up and profile |
| Recent and updated | Two tabs of newest and recently changed posts, with small pictures |
| Breadcrumbs | Home, then the page you are on |
| Post details | Date badge, author, topics, reading time (posts only) |
| Older and newer | Links to the neighbouring posts (posts only) |
| Pages menu | Your pages and links as a list |
| Site info | Logo or name, description and copyright |
| Dark mode | A light/dark toggle. Does nothing in themes without a dark palette (`"darkmode": true` in theme.json) |
| Notice | A colored info, success, warning or important box |
| Reading progress bar | A thin bar that fills as readers scroll a post. Placed in the invisible site area |
| Google Analytics | Adds the GA4 tag to every page |

Topics, Recent, Popular and Related can show small pictures, and Topics can be a cloud, a list or badges.

Each widget can be limited to the home page, posts or pages. Google Analytics lives in the invisible "Every page" area. It can shorten IP addresses, respect Do Not Track and skip you while you are signed in. Turning it on adds Google's domains to the page's security policy; nothing changes while it is off.

## Reader accounts

Turn on **Reader accounts** under Settings. Readers can sign up at `/account`, keep a name, bio and picture, change their password and sign out. Their comment form is filled in for them. Passwords are hashed. Remove accounts under **Audience**. Accounts are not needed to comment or subscribe.

## For theme makers

Add `theme.json` to your theme:

```json
{
  "avatar": "Shown in the profile header.",
  "logo": "Shown in the header.",
  "areas": { "sidebar": "Sidebar", "after-post": "Below each post", "footer": "Footer" }
}
```

Leave out `avatar` or `logo` if the theme does not show it. Then, in your templates:

- `<?= ts_widgets('sidebar') ?>` prints an area (empty when nothing is placed there).
- `<?= ts_avatar('my-class', $fallback) ?>` prints the picture in a span with your class, or `$fallback` when none is set.
- `<?= ts_logo('my-class', $fallback) ?>` prints the logo as a link home, or `$fallback`.
- `<?= ts_author_box() ?>` prints the author box (picture, name, short line) on posts. Print it once under the article.
- The Themestrap theme also offers `footer-1` to `footer-4`, one per footer column. A column with no widgets keeps its original content.
- Common areas: `sidebar`, `home-below` (below the home page list), `after-post` and `footer`. All included themes offer the last three, and the ones with a sidebar offer that too.
- In the menu, use `ts_nav_href($pg)` and `ts_nav_attr($pg)` so custom links go straight to their destination.

Widgets read your theme's colors (`--fg`, `--line`, `--panel`, `--accent`). To tune them set `--ts-line`, `--ts-panel`, `--ts-btn`, `--ts-btn-fg`, `--ts-radius` or `--ts-muted`. A theme that lacks `layout.php`-style templates for `/account` gets a plain built-in page.

## New Themestrap plugins

The admin uses two new plugins, both in `assets/admin/themestrap/`: **ImageUpload** (picture picker with drop, paste, progress and remove) and **Sortable** (drag, touch and keyboard reordering, with lists that exchange items).
