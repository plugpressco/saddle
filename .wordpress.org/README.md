# WordPress.org listing assets

These files are for the WordPress.org plugin directory's SVN `assets/` folder
(the sibling of `trunk/`) — they are NOT shipped inside the plugin zip
(excluded in Gruntfile.js).

- `icon.svg`: the white brand mark (`assets/brand/mark.svg`) on Saddle magenta
  `#d000c4`, full bleed (2026-10-23; was ink on transparent).
- `icon-128x128.png` / `icon-256x256.png`: rendered from `icon.svg`:

      rsvg-convert -w 256 -h 256 icon.svg -o icon-256x256.png
      rsvg-convert -w 128 -h 128 icon.svg -o icon-128x128.png

- `banner-772x250.png` / `banner-1544x500.png` (2026-12-19, Fahim: "make cover
  photo better like yoast", "clean logo"): after Yoast SEO's banner. A purple to
  Saddle magenta gradient, the white mark and "Saddle", the line "Let your AI
  agent **work on your site**", and two real screens: Logs, with Agent setup's
  Connected card floating over it. **Generated, do not hand-edit the PNGs.**
  Source is `src/banner.html` with its two crops (`src/banner-main.png` from
  `screenshot-3.png`, `src/banner-float.png` from `screenshot-2.png`). Its
  `@font-face` loads Mona Sans from `saddle-rank/admin/src/fonts/` beside this
  repo in the workspace. Render it in Chrome at 1544×500, scale 1, then scale
  that PNG to 772×250. Analytics by Saddle and Rank by Saddle use the same
  recipe.

⚠️ The banner tagline must not contain "WordPress". Listing graphics fall under
the same trademark rule as the plugin name — the round-1 review called out
"graphic resources such as this plugin icons and banners" explicitly. It now
reads "Let your AI agent work on your site".

After the plugin is approved these are synced to SVN `assets/` automatically by
`.github/workflows/release.yml` on every real release tag (#176). Only
`icon*.png`, `icon.svg`, `banner-*.png` and `screenshot-*.{png,jpg}` are copied;
this README and `src/` never leave the repo.

Manual fallback, if ever needed:

    svn co https://plugins.svn.wordpress.org/saddle
    cp .wordpress.org/icon* .wordpress.org/banner* .wordpress.org/screenshot-* saddle/assets/
    svn add saddle/assets/* && svn ci -m "Listing assets"

Screenshots (`screenshot-N.png` + captions in readme.txt) were retaken on
2026-12-16 for 1.8.1, after the clean look and the new Overview, from the built
zip on PHP 8.2 with WordPress 7.2 and SQLite: a demo site ("Northwind Studio")
with Saddle Analytics 1.2.0 from WordPress.org, no Saddle Pro or Saddle Rank (so
Overview offers Rank as a tile), and three agents that did real work through MCP
calls, no rows added by hand. Claude Code (Edit content) and Cursor (Manage the
site) used keys made through the route Agent setup's Connect directly calls;
ChatGPT (Read only) signed in through the site's own sign-in for agents, because
Connect directly makes no key for ChatGPT. Delete post and Delete page were set
to Ask first, so two deletes wait under Needs your OK. Analytics counted six
visitors who opened pages in a browser, one arriving from chatgpt.com. The site
ran at a non-local address (northwind.example, pointed at this machine), so the
welcome and Agent setup show the Saddle account card as a real site does. The
welcome was taken on the fresh site before any agent connected; the usage-data
card was dismissed with No thanks. Every log entry is from that day. Chrome
through Playwright, 1280×900 at 2x (2560×1800). Retake them when a page they
show changes; they ship with the next release.
