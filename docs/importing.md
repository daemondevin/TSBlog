# Importing from another blog

Open **Posts → Import** in the admin. Choose the file you exported from your old blog, check what was found, pick what should come over, and press **Import**. Nothing is added until you press the button, and your existing posts are never changed or deleted. Importing the same file twice is safe.

## Getting the file

| From | How |
| - | - |
| WordPress | Tools → Export → All content → Download Export File (an `.xml` file) |
| Blogger | Settings → Manage blog → Back up content → Download (an `.xml` file). A Google Takeout zip works too |
| Ghost | Settings → Labs → Export your content (a `.json` file) |
| Medium | Settings → Security and apps → Download your information. Upload the zip you receive |
| Jekyll, Hugo, Hexo and similar | Put the folder of Markdown files, with any pictures, in a zip file |
| Any blog with a feed | Save the RSS or Atom feed as a file. Feeds only hold the latest posts, so prefer an export |

Large exports are much smaller as a zip file, and zip files are accepted for every source. The screen shows the largest file your server accepts.

## What comes over

| | |
| - | - |
| Posts and pages | Title, address, date, tags, summary, featured image |
| Text | Converted to Markdown: headings, emphasis, links, pictures, lists, quotes, code, tables. Scripts, forms and styling are dropped |
| Categories and tags | Both become tags. WordPress “Uncategorized” is left out |
| Drafts | Optional. They stay private until published. Posts protected by a password come in as drafts |
| Comments | Optional. Replies keep their place. Spam and pingbacks are left out. Comments that were waiting for approval wait here too. Email addresses are kept private, as always |
| Pictures | Optional. Pictures hosted on the old blog are copied to this one (see below) |
| Videos and music | A YouTube, Vimeo, SoundCloud, Spotify or CodePen link at the top of a post becomes a video, audio or embed post. Elsewhere it stays a link in the text |
| Links between posts | Optional. Links from one imported post to another are pointed at the new addresses |

Not imported: themes, widgets, menus, plugins, users, custom post types, and WordPress shortcodes other than captions, galleries and embeds.

## Options

- **Pages, drafts, comments**: leave out anything you do not want.
- **Download the pictures**: copies pictures from the old blog into `uploads/`. Only pictures stored on the old blog (and its usual image hosts, such as `wp.com` or `blogspot.com`) are copied, never anything else. Pictures that cannot be fetched keep pointing at the old blog, and the report says how many. For Markdown zips, pictures inside the zip are used.
- **If a post already exists at the same address**: skip it (default) or import it with a new address, such as `my-post-2`.
- **Publishing**: keep each post as it was, or import everything as a draft so you can check it first.

## Addresses

The address of each post comes from the old one when it can (`/2020/05/my-post/` becomes `/my-post`). Addresses the blog reserves, such as `tags` or `search`, get `-post` added. The **report** (a CSV file, offered when the import finishes) lists the old and the new address of every item, which helps if you want to redirect old links.

## How it works, and limits

The file is read once and kept in a private file in `data/`, then imported a few posts at a time, so even a big blog fits a small web host and the page never times out. Keep the page open until it finishes. If the connection drops, press **Try again**; it carries on where it stopped. Unfinished imports are cleaned up after two days. A test import of 3,000 posts and 9,000 comments took a few seconds and used about 16 MB of memory.

Imported text is escaped, so a stray `<script>` in an old post can never become live code, even with **Allow HTML inside posts** turned on. Markdown files that contain raw HTML are imported as they are; turn on **Allow HTML inside posts** (Settings → Advanced options) if you want that HTML to show.

Downloading pictures only reaches addresses on the public internet. Addresses on this server's own network are refused.

## Troubleshooting

| Problem | Fix |
| - | - |
| “That file is bigger than this server accepts” | Put it in a zip file, or ask your host to raise `upload_max_filesize` and `post_max_size` |
| “The XML extension is missing” | Ask your host to turn on the PHP `xml` and `dom` extensions. Ghost and Markdown imports still work |
| The file was not recognized | Choose the export itself, not a screenshot or a PDF. For Blogger and WordPress it is an `.xml` file |
| Some pictures were not downloaded | The old blog may be offline, may block downloads, or the picture was removed. Those pictures still point at the old blog |
| “The file has a damaged part” | Everything before the damage was read. Export again, or split the export in two |
