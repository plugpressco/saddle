# Saddle — Design Alignment

> **THE CLEAN LOOK (2026-12-16, Fahim: "too much border, too much section,
> make it little modern clean ui in design system change", then "ok finalize
> and implmennt now" on the mockup).** It wins over everything below. Drawn
> once in `_tokens.scss` and the kit rules at the top of `style.scss`, so
> every page and every plugin that draws with the kit follows:
>
> - **Page** `#F6F7F7`. **Logo bar:** white, 64px, a faint shadow line
>   (`0 1px 0 rgba(0,0,0,.05)`) instead of a hairline; its row lines up with
>   the 1040px column. Left: a 30px Saddle magenta tile with the white mark
>   and no dot (`LogoMark`, 2026-12-19), "Saddle" at 17/650, then `›` and
>   the page.
>   Right: the bell, a module's gear (plain 36px icon buttons) and the AI
>   switch as a dot and words, no pill edge.
> - **Blocks:** white, 12px corners, **no edge**, one soft shadow
>   (`--s-shadow-card`: `0 1px 3px rgba(16,24,40,.08), 0 6px 20px
>   rgba(16,24,40,.06)` since #519; `.04` and `.05` before, which all but
>   vanished on the grey page), 20px apart. Fields round at 8px like
>   buttons (#519: WordPress's own input rules had kept them at 2px). **No lines between rows.** A block
>   inside a block has no shadow, and its rows line up with the block's
>   title.
> - **Titles:** a block's title and a section's label are 12/600 uppercase
>   (0.04em); the label above a block is the one grey, 4px in. A row's name
>   is 14/600; other text 13.
> - **Accent** `var(--wp-admin-theme-color, #3858E9)` for links, focus,
>   primary buttons and switches when on; its 10% tint is the secondary
>   button's ground (dark text, no edge). Buttons 8px corners, 600. Switch
>   36 by 20, off `#DCDCDE` with a white knob. **Magenta only on the mark's
>   dot.** Fields keep their `#8C8F94` edge (3:1 on white), unlike the
>   mockup's borderless grey fields.
> - **Saddle Analytics and Saddle Rank stand alone:** each has its own menu
>   under Dashboard and names itself on Overview through `saddle_addons`.
>   Saddle's menu no longer lists them, and the Analytics placeholder page is
>   gone. Older add-on versions that still register through `saddle_modules`
>   keep their page in Saddle's menu exactly as before.

> **BRAND COLOR CHANGED (2026-10-12, Fahim; #345):** one brand color for the
> plugin, saddle.to and Cloud: **Saddle magenta `#D000C4`**, replacing Petrol.
> Where the brand may appear does not change. Petrol below is history; read
> every "Petrol" in this file as "the brand".

> **DECIDED (2026-10-01, Fahim; #280):** the admin is **WordPress-native with one
> brand color, Petrol teal `#0B6470`**. Fahim reviewed Jetpack's admin and asked
> for "a simple UI compliant with the default WordPress UI yet representing the
> plugin's branding", with less clutter, less text and no oversized type. He
> chose a full-width white header band with the tabs inside it, and Petrol over
> a deeper olive and a graphite option. This supersedes the olive decision
> (2026-09-26) and the 85/15 rule below it. Don't re-litigate the color; do
> hold the line on where it may appear.

> **Surfaces updated again (2026-10-02, Fahim, #307):** "why no bg color …
> border around card", looking at Jetpack's Modules screen next to Saddle's
> Dashboard on the same site. The all-white page with `#ddd` outlines read as
> heavy boxes with nothing behind them. The surfaces are now **Jetpack's**,
> measured: a `#FCFCFC` page under a white header band, white blocks with a
> `#F0F0F0` hairline, 8px corners and one faint shadow
> (`0 1px 2px rgba(0,0,0,.05)`). Greys, links and focus stay WordPress's.

> *Superseded (2026-10-01):* one white canvas with white blocks on a `#DDD`
> hairline and no shadow, measured against WordPress 7.1's Connectors screen.
> That replaced wp-admin's legacy grey page (`#F0F0F1`) and a hard-coded
> `#2271B1`.

## The palette

Everything except the brand is WordPress's own value, so a Saddle page sits in
wp-admin like a core screen.

| Role | Hex | Contrast |
|---|---|---|
| **Brand** (Saddle magenta, was Petrol `#0B6470`) | `#D000C4` | white on it 4.69; on white 4.69 |
| Brand hover / press | `#B000A6` / `#900088` | white 6.18 / 8.26 |
| `--saddle-brand-tint` / `-soft` | `#F0F0F1` / `#DCDCDE` inside SaddleWP's pages since #491; `#FDE0FB` / `#F9C2F4` on `body.saddle-palette` | kept only for the add-ons until their next releases: inside the frame they fill SaddleWP Analytics' and Rank's bars, which are never the brand; outside it Rank's block editor sidebar lays the pink behind its magenta text. The brand text shade `#A3009A` is gone from the palette (#491) |
| Canvas (page) | `#F6F7F7` since 2026-12-16 (`#F0F0F1`, wp-admin's body grey, before) | |
| Header band | `#FFFFFF`, a `0 1px 0 rgba(0,0,0,.05)` shadow line under it (a `#DCDCDE` hairline before 2026-12-16) | |
| Surface (blocks) | `#FFFFFF`, no edge, 12px corners, `--s-shadow-card` (2026-12-16; a `#DCDCDE` edge and 8px before) | |
| Surface 2 (row hover, code chips, sub-panels) | `#F6F7F7` | |
| Border / border 2 | `#DCDCDE` / `#C3C4C7` | decorative; no longer on blocks or between rows (2026-12-16) |
| Field edge, switch off | `#8C8F94` (`--s-field-edge`) | 3.24 on white; fields sit on blocks |
| Text / secondary | `#1D2327` / `#646970`, one grey for every description, meta line, hint and footer | 15.89 / 5.53 on white, 13.95 / 4.86 on the page |
| Tab underline | `#50575E` (`--s-tab-indicator`) | 7.33 |
| Module sidebar | a white panel with a `#DCDCDE` hairline on its right, joined to the header and the tab band; hover `#F6F7F7` (`--s-nav-hover`); the current section is the page grey `#F0F0F1`, weight 600 | |
| Dark overlays, code panels | `#1D2327` (`--s-overlay`, `--s-code-bg`) | |
| Links, focus | `var(--wp-admin-theme-color)` (Default `#2271B1` 5.17 on white, 4.54 on the page; Modern `#3858E9` 5.36) | follows the owner's admin color scheme |
| Success | `#007017` on `#EDFAEF` | 5.86 |
| Warning | `#8A4F00` on `#FEF8EE` | 6.21 |
| Danger | `#B32D2E` on `#FCF0F1` | 5.67 |
| Info | `#2271B1` on `#F0F6FC` | 4.75 |

It lives in `admin/src/_tokens.scss` as consumer-side `--pp-*` overrides (the
brand as `--saddle-brand*`), and `style.scss` writes no colour of its own: every
value is a token, so one file recolours Core, every module and the siblings'
full-screen pages. **Never in `@plugpress/ui`**: the library is
off-limits from a plugin task, and the DS defines its tokens inside `:where()`
(zero specificity), so a plain class selector wins with no `!important`. The
selector names `.pp-app`, the body class **and `.pp-scope`**: portaled layers
(drawers, `Select` lists, menus, tooltips) carry `.pp-scope`, where the DS
re-declares its own tokens, so without it they fall back to the DS's lilac
greys.

WordPress's warning yellow `#DBA617` (2.22 on white) is a mark only, never
text; its red `#D63638` (4.73) is too thin for text, so text uses `#B32D2E`.

## Where the brand may appear

**Since 2026-12-16: only the dot on the logo bar's mark.** Primary buttons
and switches follow the admin color scheme's accent; the welcome's mark is
the text colour. What follows is the rule from #491 to 2026-12-15.

**Only (#491):** the mark in the header band · primary buttons
(`--pp-action`) · a switch when on. Charts are grey (F7), and the selected
role in an app's access list takes the admin blue like any list. The kit also
paints checked checkboxes and radios, done step markers and the current page
button from `--pp-action`; Core's pages show none of them today. Get Premium
has the same look since #502: its one primary button is Business's.

**Never:** links (WordPress blue), focus rings (WordPress's theme color), text,
headings, borders, icons, backgrounds of blocks or bands. If a screen seems to
need more teal, it needs less of something else.

The dark overlays (tooltip, toast, coachmark, apply bar, bulk bar) read their
ground from `--pp-action` in the kit, so `style.scss` pins them to `--s-overlay` (`#1D2327`);
code panels are pinned the same way. Both are kit seams.

## The frame

Every Saddle page, module pages and first run included, is drawn by
`admin/src/components/Frame.jsx`:

- **Header band** (the logo bar since 2026-12-16, see the top of this file;
  this bullet is the look before it): white over the `#FCFCFC` canvas, full width of wp-admin's
  content area, `16px 24px`, one `#F0F0F0` hairline under it. Row 1 is the
  breadcrumb in the `h1` (15px): the 22px mark in Petrol and "Saddle", then
  `/` and the page's name. Home reads `[mark] Saddle`; every other page
  `[mark] Saddle / Page` ("Saddle / Agent setup", "Saddle / Rank", "Saddle /
  Welcome" on first run). The parts before the last are grey links (Saddle
  goes to Home); the last is `#1E1E1E` at 600. See "Navigation" for a
  drill-in. On the right, the notices bell and the **AI switch**: a pill
  reading "AI on" (green dot) or "Paused" (amber dot) that opens a small
  panel with what the state means and one button, "Pause all apps" or
  "Resume". The switch lives here, on every page, and nowhere else. While
  paused, a strip under the header says "AI is paused. No app can read or
  change this site until you resume." with Resume, on every Saddle page.
  Row 2, on a Core page with two or more tabs (none today): the minimal
  tabs below. **No description sentence** under the title.
- **The settings gear (#503, Phase 1 step 12).** One gear per module, drawn
  by Core, left of the bell: a 32px round link with the AI switch's edge
  and greys and the Iconoir settings icon at 20px. Its name, "Analytics
  settings" and so on, is read by screen readers and shown as a tooltip. It
  opens the module's own Settings tab and shows on the module's own page
  only: none on Settings, another tab or a drill-in view (a third
  breadcrumb part), where it would wrap the header at 390. Only a
  one-page module that asks for it gets one (`settings_gear => true`), so an
  add-on that still draws its own gear never shows two. An add-on that asks
  drops its own gear when `window.saddleShell.has( 'settings-gear' )` is
  true, and keeps it on an older Core.
- **Minimal tabs** (Jetpack AI's, WordPress 7's): the kit `Tabs`, 48px tall,
  13px regular, every tab `#1E1E1E` with its 16px icon, a 1.5px `#6E6E6E`
  line under the active one. No brand color on tabs (2026-10-02, Fahim: the
  teal underline and grey idle tabs looked dated).
- **Page:** the `#F6F7F7` canvas (2026-12-16). A Core page is one centred
  1040px column, Overview too (960px until 2026-12-16). A module page has two columns: the
  sidebar panel and the content, 920px from the left (see "Navigation").
- **Footer strip:** no hairline since 2026-12-16, lined up with the column; mark · "Saddle 1.5.0" (and the module's
  product and version on a module page) · Docs · Rate Saddle, in 13px grey.

Never draw the frame while the app is loading: WordPress's `common.js` moves
every `.notice` after the first `.wrap h1`, and the header's `h1` would pull the
quarantined notices back into view.

## The family (2026-10-02)

**Since 2026-12-16 Saddle Analytics and Saddle Rank stand alone** (their own
menus, their own look, which follows the clean look above) and only name
themselves on Overview through `saddle_addons`. F1 to F11 below still hold
for any plugin that registers through `saddle_modules`, older Analytics and
Rank versions included, and for Saddle Pro, which draws with Core's kit.

Analytics, SEO (Rank), CRM, Blocks and Pro look like Core because Core paints
them. A module brings content, not paint. The rules, F1 to F11, are checked by
computed style or by grep:

- **F1 One palette, one owner.** Tokens live in `admin/src/_tokens.scss` and
  nowhere else. A module defines no `--pp-*` and no `--saddle-brand*`, and
  imports no `tokens/accents/*` file.
- **F2 One frame.** `Frame.jsx` draws the header band and its breadcrumb, the
  paused strip, a module's sidebar and icon tab row, the canvas and the
  footer. A module draws no header, top bar, rail, sidebar, wordmark,
  breadcrumb, description sentence, footer, toaster or tooltip provider.
- **F3 One kit, through Core.** Primitives and icons come from the `ui` prop
  (`ui.icons` for icons). A module bundles no copy of `@plugpress/ui`, no
  Tailwind, no icon, toast or font library, and no `@wordpress/components` on
  an admin screen (a block-editor sidebar or a full-screen editor may).
- **F4 One nav, four levels.** WordPress's Saddle submenu picks the module
  (Saddle → Name). Core draws the rest from the descriptor: the sections
  (`tabs`, `&tab=`) as the sidebar, a section's pages (`subtabs`, `&sub=`)
  as the icon tab row, and one item (`&view=` with the module's own
  `&args`) as a drill-in. No hash router, no inner nav pills, no nav of the
  module's own.
- **F5 Three type sizes.** 15 for titles, 13 for everything, 12 for badges,
  counts and chips, and 20/600 for a stat value. Use the `--pp-text-*` tokens.
- **F6 Structure and register.** Page → tab → section → block → row. One idea
  per block, no sentence under a heading unless it carries a fact, no captions
  under numbers, never a "—" tile, say a thing once.
- **F7 The brand (Petrol until 2026-10-12) in the places listed above, never in charts (#491).** The one
  data series is `--saddle-chart-ink` (`#3C434A`), the comparison series
  `--saddle-chart-compare` (`#A7AAAD`) dashed, grid `--saddle-chart-grid`, labels
  `--saddle-chart-text`. A vendor's bar keeps the vendor's colour; an unknown
  vendor is `#707070`, never the brand.
- **F8 Marks and names.** Inside the frame the mark is Core's and the name is
  the job word (Analytics, Rank, CRM).
- **F9 Status and notices through Core.** A module's state is its `status`
  callable, its setup is `setup` tasks (Core draws the unfinished ones above
  the first tab), its warnings are `saddle_notices`. No `admin_notices` on a
  Saddle page, no welcome dialog, no first-run flags of its own.
- **F10 Settings through the schema.** A module's settings are a `settings`
  callable; Core draws the form and exposes the module tools.
- **F11 Pages outside the frame** (a full-screen editor, a Dashboard widget)
  call `Saddle_Modules::enqueue_palette()`: tokens only, under
  `body.saddle-palette` and inherited from the body. The page gets no
  `pp-scope` or `pp-app` class, so nothing else on it changes, including
  other plugins' kit widgets.

## Navigation (2026-10-04, MODULE-LAYOUT.md)

Fahim: "saddle should clear header each, also a sidebar not sub menu", "for
big modular like seo and rank there many menu and sub tab, so need clear
view and easy user", "icon saddle / rank or icon saddle / crm". This
replaces the 2026-10-03 rule that a page had one tab row and no sidebar.
The plan and the section maps for Rank, CRM and Analytics are in
`planning/MODULE-LAYOUT.md`.

- **Four levels, one control each.**

  | Level | Control | Address |
  |---|---|---|
  | Module | WordPress's Saddle submenu | `admin.php?page=saddle-{key}` |
  | Section | The module's left sidebar | `&tab=` |
  | Page | The icon tab row | `&sub=` |
  | Single item | The drill-in | `&view=` and the module's `&args` |

  The first section and a section's first page are the defaults and are
  left out of the address. An unknown `&tab=` or `&sub=` lands on the
  first. A filter over a list stays `FilterTabs`, with counts; a mode
  switch (range, size, grouping) stays `SegmentedControl`. Neither carries
  icons.
- **The menu, since 2026-12-16:** Overview, Agent setup, Context, Logs,
  Settings, Get Premium while Saddle Pro is not installed, and between
  Agent setup and Context any module a plugin still registers (an older
  Saddle Analytics first). Analytics is no longer always in it: no
  placeholder page. Saddle's old `page=saddle-analytics` and
  `page=saddle-rank` addresses go to Overview while nothing answers there
  (`Saddle_Settings::legacy_target()`). The history:
- **The menu.** Saddle → Home, then the products (Analytics, Rank, CRM),
  then a hairline, then Agent setup, Context and Settings, then Get Pro
  while Saddle Pro is not active (#373). **Since 2026-10-23 (Fahim: "re
  order menu better way", "remove border menu in sub menu make clean list
  menus", then "instead home can we call overview - analytics, then context
  then mcp or settings and get pro with crown icon"): Overview (was Home),
  the add-ons (Analytics first and always, Saddle's placeholder until
  Saddle Analytics is on), Context, Agent setup (briefly named MCP the
  same day; Fahim: "call it context and Agent setup"), Logs (Overview's
  activity feed, moved: "Activity move to submenu as new page call
  Logs"), Settings, Get
  Pro; no dividing line. Get Pro is the one item with an icon: a 16px gold
  crown (`#f0c33c`, inline style, no menu stylesheet), and it is gone once
  Saddle Pro is installed, active or not.** **Since 2026-12-06 (#489):
  Agent setup is second, after Overview, so the order is Overview, Agent
  setup, the add-ons (Analytics first whatever its `order`, then the rest by
  theirs), Context, Logs, Settings, Get Premium. `Saddle_Modules::areas()`
  holds it, so the menu, `saddleData.areas`, `list-modules` and the agent's
  context agree.** While changes wait for the
  owner's OK, SaddleWP and Overview carry WordPress's own count bubble
  (`awaiting-mod update-plugins`, as WooCommerce's menu; #476), on every
  admin page, in place of the old notice on Agent setup, Context and
  Settings. Labels
  only, no icons (#369, 2026-10-22, Fahim: "remove icons of submenu of
  saddle"; they had one each since 2026-10-03).
  `Saddle_Settings::order_submenu()` only sorts the items once every plugin
  has added its own: no `saddle-menu-group` class and no line before Core's
  pages since #377 (2026-10-23). Page titles (`<title>`) stay plain text.
- **The header is a breadcrumb on every page** (see "The frame"). A drill-in
  reads `Saddle / CRM / Campaigns / Spring sale`: the module part goes to
  the module's first section, the section part to the section and page the
  item was opened from, with no view. Both are real links (a middle click
  opens a new tab); a plain click stays in the app, so the screen unmounts
  and can save what the owner typed.
- **The sidebar is for modules, and for Settings.** Every module page has
  one (`components/SectionNav.jsx`); since #517 Saddle → Settings has the
  same panel (Frame's `sidebar`, see "Settings"). Core's other pages keep
  the header and their tab row, if they have one.
  - 220px wide, a white panel with a `#DCDCDE` hairline on its right edge,
    running the full height, so it joins the white header above and the
    icon tab row's white band beside it. Its list sticks under the admin bar
    (32px; 46px below 782px).
  - Each item: a 16px Iconoir icon, 8px, a 13px label; 32px tall, 6px
    corners, `#1D2327`. Active: the page grey `#F0F0F1`, weight 600,
    `aria-current`; no ring, no shadow. Hover: `#F6F7F7`.
  - The module's sections in its order, Settings last after a hairline the
    items' full width.
  - No Petrol, no badges, no module name (the header names it).
  - Items are real links; a plain click navigates in place.
- **The icon tab row** is a section's pages: a white band with a `#DCDCDE`
  hairline at the top of the content column, joining the sidebar's panel,
  the minimal tabs (48px, 13px, 16px icon, 1.5px `#50575E` indicator), on
  the content's left edge, 40px from the panel. Drawn only when a section has two or more pages; aim for five
  at most. Icons show only when every page has one.
- **A drill-in (K4).** A module opens one item with `&view=` inside a page
  and names it with `props.header?.drillIn?.( { title } )`. The breadcrumb
  then ends with the title and the icon tab row steps aside; the sidebar
  stays. Core clears the title when the view closes, the page or section
  changes, or the screen unmounts. Drill-ins are opt-in: a screen that never
  calls it keeps the icon tab row. The logic is `admin/src/frame-logic.js`.
- **Phone, below 782px.** The sidebar becomes one horizontally scrolling row
  above the content, sticky under the admin bar; the icon tab row scrolls
  too, and both bring the active item into view. WordPress folds its own
  menu into the hamburger.
- **Content width.** 920px inside a module, starting 40px after the
  sidebar, on the left: centring it in the space left over opened a gap
  that grew with the screen. Core pages 1040px (960px until 2026-12-16).
- **No right column.** No search, no command palette, no
  assistant box, no upsell, no right panel or bottom bar.
- **Licence is a section on Saddle → Settings.** There is no Licence tab, and
  Pro never gets a menu item.

## Icons (2026-10-03)

Fahim: "for sidebar and tab icons ... use https://iconoir.com/ svg icons".
Iconoir 7.12.1 (MIT) is the family's one icon set: regular style, stroke
1.5, `currentColor`.

- **Sizes:** 16px in the tabs, 20px in the header and for the agents' logos, a
  6px gap to the label. The WordPress menu has none (#369).
- **Colour:** never Petrol. An icon is the colour of the text beside it.
- **Labels:** no icon without a label. The one exception is an icon button
  with a tooltip and an `aria-label`.
- **One meaning, one icon:** Overview `dashboard-dots`, Settings `settings`,
  Back `nav-arrow-left`.
- **No emoji and no check-mark characters in any UI string.**
- **Logos are not icons.** App and vendor logos (LobeHub, Simple Icons,
  flags, Rank's company marks) keep their own colours and stay.

| Item | Menu icon | Sections and pages |
|---|---|---|
| Home | `home-simple-door` | none |
| Analytics | `graph-up` | The map in `planning/MODULE-LAYOUT.md` |
| Rank | `search-engine` | The map in `planning/MODULE-LAYOUT.md` |
| CRM | `send-mail` | The map in `planning/MODULE-LAYOUT.md` |
| Agent setup | `sparks` (no longer drawn in the menu) | none |
| Context | `brain` | none |
| Settings | `settings` | General (one tab, no row) |
| Header | notices `bell` | |

Every section and page icon in those maps is in the allowlist.

**The pipeline and the allowlist (K2).** `npm run icons`
(`scripts/icons.mjs`) holds the manifest. It copies each icon from
`node_modules/iconoir/icons/regular/` to `assets/icons/<name>.svg` with
`width` and `height` removed (svgr's svgo preset drops the viewBox when both
are present) and with any child `stroke-width` that repeats the root's
removed (so a `strokeWidth` prop reaches every stroke). It also writes
`admin/src/icons/iconoir.js`: one svgr import per file, `byName`, `uiNames`
and `NavIcon( { name, size = 16 } )`, which draws nothing for an unknown
name. Both outputs are committed, and a second run changes nothing. The
files in `assets/icons/` are the allowlist; PHP reads them through
`Saddle_Nav_Icons` (`names()`, `svg( $name, $size )`). To add an icon, check
the name exists in `iconoir@7.12.1/icons/regular/`, add it to the manifest,
run the script and commit both outputs. A sibling asks Core for a new one.

**Descriptor icons (K1).** In `saddle_modules`, `'icon' => 'graph-up'` is
the menu item's icon, `'tab_icons' => array( 'reports' => 'reports' )` maps
section keys to icons, and `'subtab_icons' => array( 'reports' => array(
'sources' => 'globe' ) )` maps each section's pages to icons. Core fills the
defaults by key: `overview` is `dashboard-dots`, `settings` is `settings`.
A name outside the allowlist draws no icon and is never an error. `tabs`
and `subtabs` stay `key => label`; an icon never goes inside them. Older
Core ignores all three, so a sibling can ship them first.

**Pages (M1 to M3).** `'subtabs' => array( 'reports' => array( 'sources' =>
'Sources', 'pages' => 'Pages' ) )` names the pages inside a section.
`Saddle_Module_Nav` cleans them: keys through `sanitize_key`, non-empty
string labels, known sections only, and a section keeps its pages only
when two or more survive. A screen registers per page with `{ module, tab,
sub, Component }`; Core picks module, tab and sub first, then the screen
for the whole section, and passes `sub` (the resolved page, or '' for a
section with no pages). A module registers per-page screens only when
`window.saddleShell?.has?.( 'subtabs' )`, and today's section screens
otherwise.

**`ui.icons` (K3).** The 59 keys the kit's icon set had, plus `Grid` and
`ArrowLeftRight`, each drawn with Iconoir (`admin/src/icons/kit.js`; the
mapping is `UI` in `scripts/icons.mjs`). Each takes the kit's props: `size`
(default 18), `strokeWidth` (default 1.5), `color`, `className` and
`aria-label` (without one the icon is hidden from assistive technology).
Refs are not forwarded: wrap the icon in an element when, for example, a
Tooltip needs one. A key never disappears (Analytics has no fallback for a
missing one); keys are added on request. Core's own screens use the same
set: `NavIcon` beside a label, `icons.X` and friends everywhere else.

## Copy (2026-10-03, K5)

Fahim: "no ai slop in copy and no emdash ... clear to the point copy each
plugins admin ui". These rules hold for every admin-facing string in Core,
Analytics, CRM, Rank and Pro.

1. No em-dash or en-dash as a pause. Split the sentence. Use a colon only
   for "label: value".
2. No dash as an empty value. Show nothing, "None" or "0".
3. One idea per sentence, 12 words or fewer where possible. A notice has at
   most two sentences.
4. No sentence under a heading unless it states a fact the reader needs
   there. No captions under numbers. Never restate the heading.
5. Banned:
   - easily, simply, just (as filler), seamless, powerful, instantly,
     effortless, unlock, supercharge, magic;
   - "Great news", "Nice", "Nice work", "Please wait", "successfully", "Here
     you can", "This page lets you", "Don't worry";
   - exclamation marks, emoji and check-mark characters;
   - rhetorical questions, jargon asides ("The industry calls this"),
     metaphors ("the real lever", "an island") and sales lines ("Install
     Saddle (free) to see ...", "light up").
6. Buttons are a verb and an object ("Add key", "Review and send"). A toast
   states the result ("Saved", "Key added").
7. An error says what failed, then what to do. No apology.
8. Use the names on screen today: Saddle → Agent setup, Saddle → Settings,
   Writing assistant, Anthropic key. One word per thing across the family:
   "Visitors" not "Users", "and" not "&".
9. Exact numbers. Never "100+".
10. Keep sprintf placeholders and their order, and `_n()` plurals. Update the
    `/* translators: */` comment with the string.
11. Out of scope: agent-facing text (ability and tool descriptions, skills,
    playbooks, context sections, AI prompts), CLI output, front-end output
    (such as Rank's SEO title format for archives), readme.txt and
    changelogs, log rows and stored data, option keys, slugs and REST field
    names, code comments, and `.pot` files. If unsure whether text reaches
    the owner's screen, trace it. If it reaches only an agent, leave it.

## Overview (#309; one short page since #474; tiles since #511)

Overview (Home until 2026-10-23) answers three questions: what needs me,
what did the agents do, and how are the add-ons doing. On 2026-12-01 it lost
what other pages already show and the look it had borrowed from Saddle Cloud
(saddle#474). On 2026-12-16 it was one card of text rows; Fahim called it
poor ("overvew look poor"), was shown three layouts on the design canvas and
picked C, three tiles and recent changes ("go with C", saddle#511).

- **The look (#511).** The frame's whole width (1040px). A row of tiles
  (`.saddle-home__tiles`, as many at 240px or more as fit: three on a wide
  screen, one on a phone), then Recent changes as one block, then other
  plugins' rows as quiet lines. A tile (`.saddle-home-tile`, not the old
  `.saddle-tile` alias below) is white, 12px corners, one soft shadow,
  20px 22px inside, 220px tall at least: its name (12/600, uppercase) with
  one link on the right, its main number at 32/600 with a grey label beside
  it, a small chart, and one grey line at its foot. Charts use the accent
  (the admin color scheme's), never the brand.
- **Top to bottom:**
  1. **The connection problem**, only when the self-check fails
     (`checkFailed()` in `home-logic.js`): an amber dot, "Agents may not be
     able to sign in to this site." and Check, which opens Settings.
  2. **Needs your OK**, only while something waits, as before.
  3. **Agents tile.** The changes agents made in the last 7 days big, "changes
     this week · 2 blocked" beside it, a bar per day (today last; a day with
     none is a thin grey line; each bar's tooltip says its day and count),
     then up to three agents with their logo and when they last worked here
     (`agentsByLastWork()`), "and 2 more" past three, and "Your Saddle
     account is connected." with a green dot once it is. Manage opens Agent
     setup. The account's own connection is not counted as an agent. While
     nothing is connected: "No agent is connected yet." and Connect an agent.
  4. **A tile per add-on** that names itself through `saddle_addons`, then
     per module an older add-on still registers (with Set up, Check or Off
     when it asks for the owner). It draws what the add-on gave: `number`
     with `label`, or `score` as a ring with "Score 69 of 100" and `label`;
     `trend` as a line with a faint area; `note` at its foot; Open to its
     page. An add-on that gave only `status` (Analytics 1.2.0, Rank 1.0.3)
     gets that line alone. Then Install or Turn on for Saddle Analytics and
     Saddle Rank while they are not on and the owner may add them, as tiles
     too. An add-on that named itself is never offered again. A
     `saddle.admin.homeCards` card with `tile: true` (feature `home-tiles`,
     #521) is drawn in this row too, after the add-on tiles, inside Core's
     `Tile` frame: Saddle Pro's license is one (Fahim 2026-12-18: "pro
     license show as widget, and dont make it part setting page"), so the
     key is pasted on Overview, never on Settings.
  5. **Recent changes** (`RecentChanges.jsx`): the last five log lines in
     Logs' sentences (`rowText()`), each with the agent's logo and when; a
     blocked attempt in red; "No agent changes in the last 7 days." above
     them when the week had none; See logs. Lines are cut with "…" and the
     whole line is the tooltip. Left out when the log cannot be read.
  6. **Rows other plugins add** through `saddle.admin.homeCards` without
     `tile` (`.saddle-home__more`): each as one quiet line, no block, its
     link right after its sentence (`.saddle-home__label`,
     `.saddle-home__fact`). Saddle Pro's row was one until its license
     became a tile (#521).
  7. **The usage-data card** (PlugPress Insight) last: `saddle.php` points
     its `slot` at `.saddle-home__insight`, an empty element drawn at the
     end of the page once it has loaded. It is hidden while empty.
- **States.** Loading: three tile shapes and a block (`HomeSkeleton`). A
  part whose own data failed to load is left out and the rest stays: no
  week figure when a count failed, no account line when the connections
  failed (the app's keys then stand in for the agents). Paused: the header's
  switch and strip say it, as on every page; Overview does not repeat it.
- **Kept for others.** Core's blocks are `.saddle-block*` since #491. The
  old names (`.saddle-soft-card*`, `.saddle-tile`, `.saddle-chip` and the
  numbers `.saddle-week__*`) stay in `style.scss` as plain aliases for
  Rank 1.0.3 (released as SaddleWP Rank) until Rank by Saddle 1.0.4 is out: a plain block, grey tiles, Rank's
  two tones as WordPress's danger and warning pairs, numbers at 20/600.
  `worksWith()` stays in `home-logic.js` for Settings' Integrations.
- Nothing generated: no suggested prompts, no tips, no captions under
  numbers.

## Agent setup (#369; AI apps until then)

Fahim, 2026-10-22: "instead AI Apps call Agent Setup.. make setup nice way
present", then "no drawer, make like saddle cloud". The page follows Cloud's
Agent setup (`saddle-cloud/src/routes/_app/agent-setup.tsx`) in its order,
on plain white blocks since #491 (soft cards, tiles and chips until then):
each agent's logo sits on the block, with no tile behind it.

- **One way in (#432, 2026-11-14; calm since #475).** One white card on
  top, "Connect your AI agent" (15/600), holding the account card on the
  soft grey: "Your Saddle account" (15/600), "One address for all your
  sites and agents.", the primary "Connect this site" (a plain link to the
  account's Connect page with the site filled in, new tab) and, under it,
  what the click does: "Turns on sign-in for agents and opens your Saddle
  account in a new tab.", or "Opens your Saddle account in a new tab." when
  sign-in is on. No tile, no chip, no plan facts and no agent logos (#475):
  plans are named only on Get Premium. Once opened, the card says "Your
  Saddle account opened in a new tab. Sign up or log in there, then
  approve this site when it asks." and the button steps down to the
  secondary "Open my Saddle account again"; once the account is connected,
  a mint tick and "Connected to your Saddle account" replace it. Below it,
  the closed "Connect directly" row ("Your AI agent talks to this site's
  own address. No account needed.") opens the apps and their steps. Where
  no account can reach the site (on this computer, Plain permalinks, no
  HTTPS), the card says why and offers what helps.
  `components/ConnectWays.jsx`. From 2026-11-06 to #432 these were two
  cards of the same size, All your sites and Just this site.
- **The apps and their steps,** behind "Connect directly", right under the
  card (open at once when `&add=<app>`, `&key=`, Setup guide or Rotate
  key asks for one app; `&add=1` shows the two ways first): every app down
  the side, in the old groups' order then "Any MCP app", each a button with
  its logo, name and where it runs, a mint tick when it has connected; the
  chosen one sits on a white ground with the card edge. Beside them, one
  card: the app's tile and "Connect X", the one line of fact where one
  applies, the numbered steps (Cloud's soft grey discs) and the waiting
  line. It stays in view beside the long list on a wide screen. On a phone
  the apps are one row that scrolls, the chosen one kept in view, and the
  steps follow. Once open, one app's steps always show (Claude Code on a
  site on this computer, Claude otherwise).
- **Connected,** when any app is: one card, each row the app's logo on its
  tile, its name, at most one meta fact ("Last used …" or "Connected …", the
  more recent; never the role, which the dropdown beside it shows), the role
  dropdown and the ⋯ menu. No rules between rows. On a phone the dropdown
  sits under the name. The dropdown's names and hints are
  `Saddle_Access::choices()` (`saddleData.roles`), the words the Allow
  screen shows (#475). An agent set to Manage the site has Run without
  asking under its name: the switch, its name and a "?" on one line; the
  full text is in the confirm that turning it on opens.
- **No drawer.** `&add=<app>` and `&key=<app>` (a key at once), the list's
  Setup guide and Rotate key all show that app's steps on this page and
  bring them into view. Overview's "Connect an agent" lands on the two
  ways.

## Settings (#517)

Fahim, 2026-12-17: "setting page redesign need, fine tune and add small
sidebar", then he picked the white panel (option C on the mockup) and "dont
add multi section and make clutter free".

- **The module's white panel, beside one section at a time.** Integrations,
  each add-on's section (a settings card or v1 tab, such as Saddle Pro's
  license), Memory, Connection check; then "Run setup again", a quiet grey
  item 12px apart, which opens the welcome on Overview. No group labels, no
  hairlines, nothing after the last item.
- **One block per section, no heading over it:** the sidebar names it.
  Integrations is one list: the plugins Saddle found with their tool counts,
  then the accounts (Unsplash) with the key form under its row. Another
  developer's plugin that adds tools adds "Plugins that add tools (n)" under
  that block, only when one is installed. Memory is the four memory
  settings in one form (the recent-changes pair joined the schema's Memory
  section). Connection check is the server check and the request recording,
  run only while it is open.
- **The address names the section,** `&section=<key>`; none, or an unknown
  one, opens Integrations, and the old `&section=services` and
  `&section=accounts` do too. An add-on's key is its card's `section`, or
  its `id` (`settings-sections.js`).
- **Width:** the cards fill the column beside the sidebar, up to the one
  page width, 1040px (#519, Fahim 2026-12-17: "all card make full width not
  half"; 760px in #517). The footer lines up with that column, not with the
  whole page. On a phone a field's box goes under its label.
- **Connection check** is one block: the server line, then the request
  recording drawn flat inside it, its text on the same edge.

## Accounts and plugins that add tools (Settings, #369; Services until then)

Fahim, 2026-10-23: "the services i think useless". The Services page (#291)
is gone; its two jobs are on Settings, and Overview's Add-ons show the
add-ons (its Works with, the plugins, went in #474).

- **Settings → Integrations** (Accounts until #517): one row per outside
  account, under the plugins Saddle found, its
  name and line ("Stock photos · Not set up"). "Add key" (secondary) or
  "Change key" (link) opens the key form right under the row, inside the
  same block: the key field, "Get a key from <service>", and **"Sends to
  <hosts>"** (the one privacy fact an owner needs; never remove it). Saving
  a key closes it. No drawer. `&section=services`, where every old Services
  address lands, opens Integrations.
- **Plugins that add tools (n),** under Integrations' block, only when
  another developer's plugin adds tools: each one its switch and name,
  "Sends to", and its tools, folded.
- Saddle's own add-ons and the plugins Saddle edits need nothing from the
  owner, so Settings does not list them.

## Get Pro (#373, clearer the same day)

Fahim, 2026-10-23: "add pricing get pro page with pricing table", then
"make cleaner ui, nicer text, easy understandable", "feature list height
with normal and how many credit show that also", "center show plans big,
make proper table with go pro premium icon (crown)". He amended
non-negotiable #3 for exactly this page; nothing else in free Saddle
names a paid plan.

- The last item in the Saddle menu, "Get Pro" with a gold crown, only while
  Saddle Pro is not installed. The page is 1040px wide.
- Centred: "One AI connection for all your sites" (24/600), one line, the
  sites picker (5 / 20 / 50, opening on 20).
- The plans as one table of three cards whose rows line up (subgrid): the
  plan's icon on its tile (Go `flash` sky, Pro `crown` pink, Reach
  `graph-up` mint), its name (20/600) and job; the price a month at 40/600
  with "/ month" and "$X billed yearly"; the button ("Choose Pro" primary,
  the others secondary, each opening saddle.to/go/<plan>-<sites>/ in a new
  tab); the same three numbers on a soft ground (sites, AI agent calls a day,
  SEO credits a month, "No SEO credits" grey on Go and Pro); then four
  things it adds with mint ticks. Pro: a pink wash from the top and a
  lifted pink shadow.
- Then "7-day money-back guarantee on every plan" (mint, a shield), and
  Questions: four short answers (do I need a plan, an AI agent call, an SEO
  credit, changing or cancelling) and "Compare every detail on saddle.to".

**Since #502 (Phase 1 step 14), the quiet look.** The page is 1040 wide,
like a one-page module. The heading (15/600) and its line (13, grey) sit on
the left. The four plans (Free, Go, Pro, Ultimate) are four even white
blocks (1px `#dcdcde`, 8px corners, `--pp-shadow-xs`) whose rows line up
(subgrid) from 1280px; two by two from 782px; one column in the same order
below. Each: name 15/600 and job; the price a year at 20/600 tabular; the
sites; the button, primary on Pro alone, secondary on the rest; a hairline,
then the same two numbers (13/600, "No SEO credits" grey); what it adds with
grey ticks. No icon tiles, no tint, no pink wash or shadow. The money-back
line is grey with its shield, and Questions is a white block like the
plans. Plans, prices, buttons and answers are unchanged (`get-pro-logic.js`
still carries each plan's `icon` and `tone`, now unused).
- The plans, numbers and answers live in `admin/src/get-pro-logic.js`; a
  change on saddle.to needs a Saddle release.

**Since the plans of 2026-12-27: Free, Pro, Business and Agency.** Same four
columns, shorter. Each card is a block like every other (white, 12px corners,
no edge, `--s-shadow-card`, 20px inside) with five rows that line up from
1280px: the name (15/600); the price of a month at `--s-text-figure` (32/600)
with "a month"; "$228 billed once a year" (13, grey; "No card needed" on
Free); the button; a hairline, then what the plan adds, in the account's
words, with grey ticks. Business has the kit's accent `Badge`, Recommended,
and the page's one primary button. No line for who a plan is for, no calls,
credits or limits, no count of sites except Free's one. Questions is the same
block with four answers.

## Logs (2026-10-23)

Fahim: "Activity move to submenu as new page call Logs". Saddle → Logs
(`logs`, `saddle-logs`) is the activity feed that was Overview's: one soft
card with the filters (All, Changes, Blocked, and Rehearsed when one
exists), days as grey labels, one-line rows with Undo. Overview's Last 7
days row links to it ("See logs"); an old `#activity` link lands on it; the
tour's third stop points at its menu item.

Since #485 each row is one sentence: the agent, what it did, and the post or
page by its title (`target_title` from the audit log, only for posts the
viewer may read; `target_gone` once deleted, then the summary's last known
title or "a deleted post"). A change with no sentence of its own keeps its
summary after the agent's name. Undo always shows. A blocked row carries a
grey badge with the reason and, when access or a tool's mode was the reason,
a Change access link to Agent setup.

Since #497 the Undo drawer names posts by title too: `undoPlan()` drops the
ids from the undo plan's lines (`withoutIds()`), and a post that is gone
takes the title the row knows, or "a deleted post". Agents still read the
ids in the same plan through undo-changes.

## Add-on icons (2026-10-23)

**Removed:** #510 stopped drawing them, and #523 removed `AddonIcon` and
the two files. What follows is history.

Fahim: "use real icon of Add-ons what in wp repo u used". An add-on's own
WordPress.org icon (`assets/addons/<slug>.svg`, copied from the add-on's
`.wordpress.org/icon.svg`) replaces its Iconoir tile on Overview's
Add-ons and on the Analytics placeholder; bundled as a data URI, so no
request reaches WordPress.org. Saddle Analytics and Rank have one; an add-on
without one shows its Iconoir icon on Overview, with no tile since #474.

## Analytics until Saddle Analytics is on (#373)

**Removed 2026-12-16:** Saddle Analytics has its own menu, so Saddle draws no
Analytics page. `saddle_show_analytics_offer` now only decides whether
Saddle offers to add Saddle Analytics (the welcome and Overview). The
history:

Fahim, 2026-10-23: "analytics menu show and if analytics plugin not
installed then show placeholder analytics with install plugin recommend".
Saddle registers its own `analytics` page at `saddle-analytics` while the
module is absent (`Saddle_Modules::offers_analytics()`, filter
`saddle_show_analytics_offer`); the module takes the slug once it is on, so
the address never changes. One centred card: the pink Analytics tile, "See
who visits your site" (24/600), one line, four points on a soft ground,
and "Install Saddle Analytics" (or "Turn on" when installed), through
`analytics-addon.js`. Done: "Saddle Analytics is on." and "Open Analytics".
An owner who may not add plugins is pointed at a site administrator and
WordPress.org. No agent reads about the placeholder.

## The welcome (#309)

First run is a conversation, titled "Welcome": Saddle's lines beside its
28px mark (a following line hides the mark, as a chat groups them), typing
dots between lines, the owner's answers as right-aligned grey bubbles, quick
replies as pills, and the access choice as three option buttons with their
hints. It reads at **15px**, one step above the admin's 13, because the
conversation is the page; it is the only place body text is 15. One sentence
about the site replaces stat tiles and check rows (Fahim: the Pages / Posts /
Media strip "not feel chat"; "onboarding should not like it setup").

The connect step is the account card from Agent setup (#432), without the
block's heading (Saddle's line says "Let's connect your AI agent."), a white
card with the card edge, indented under Saddle's lines where the quick
replies go, with "No account? Connect directly instead" at its foot.
Connect directly shows as the owner's answer ("Connect directly"), then
"Which AI do you use?" and the agent pills, and the conversation goes on as
before. Connect this site shows as the owner's answer, then "Sign-in for
agents is on." and "Your Saddle account opened in a new tab. ...", and the
welcome waits there; once the account is connected it ends (the add-on
questions, then Finish), since the account's access is chosen on this
site's Allow screen.

After the access choice, one more question (#367) while Analytics by
Saddle is not on and the owner may add it: "Do you want visitor stats?" with
two pills, "Yes, add it" (or "Yes, turn it on") and "Not now". Yes shows a
grey "Installing Analytics by Saddle from WordPress.org…" line, then a
ticked "Analytics by Saddle is on." The Finish button follows whichever
answer. Rank by Saddle's question follows it the same way (#409).

## Type: three sizes (Jetpack AI's, 2026-10-02)

**Since 2026-12-16** two more: `--s-text-name` 17/650 for "Saddle" in the
logo bar and `--s-text-row` 14 for a row's name and Overview's rows. Block
titles and section labels are `--s-text-sm` 12/600 uppercase. The table is
the rule before it.

| Token | Size | Use |
|---|---|---|
| `--s-text-title` | 15 / 600 | the header breadcrumb (its links at 400), section heading |
| `--s-text` | 13 | everything you read: body, row titles (600), descriptions, meta, hints, buttons, tabs, footer |
| `--s-text-sm` | 12 | badges, counts, code chips, the uppercase day label |
| `--s-text-number` | 20 / 600 | numbers only: stat card values and Rank 1.0.3's summary numbers (32 until #491, when `--s-text-hero` was removed) |

Get Premium uses the same sizes since its step (#502): its own
`--s-text-lg` 20, `--s-text-display` 24 and `--s-text-price` 40 are gone,
and its prices are `--s-text-figure` (32, as Overview's tiles) since
2026-12-27.

**Why numbers are 20 (1.5.0 QA P21).** A count is read at a glance, before
its label, and 20 is the smallest size at which three numbers in a row
(a module's stat row, as Overview's This week was until #474)
read as numbers and not as one more line of text. At 15 a number is the same
size as the block's title above it and the two compete; at 13 it is just a
word. It stays narrow: only a kit `StatCard` value (`--pp-text-3xl`), never
a heading, a sentence or a label.

Every `font-size` in `style.scss` is one of the three tokens; no raw px value
(the one exception is a 24px icon box). The kit's steps are mapped onto the
same three through `--pp-text-*`, so kit components land on the scale too.
Checked by computed style on every page: only 12, 13 and 15px render, plus
20 for numbers. Nothing else is bigger (Get Premium aside, above):
no hero sentences, no 24px ledes, no 27px titles.

## Structure: page → tab → section → block → row

- A **section** is a 14px heading with at most one short muted line under it.
  It has no box.
- A **block** is a white box with no border, 12px corners and the soft
  block shadow (2026-12-16; a 1px `#DCDCDE` border and 8px before; a kit
  `Card`, a `RowList` or Saddle's `.saddle-block`), holding rows with no
  lines between them. A block nested
  inside another block stays flat. A row's icon or status dot sits on
  the block itself, not in a grey square.
- A **row** is a label on the left and a control or value on the right, with
  one line of meta under the label only when it is needed.
- **Don't show everything.** Explanations go behind a `HelpTip` or a
  `Collapsible`; rarely used things start collapsed. A label beats a
  sentence, and a sentence beats a paragraph.

Geometry (2026-12-16): 12px corners on blocks (`--pp-r-lg`: cards, row
lists, stat tiles, tables, Saddle's own panels), 8px on controls, buttons
and notices (`--pp-r`), 4px on chips and code; the pill stays for badges,
dots and switches. Blocks carry one soft shadow (`--s-shadow-card`);
buttons stay flat; overlays keep the DS's own.

## The UX register

1. **One idea per block.** Lead with the thing the reader came for; everything
   else is quieter or folded away.
2. **Content over chrome.** Structure comes from the frame, sections and
   hairlines, not from more panels.
3. **Say nothing rather than say nothing.** A tile reading `—` is worse than no
   tile.
4. **Plain, task-first names.** WordPress's Saddle submenu picks the page:
   Home, each installed module, then Agent setup, Context and
   Settings. Inside a module, its sidebar picks the section and the icon tab
   row the page (see "Navigation").
5. **A choice explains itself where it is made.** An option list carries one
   line per option (the access list on Agent setup) instead of a separate "what
   each option means" section.

## Constraints that still apply

- UI primitives come from `@plugpress/ui` only — no `@wordpress/components`, no
  Tailwind, no styled-components, no second UI kit.
- One Core React root per Saddle page: `#saddle-root`, carrying `data-area`,
  `data-tab`, `data-sub` and `data-view`. No second root on a page and no
  hash routing; sections are `&tab=` and pages `&sub=` URLs.
  `data-saddle-screen="area/tab[/sub][/view]"` stays on `<main>` (browser
  agents rely on it).
- Don't regress accessibility: labels, focus rings, `role`/`aria-*` semantics and
  `prefers-reduced-motion` must survive any restyling. Every text pair above
  clears AA.
- Light-only: never add a theme toggle.
- New CSS uses logical properties (`margin-inline`, `padding-block`, …).
- Portaled DS overlays read tokens from `pp-scope` on `<body>` (via
  `admin_body_class`) — keep it.
- Stylesheet order: the DS bundle (`index.css` → `saddle-admin-ds`) loads before
  Saddle's `style-index.css` so product rules win.
- **The brand mark is recolored through CSS `color`, never by editing
  `assets/brand/mark.svg`.** `class-saddle-settings.php` does
  `str_replace( 'currentColor', 'black', … )`, and that `black` is a sentinel
  core's `svg-painter.js` needs to repaint the wp-admin menu icon per the user's
  admin color scheme. The menu icon is deliberately left alone.

## Kit seams (each belongs upstream in plugpress-ui)

Kept together in one block of `style.scss`:

- the token selector names `.pp-scope`, so portaled layers get Saddle's
  palette;
- the dark overlays and code panels pinned off `--pp-action`;
- link-buttons (`<a class="pp-btn">`) get their text color back: the kit's
  `#wpbody-content .pp-app a` rule otherwise paints them link-blue;
- block titles at 13/600 and row titles at 600;
- field edges and the off switch at `#949494`; row icons without the grey
  square; no focus ring on a `Select` option (the highlight is the position);
- the header's tab row and the icon tab row drop their own border (the band
  draws it), and the active line sits inside the row, which scrolls
  sideways and would clip it.
- row lists get the card's shadow (the kit draws them flat), and a block
  nested in a card or in Advanced stays flat.

---

## History

> **DECIDED (2026-10-05, Fahim): the module sidebar is a white panel.** On
> the live CRM and Analytics pages he called the "raised" sidebar
> "disgusting": the tab band started at the sidebar's edge, the content
> centred itself and left a gap that grew with the screen, and the white
> active item read as a text field. Of the page-grey fixes he said a small
> sidebar with no background reads as a big empty space. He chose "D,
> sidebar with background" over top tabs (saddle#328); mockup
> https://claude.ai/artifact/MqHubsAeTUzwFjcdKWC2dN. Supersedes the
> 2026-10-04 "raised" sidebar below.

> **DECIDED (2026-10-04, Fahim): palette v3.** "the --pp-canvas is very close
> white.. redefine all colors make sure it look nice." The page moves from
> Jetpack AI's `#FCFCFC` to wp-admin's own `#F0F0F1`, blocks get a visible
> `#DCDCDE` edge, and every grey is WordPress's (`#1D2327` text, `#646970` the
> one secondary grey, `#8C8F94` field edges). He chose "WordPress native" over
> cool slate and warm stone, and for the module sidebar "raised" (B) over a
> white rail and a Petrol active item; mockup
> https://claude.ai/artifact/JFDVNG5GZhWsRMm13CNhh8. The brand, links, status
> colours and the one-grey rule are unchanged. Supersedes the 2026-10-02
> `#FCFCFC` canvas and `#F0F0F0` hairline.

> **SUPERSEDED (2026-10-01):** olive `#4D6410` (2026-09-26, matching saddle.to)
> and the 85/15 split with the accent on links, focus and nav. Before that,
> magenta `#DA5CC7` (2026-08-25), and before that monochrome (2026-07-04).

> **DECIDED (2026-07-10, Fahim):** the admin UI is fully migrated to
> `@plugpress/ui` — the shared PlugPress design system. Import primitives directly
> from `@plugpress/ui`; the old `admin/src/ui.jsx` compat shim is deleted. The
> system is light-only (dark mode was removed from the DS in v0.2.0).
