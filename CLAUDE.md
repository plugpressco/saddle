# Saddle — agent guide

## Agent instructions

- Start every response with "Fahim".
- Read AGENTS.md and relevant project documentation before making changes.
- After context compaction, re-read the project instructions.
- Never guess about previous decisions or project requirements.
- If important context is missing, tell me before continuing.

## Task context

- `docs/CURRENT_TASK.md` holds the task in progress: objective, done, remaining, decisions, blockers, files being changed, next steps. It is local and not committed.
- Update it at real milestones (new task, a decision, a blocker, before a long step or when context is filling up), not after every small action. Keep it under 60 lines: replace old notes, do not append.
- A session-start hook (`.claude/hooks/restore-context.sh`) prints it with the git state after a new session, a resume and a compaction. Check what it says against the code before continuing.

> **Where this sits in the Saddle family.** Saddle (`saddle/`, free) is the
> core: the self-hosted MCP server every other piece plugs into. Saddle Pro
> (`saddle-pro/`) adds Divi site operations inside that server. Saddle
> Analytics and Saddle Rank are sibling plugins that enrol through
> `saddle_integrations` and surface as `saddle-analytics-*` and `saddle-rank-*`
> tools. Since 2026-12-16 each has its own menu under Dashboard, works without
> Saddle, and names itself on Overview through `saddle_addons`; Saddle's menu
> no longer lists them. (Saddle CRM left the family on 2026-10-08: it is Mailpuff, a
> standalone PlugPress plugin.) Saddle Cloud, the owner's Saddle account at
> cloud.saddle.to (repo `saddle-cloud`), is the opt-in hosted service, live
> since 2026-10-16. **This repo is the core.** The map is the workspace `CLAUDE.md` one
> level up; this file wins on anything it covers.

A **self-hosted WordPress MCP server**. An AI agent connects to the owner's own
WordPress and gets a tiered, approval-gated toolset: CRUD over posts, pages and
media; builder-agnostic block authoring; and a closed design-quality loop
(lint → render → preview → verify).

It is deliberately **not** a chat UI, not a screenshot engine, and not a hosted
relay. The buyer is a developer or agency already driving WordPress from Claude
Code or Codex; Saddle's job is to make the page *judgeable*, not to do the
judging.

Free Saddle **1.8.1** is the build live on WordPress.org (released 2026-12-17, tag `v1.8.1`). Before it: 1.8.0 on 2026-12-06; 1.7.0 to 1.7.10 in November (1.7.8 was never released); 1.6.3 on 2026-11-01, a hotfix cut from `v1.6.2` on `release/1.6.x`; 1.6.2, 1.6.1 and 1.6.0 on 2026-10-23; 1.5.2 on 2026-10-13; 1.5.1 on 2026-10-05; 1.5.0 on 2026-10-04. 1.4.0 only ever reached staging, so it was skipped and its changelog folded into 1.5.0. (1.1.0 is skipped on purpose: a different 1.1.0 was published on GitHub on 2026-08-02 and withdrawn, and two builds must never share a number.) **Saddle Pro** is a
separate plugin, sold commercially. Free never contains license code, and its
one upsell is the Get Premium page, plus one plain link to Saddle Cloud
(amended 2026-10-23, 2026-11-02 and 2026-11-06, below).

**The split (decided 2026-09-26, reversing "no builder code in free"):** free
edits, Pro operates the site. Free carries Gutenberg *and* Divi 5 page editing —
the Divi engine, the page/module/loop/dynamic-content tools, design-system and
Library/Theme Builder *reads* — plus every SEO integration (Yoast, Rank Math,
AIOSEO) and the WooCommerce reads. Pro keeps only site-wide Divi operations
(design-system writes, Library and Theme Builder writes, compose/clone, bulk
with undo, the design brief) and the WooCommerce bulk writes. Anything that
ships free on .org stays free forever (R6); tool names never change (R4).

Requires WordPress **6.9**, PHP **7.4**. Text domain `saddle`.

**Provenance:** rewritten clean on 2026-08-11, re-derived 2026-08-12 against the
tree. Everything here describes the code as it stands, not a plan. If the code
and this file disagree, **the code wins** — re-derive and say so to Fahim rather
than silently deviating.

---

## The three non-negotiables

Derived by reverse-engineering three competitors (Vibe AI, Novamira, AI Engine)
and finding each fails at least one. Check every change against all three.

1. **No third-party custody.** No site data, content, credentials or tool-call
   traffic ever leaves the owner's WordPress for a server we control. No relay,
   no proxy. If you're about to add `wp_remote_post`/`wp_remote_get` to an
   external host for anything other than a resource the user explicitly asked
   for, stop and ask.

   *One carve-out, added 2026-08-12 and deliberately narrow:* the **self-hosted
   build** checks for its own updates — plugin slug and installed version only,
   to one fixed endpoint, at most once every six hours, admin/cron only. No site
   URL, no user data, no telemetry. The **WordPress.org build makes no outbound
   request on its own**, because the updater file isn't in that zip (Insight,
   below, sends only after the owner clicks). Any wording
   anywhere — readme, docs, marketing — must state it this precisely rather than
   the old absolute, or it is simply false. *readme.txt was corrected on
   2026-09-22: it now leads with "never checks for its own updates" and lists
   the four user-initiated requests without an "apart from that" that contradicts
   the sentence before it. Docs and marketing still need the same pass.*

   *Saddle Cloud, decided 2026-09-27 — opt-in, and nothing changes for a site
   that is not connected.* Saddle Cloud is a separate hosted product: one AI
   connection for many sites. A site that is not connected keeps every word of
   this rule. A site talks to Cloud only after its owner connects it from
   wp-admin — never by default, by update or by migration. Once connected:

   - Cloud holds a grant the owner approved. It can only lower what an app may
     do (the `saddle_tier_ceiling` filter), never raise it, and revoking it in
     wp-admin cuts Cloud off on the next call.
   - The site still enforces everything: `Saddle_Capabilities` decides every
     call, `Saddle_Approval` issues and checks every confirm token. Cloud routes
     and records; it never bypasses a gate.
   - Cloud may store task history and, later, send content to the AI provider
     the user chose with their own key. The connect screen says both before the
     owner agrees.
   - Free — its code, its UI and every WordPress.org build — contains no Cloud
     code and makes no outbound request for Cloud. Cloud reaches a site as an
     ordinary OAuth agent through the site's own Allow screen, recognised as
     `saddle-cloud` (`Saddle_Connection_Apps`). That screen (plain PHP, one
     480px block, `assets/css/consent.css` enqueued on it alone, #487) adds
     one line for it: every agent connected through the account gets the
     access chosen. **One amendment, Fahim
     2026-11-02 ("finalize it"):** free may
     show one plain link to Saddle Cloud's Connect page with the site's
     address filled in, on Agent setup, in the welcome, and as Get
     Premium's Free button. Each opens a new tab and sends nothing; no
     notice repeats it, and no agent is told about it. **Where it sits,
     Fahim 2026-11-06** ("why saddle not show that connect with clude: i
     mean, show connect with ai but not show saddle cloud.. give offer
     connect saddle cloud.. then ask to connect with saddle local mcp.. 2
     type of mcp we have right 1 mcp for all site also induvuaial site
     mcp.. make it cleaner to present", then "ok do it"): first, not last.
     "Connect your AI agent" shows two cards of the same size, Saddle Cloud
     ("All your sites", the link) first and "Just this site" (the site's
     own address and the per-agent steps) beside it, at the top of Agent
     setup and as the welcome's connect step
     (`components/ConnectWays.jsx`). The welcome's separate Cloud question
     at its end is gone. Once Cloud is connected, its card says "Connected
     to Saddle Cloud" in place of the link. **One way in, Saddle 2.0
     (#432; Fahim 2026-11-13: "main onboarding now focus connect saddle
     cloud service", "single site connection we try hide"; his pick and
     "ok" on the mockup 2026-11-14):** the two cards became one, "Your
     Saddle account" ("SaddleWP account" until #475), with one line ("One
     address for all your sites and agents.") and one Connect this site
     button. Since #475 it carries no plan facts, chip, tile or agent
     logos: plans are named only on Get Premium. Its click turns
     on sign-in for agents on this site (the line under the button says
     so; see the auth model) and opens the account's Connect page in a new
     tab, still a link that sends nothing. The direct connection is "No
     account? Connect directly instead" in the welcome and a closed
     "Connect directly" row on Agent setup. Where no account can reach
     the site (on this computer, Plain permalinks, no HTTPS:
     `accountReach()` in `onboarding-logic.js`), the card says why and
     offers what helps instead.
   - Direct MCP keeps working unchanged (R5 in `../planning/PLAN.md`).

   "Nothing leaves your site" describes the plugin. It is false the moment it is
   said of a Cloud-connected site; marketing keeps the two apart. Since Saddle
   2.0 it is said only of the direct connection (Fahim 2026-11-13: "yes to
   all as recommended"), because the welcome now leads with the account. The
   readme says both: through the account, an agent's calls and the site's
   answers pass through `cloud.saddle.to`; a direct connection never does.

   *Insight, decided by Fahim 2026-10-26 ("take what ever best decission is ..
   go ahead"); since 2026-10-28 through the PlugPress Insight SDK
   (`includes/insight/`, a copy of `sdk/` in `plugpressco/plugpress-insight`;
   Fahim: "make simple tiny sdk", "one for all").* Free sends to PlugPress's
   `console.plugpress.io` only after one of these clicks, and nothing else
   ever does:

   - **Allow** on the card (Overview and the Plugins screen, once per site):
     the name and email of the admin who clicked it (for support), the
     address and title,
     WordPress and PHP versions, language, timezone, theme, plugins and a
     random site id, then a weekly update while it stays on, only when
     something changed. All Saddle plugins report as one brand, `saddle`.
   - **Saddle news** ticked on that card, or **Subscribe** on
     the news card (shown once site info has an answer): the address typed,
     passed to Mailpuff on plugpress.io with the Saddle news tag; Mailpuff
     asks the person to confirm. Insight keeps no address.
   - **Send and deactivate** in the Plugins screen's quick feedback: the
     reason, the answer to its question, the admin's email only if "Email
     me back" is ticked, the version, and WordPress, PHP and the language. Never
     the address.
   - **Stop sharing site info** under Saddle on the Plugins screen: one
     opt-out that clears what identifies the site.

   No thanks, the × and "Skip" send nothing. A copy of the
   site at another address gets a new id and is asked again. No agent tool reads or
   changes the answer (`plugpress_insight` and `plugpress_insight_site_id`
   are protected options; both are shared by every PlugPress plugin, so
   uninstall leaves them). `define( 'PLUGPRESS_INSIGHT', false );` or the
   `plugpress_insight_enabled` filter turns all of it off. Update the SDK by
   copying the four files from `sdk/` again (text domain `saddle`), never by
   editing them here. The public line is "Nothing leaves your site unless you
   opt in."

2. **Default-safe, not opt-out-unsafe.** New installs default to the `read` tier.
   Never change this default. Power is something the owner turns on, never
   something they have to turn off. Under the ALLOW / ASK / BLOCK model (product
   plan, Phase 2) this means every write tool starts BLOCK on a new install. A
   starting preset may be offered; it is never pre-applied. Decided 2026-09-27.
   *Built in #364 (2026-10-14):* a new app starts at Read only, which blocks
   every write; each tool then has a site-wide mode, Allow, Ask first or Off
   (`Saddle_Tool_Modes`), which can only narrow the app's role. The
   recommended set is one click on Agent setup and only tightens.
   *Ask first is off by default, Fahim 2026-11-06* ("saddle approve mode off
   by default, bypass mode on ai agent exclitly add/update/delete anythig no
   approved needed"): a tool asks first only when the owner set it so, one by
   one or through the recommended set. A tool that arrives later (an update,
   a plugin activated later) is Allow like the rest; until 1.7.0 it arrived
   as Ask first (R3, now retired; its `saddle_known_abilities` list is no
   longer read, and uninstall removes it). An owner's own Ask first
   (`saddle_ask_abilities`) is never dropped by an update. The read-only start
   for every new app is unchanged.
   *Run without asking, the same day*, per agent: on Agent setup an agent set
   to Manage the site has a switch, off by default, that only the owner turns
   on, in wp-admin. With it on, that agent's Ask-first tools run as if they
   were Allow, and its previews are skipped too (non-negotiable #3's one
   exception). It never touches Off, the role, the pause, rehearsal or drafts
   only (`Saddle_Run_Without_Asking`).

3. **No destructive action without a two-step confirm.** Any ability that mutates
   more than one row, or deletes/overwrites without recovery, goes through
   `Saddle_Approval::gate()` — dry-run preview, then a single-use, target-bound,
   15-minute token.

   *One exception, and it is the owner's choice for one agent, Fahim
   2026-11-06* ("after manage mode on, saddle every change need approved
   mode.. so about add bypass mode also if it own no need approved manually
   from admin?", then "bypass mode on ai agent exclitly add/update/delete
   anythig no approved needed"): **Run without asking** on Agent setup. For
   an agent set to Manage the site whose owner turned it on, `gate()` runs
   the change on the first call, as if a valid token had come back, and logs
   it the same way; `Saddle_Tool_Modes::run()` lets its Ask-first tools
   through. The rules around it:

   - Off by default for every agent, and only for Manage the site
     (`Saddle_Run_Without_Asking::applies()`: the flag, the role and, on the
     calling request, the tier after any ceiling). Moving the agent below
     Manage the site clears it; disconnecting it (a deleted key, a revoked
     grant) clears it.
   - Only the owner turns it on, in wp-admin (`POST
     /saddle/v1/connections/{id}/run-without-asking`, `manage_options`, and
     refused for any request made with an agent's sign-in). The option
     `saddle_run_without_asking` is in `Saddle_Settings_Guard`, so no tool
     can change it, and the owner confirms once when turning it on. The
     switch sits on one line with a "?"; the full text is in that confirm
     and never says every change can be undone (updates and installs
     can't be, #475).
   - It never skips: a tool set to Off, the role, the pause, rehearsal,
     drafts only (its publish preview passes `policy` to `gate()` and still
     previews), the Trash (delete-post and delete-page without `force` still
     trash), the log and undo. A token the agent does send is still checked.
   - The agent's context says it runs directly with no confirmation token,
     and nothing about Needs your OK; every other agent's context is
     unchanged.

---

## Hard line: Saddle does not execute code, and does not write files

The sharpest edge of the product, reaffirmed 2026-08-11 after auditing Novamira
— whose free plugin ships `execute-php`, `run-wp-cli`, `write-file`, `edit-file`
and `delete-file` behind a single `current_user_can` check, with no tiers, no
dry-run, no diff and no revert.

**In this codebase, indefinitely:**

- No `eval()`, `exec()`, `shell_exec()`, `proc_open()`, `passthru()`, `system()`.
  Grep for all six before every release; the tree is currently clean.
- No WP-CLI passthrough, no shelling out, no arbitrary SQL.
- **No filesystem writes from an agent.** No ability, and no route a
  Saddle-issued credential can reach, writes to disk. Saddle's data lives in
  the database. The only `fwrite` in the tree is inside the vendored MCP
  adapter's stdio bridge. **One owner-only exception** (#271, decided
  2026-10-04 on Fahim's "fix all", taking FOCUS-CORE-PRO D2): the connection
  check's "Fix it for me" button (`POST /saddle/v1/fix-auth-header`,
  `manage_options`) adds one marked block to `.htaccess` through core's
  `insert_with_markers()`, the way the Permalinks screen writes its rules.
  An app cannot reach that route: `Saddle_Connection::scope_credentials()`
  confines Saddle keys to the MCP route, and OAuth tokens only resolve there.
  `uninstall.php` removes the block. Nothing joins this exception; a second
  file write is a signal to redesign, not a second exception.
  WordPress's own file work is not Saddle writing files, and the readme says
  so in one line: media uploads go through core's sideload and upload
  handlers (an upload link, below under Auth model, hands its file to the same
  attachment controller), updates through core's updater (below), and a permalink change
  through `update-option` (admin tier, gated) runs `flush_rewrite_rules()`,
  which lets WordPress rewrite its own `.htaccess` block exactly as Settings →
  Permalinks does. A soft flush would leave Apache without rules after a move
  off plain permalinks, so it stays a hard flush.
- **Updates and installs run only through WordPress's own updater and
  installer, and only for what WordPress already offers.** Six tools, all
  admin tier and gated, queue a background run and never call the upgrader
  inside a request (a test pins this): `saddle/update-plugin` and
  `saddle/update-theme` (at most 10 items), `saddle/update-core`,
  `saddle/update-translations`, `saddle/install-plugin` and
  `saddle/install-theme` (one slug each). `Saddle_Update_Runner` hands each
  update to `WP_Automatic_Updater::update()`, which downloads the package core
  listed, keeps the temporary backup, and for an active plugin runs the
  loopback fatal check and restores the backup on failure;
  `Saddle_Install_Runner` hands an install to `Plugin_Upgrader::install()` or
  `Theme_Upgrader::install()`.
  Saddle installs a plugin or theme only from the WordPress.org directory, by
  slug, and only through WordPress's own installer, out of band, after a
  confirmed preview. It never takes a zip, a URL or a file. A new install
  arrives inactive. Saddle applies core updates only for releases WordPress
  already offers, through core's automatic updater: minor and security
  releases, and a major release only when the owner has turned on Saddle's
  own "Major WordPress releases" setting in Saddle → Agent setup, which is off by
  default and which no tool can change. WordPress's own "automatic updates
  for all new versions" switch does not count: it is on by default for sites
  installed since 5.6, and it decides only what WordPress does unattended.
  Translation updates go through core's language pack upgrader. Saddle never
  deletes a plugin or theme. It
  still never writes a file and never picks a package URL: the package is the
  one the WordPress.org API names, exactly as on the Add New screen, and a
  package from anywhere else is refused.
  It refuses, naming the reason, wherever core would (`DISALLOW_FILE_MODS`,
  `AUTOMATIC_UPDATER_DISABLED`, a VCS checkout, a non-direct filesystem). The
  auto-update switch is WordPress's own option. Updates decided 2026-09-27
  evening on Fahim's "research, then take the decision", replacing the same
  morning's "reported, never run"; installs, core and translations added
  2026-10-12 (#347). Majors were first behind WordPress's own switch (#351);
  that switch defaults to on for new installs, so on 2026-10-13 Fahim had
  majors moved behind Saddle's own setting, off by default (#359). Applies
  to Pro too.
- **One owner-side install, not an agent's (#367, 2026-10-22, Fahim: "ask
  user want analytics if yes then install saddle analytics direct").** The
  welcome's last question and an Overview tile offer Saddle Analytics. On the
  owner's click the page calls WordPress's own `POST /wp/v2/plugins` (or,
  for an installed copy, `POST /wp/v2/plugins/saddle-analytics/saddle-analytics`)
  with the owner's sign-in, for that one slug, as the block directory does:
  WordPress downloads the package WordPress.org names and turns it on. It is
  offered only when the owner has `install_plugins` (or `activate_plugins`
  for an installed copy), never on a network. No ability, no Saddle route
  and no Saddle key reaches it, so it is the owner installing, not Saddle.
  **Saddle Rank joined it (#409, 2026-11-10, Fahim: "add a card install auto
  saddle rank also in onboarding add that like saddle analytics").** The same
  Overview tile and welcome question, for the one slug `saddle-rank`, with Rank's
  own WordPress.org icon copied into `assets/addons/` (the add-on's
  `.wordpress.org/icon.svg`). The server offers each add-on by a fixed slug
  (`Saddle_Settings::addon_offer()`); the page's `admin/src/addon.js` is the
  one install path. No third slug without a written reason here.

If a feature seems to need any of these, that is a signal to redesign the
feature. Two reasons, both load-bearing: WordPress.org will not accept arbitrary
code execution or unrestricted file writes in a directory plugin (Novamira is on
GitHub under AGPL, not in the repository — that isn't a coincidence), and "the
agent can see the diff before it lands, and you can undo it" is the entire reason
to pick Saddle over the alternatives.

If code-writing is ever built, it is a **separate, clearly-labeled addon** with a
typed surface — never a raw `eval`, and never silently present in free. See
`ROADMAP.md`.

---

## Commands

```bash
npm run ci           # every check, before each PR: phpcs, JS lint, JS tests, build, PHPUnit
composer test        # PHPUnit — SQLite-backed, against a real WordPress
composer lint        # phpcs (WPCS)
composer lint:fix    # phpcbf
npm run build        # admin/src -> admin/build; the committed bundle must match
npm run lint:js
npx grunt build      # zip. See "Release" — do NOT use `npm run package` casually
```

The checks run on this machine, not on GitHub (Fahim, 2026-12-06):
`npm run ci` (`scripts/ci-local.sh`) runs them in order, fails if the build
changes `admin/build`, and exits non-zero if any check fails. It downloads
nothing. PHPUnit uses `SADDLE_TEST_ABSPATH` (default
`~/Workspace/wp/saddle-demo/`). `.github/workflows/ci.yml` runs only by hand.

`webpack.config.js` is wp-scripts' default with one change (#495): React's
JSX runtime comes from WordPress's `react-jsx-runtime` script, so
`index.asset.php` lists it and the bundle carries no copy (Plugin Check's
`inlined_react_jsx_runtime`). Keep it until `@wordpress/scripts` does this
itself. The zip never ships it.

WP Playground (`wp-playground` with `--auto-mount`) is the fastest way to verify
a fix on a clean install, including host-specific failures reproduced with a
small mu-plugin.

---

## The four pillars

What a connected agent gets, and where each part of it lives. A new feature
belongs *in* a pillar; if it lands beside one, that is the smell.

**1. Context — what the agent knows before it acts.** One ordered document,
assembled by `Saddle_Context::system_context()` and served identically on the
`initialize` handshake and by `saddle/get-instructions`. Sections are ordered and
tier-aware: identity, what this credential may do, how to work here, the site's
design memory, the content landscape, editing notes, skills, memory,
integrations, recent changes, the refusal playbook, owner instructions last.
Anything appended must carry its own heading at the same level and stay
budgeted — the whole thing is paid on every session, on every connected site.
Addons extend it through `saddle_system_context`.

**2. Guardrails — what the agent cannot do.** `Saddle_Capabilities` (tiers, the
pause switch, per-tool toggles, and the single source of every
`permission_callback`) and `Saddle_Approval` (dry-run preview → single-use token
bound to action, target and `bind`). Two rules that are easy to get wrong:
a destructive call must pass `bind` covering every argument the preview showed,
not just the target; and a refusal must name the gate that caused it, because
`denial_reason()` is the only thing standing between an agent and a retry loop.
`Saddle_Tool_Modes` (#364) adds Ask first: like rehearsal, it wraps every
changing tool's execute callback at registration (priority 5, so rehearsal at
10 wraps it), and until the owner approves under Needs your OK the tool's own
code never runs. Ask first applies only to tools the owner set to it, and an
agent the owner set to Run without asking skips it and every preview
(`Saddle_Run_Without_Asking`, non-negotiable #3's one exception). A tool's own preview step inside the approved run is
answered by that approval (`Saddle_Approval::run_approved()`), and
`consume_token()` refuses a confirm for an Ask-first tool until the owner
said yes, without spending the token. A token reaches a tool's code only if
it is a live token from that same tool's own preview.

**3. Tools — what the agent is offered.** Every ability declares `accessLevel`,
`destructive` and a tier via `saddle_ability_meta()` — free, Pro and the wrapped
integrations alike, which is what lets one resolver reason about all ~160 of
them. `tools/list` is filtered at **dispatch** to `is_callable_now()`; never at
registration, which happens before authentication. What filtering hides, the
context must say in prose.

**4. The system — how the agent works.** `Saddle_Playbook` bundles the free
playbooks (`build-page`, `fix-page`), `Saddle_Skills` holds the owner's, and
`Saddle_Memory` is what carries across sessions. Progressive disclosure
throughout: only the index rides the context, bodies come from
`saddle/get-skill`. Addons bundle their own through `saddle_builtin_skills` and
shadow a free one by using its name.

The seams, in one place: `saddle_system_context`, `saddle_builtin_skills`,
`saddle_ability_meta()`, `saddle_native_builders`, `mcp_adapter_tools_list`,
and `saddle_integrations` — the open API any plugin enrols through. Its tools
are wrapped by `Saddle_Integration_Engine`; a third-party slug stays off until
the owner approves it, and only `Saddle_Integrations::FIRST_PARTY` skips that.

---

## Architecture

Roles, not a file listing — the tree moves and a copied listing goes stale. Read
`includes/` directly for the current shape.

**The engine.** `Saddle_Tree` is the builder-agnostic block-tree engine
(parse / address / mutate / serialize); the `Saddle_Blocks_*` classes layer the
Gutenberg validation profile, the authoring surface, schema/tokens, and the
applied-vs-ignored echo on top of it.

**The quality loop.** `lint/` holds the design lint runner plus about 30 rules (`lint/rules/`), and
`Saddle_Lint_Accessor` is the builder seam — free ships the Gutenberg and Divi 5
accessors, and Pro adds its site-ops rules (the design brief) through the
`saddle_lint_rules` filter. `verify/` scores
the result, and the grades are **honest by design**: a structural finding caps
the letter at C, an echo finding at B, and every report carries a `coverage`
caveat, because it is server-side only and real pixels need `get-preview-url`.

**The safety model.** `Saddle_Capabilities` owns the read/write/admin tiers and
is the single source of truth for every `permission_callback`. `Saddle_Approval`
is the dry-run + confirm-token gate. `Saddle_Log` records executed mutations only
— reads stay silent.

**Context and extensibility.** `Saddle_Context` builds the auto system context
and owner instructions; its `design_numbers()` is the **single** source of the
shared design bar (Pro's skill embeds it verbatim — edit the numbers here only).
`Saddle_Integrations` wraps first-party abilities from sibling plugins (e.g.
`saddle-rank/*` as `saddle/rank-*`, which agents see as `saddle-rank-*`) with the full safety model applied on top.
`Saddle_Skills` and `Saddle_Memory` are owner-installed playbooks and agent
memory, both CPT-backed.

**Transport.** `Saddle_MCP` uses the official `WP\MCP` adapter when the site
has it (the MCP Adapter plugin, or another plugin that bundles it, such as
Gravity Forms), and its own JSON-RPC transport otherwise; the address is the
same either way. A copy of the adapter is vendored under `includes/lib/wp-mcp/`
for development and the tests, and no zip ships it. **That directory is
vendored — not a style reference, and never hand-edited.**

**The addon seam.** `admin/src/extensions.js` is a **public contract** (shell
v2): the `saddle.admin.*` `wp.hooks` filters listed in that file's header
(`settingsCards`, `tabs`, `screens`, `homeCards`, `connectionCards`, and
`mount` in `screens.jsx`). An add-on's components get a `ui` object of
already-bundled `@plugpress/ui` primitives, so addon bundles ship none of their own. Additive
changes only; anything else bumps `SHELL_VERSION` there **and**
`SADDLE_SHELL_VERSION` in `saddle.php`. An add-on feature-detects with
`window.saddleShell?.has?.( '<feature>' )`, never a version compare; the list
is `FEATURES` in that file. One of them is `settings-gear` (#503): a one-page
module (`layout => 'page'`) that sets `settings_gear => true` in its
`saddle_modules` descriptor gets Core's gear in the header, "<Title>
settings", leading to its own Settings tab. It shows on the module's own page
only, never on Settings, another tab or a drill-in view (`&view=`), so the
header stays one row at phone width. Only the exact value `true` opts
in, so a released add-on that still draws its own gear never shows two; an
add-on that opts in drops its own gear only while `has( 'settings-gear' )` is
true. Another is `settings-sidebar` (#517): Settings lists its sections in
Core's white panel and shows one at a time, so a settings card is a sidebar
item named by its `title`, drawn alone with no heading. A card may add
`icon` (an Iconoir name) and `section`, the name the address uses
(`&section=<name>`, default its `id`); Core never names an add-on's card.
Another is `home-tiles` (#521): a `saddle.admin.homeCards` card with `tile:
true` is drawn in Overview's row of tiles, and its Component gets `Tile`,
Core's tile frame, so it looks like the others (Saddle Pro's license tile,
from Pro's next release).

**Add-ons with a page of their own (2026-12-16).** Saddle Analytics and
Saddle Rank no longer register through `saddle_modules`; they add a row to
Overview through the PHP filter `saddle_addons` (`Saddle_Addons`): `key =>
array( 'title', 'status', 'url' )`. Saddle keeps the title and status as
plain text, keeps the url only when it is an admin page of this site, and
reads the filter only on Overview. Since #511 Overview draws each as a tile,
and an add-on may add what the tile shows, each optional and kept only when
clean: `number` and `label`, `score` (0 to 100, a ring), `trend` (2 to 14
whole numbers, oldest first, a line) and `note`. An add-on listed there is never offered
for install. `saddle_modules` stays for older add-on versions and other
plugins, which keep their page in Saddle's menu.

Two things worth knowing before you go looking:

- `includes/class-saddle-ecosystem.php` exists and is **intentionally never
  loaded**. It is dead code on purpose — don't wire it up.
- `class-saddle-updater.php` is **not in the .org zip**. The build drops it and
  the `require` in `saddle.php` degrades to a no-op, so its *absence* is what
  makes a build .org-safe.

For the live ability list, trust **Agent setup → What agents may do → Change tools**
in wp-admin over any count written down.

---

## Auth model

Two paths, both ending in a resolved WordPress user, both funnelling into the
same per-tool gate (`Saddle_Capabilities`). **Adding a third needs a written
reason.**

**1. Core Application Passwords — the default.** The MCP REST route requires only
`is_user_logged_in()`; core resolves Basic-Auth application passwords into the
current user. The connect wizard mints the credential via
`WP_Application_Passwords::create_new_application_password()`
(`POST /saddle/v1/clients`, `manage_options`-gated). This is the path for every
client that lets a person paste an HTTP header: Claude Code, Claude, Cursor,
VS Code, Gemini CLI.

**2. A self-hosted OAuth 2.1 authorization server — opt-in, default OFF**
(`includes/oauth/`). The written reason core's flow can't satisfy: **ChatGPT's
custom-connector screen has no field for a custom HTTP header.** It offers no
auth, an API key, or OAuth — none of which carries `Authorization: Basic`.

The server lives entirely inside the owner's WordPress.

**Access is per app (decided 2026-10-01, #286).** `Saddle_Access` gives each
connection a role: `read` (Read only), `write` (Edit content) or `admin`
(Manage the site), which are exactly the tiers. A key's role is in
`saddle_key_roles`; a grant's is its scope, chosen on the consent screen
(Read only preselected). `get_tier()` is the calling connection's role,
lowered by `saddle_tier_ceiling`; a new key or an unknown connection is
`read`, and a caller with no connection (the owner's browser) falls back to
the legacy site tier. The one-time migration gave existing keys the old site
tier and lowered each grant to `min(site tier, scope)`, so an update never
widened anything (R3, pinned by a test). **Legacy support** (Fahim,
2026-10-04, "keep legacy support"): 1.3.0 let every Application Password reach
Saddle at the site tier and recorded nothing per key, so any other key that
existed before the move keeps that tier the first time it calls Saddle and has
it stored as its role (`Saddle_Access::legacy_role()`, the moment in
`saddle_access_legacy_before`). Keys made after the update start at `read`. Only the owner sets a role, in
wp-admin; no tool can (`Saddle_Settings_Guard`). The same holds for Run
without asking (2026-11-06), the owner's per-agent switch for Manage the
site: kept in `saddle_run_without_asking`, cleared with the role or the
connection.

*Decided 2026-09-27 (#243): once the owner has turned sign-in on, the address
path is the one the connect wizard leads with for every app*, and the
Application Password is the fallback. Claude (custom connector), Claude Code,
ChatGPT, Codex, Cursor, VS Code, Gemini CLI and Windsurf all take a bare MCP
address, discover the authorization server, register themselves and send the
owner to the consent screen. That is the whole of WPVibe's "paste one URL, one
click in wp-admin" flow, self-hosted. The default is unchanged: the option
starts `false`, the wizard offers the switch (in the welcome, the same "Let
agents sign in" switch as Agent setup, beside this site's address, #483) and
never flips it on its own, and a plain-HTTP or plain-permalink site stays on
keys.
*Since Saddle 2.0 (#432, Fahim's pick 2026-11-14):* the welcome's and Agent
setup's Connect this site button is a second labelled way to turn it on. The
line under the button says the click turns on sign-in for agents and opens
the Saddle account; it calls the same `POST /oauth-settings` as that
switch, and only on the owner's click. Without it a fresh install
could not finish connecting the account (plan phase 1, 2026-11-13).

Constraints that must not be relaxed: PKCE **S256 only** (never `plain`),
redirect URIs matched by **exact string comparison** (never prefix), refresh
tokens rotate with reuse detection, authorization-code replay revokes the whole
grant, and dynamic registration grants nothing until an administrator completes
consent.

The redirect rule has exactly one exception, which RFC 8252 §7.3 makes
mandatory (decided 2026-09-27, #216). On a plain-HTTP loopback URI
(`127.0.0.1`, `[::1]` or `localhost`), the **port** may differ from the
registered one, because a native client like Claude Code listens on a new port
each time. The host, path and query must still match byte for byte, and
nothing else is relaxed. It lives in one place,
`Saddle_OAuth_Clients::redirect_uri_matches()`. The token endpoint still
compares against the exact URI used at authorize time.

**An upload link is not a third sign-in (#412, decided 2026-11-12 on Fahim's
"ok do it").** The written reason: `upload-media` takes a public URL or base64
text inside the tool call, and an agent cannot write a file of normal size out
as text. `saddle/create-upload-link` (write tier, `upload_files`, its own
Allow / Ask first / Off) answers with `saddle/v1/upload/<token>`, which takes
one raw file by `PUT`. Nobody signs in on that route; the token is the
permission, as a preview link's is. It stays narrow because:

- The link is bound to the user, the connection, one filename and one exact
  size. Only the token's hash is stored. It works once (claimed before anything
  else runs) and for ten minutes.
- When the file arrives, `Saddle_Upload_Link::still_allowed()` asks the gate's
  questions again for the stored connection: paused, tool Off, domain, the
  connection still there and still at write, the user still holding
  `upload_files`. A link made before any of those changed uploads nothing.
- The bytes go to core's attachment controller as that user
  (`Saddle_Abilities::upload_bytes_to_library()`, shared with `upload-media`).
  The route reads nothing and reaches nothing else, and every token that is not
  open gets the same refusal.

Do not widen it: no second file per link, no longer life, no reads, and no
other route that takes a token in place of a sign-in without its own written
reason here.

---

## Conventions

Applies to `includes/**/*.php` and `admin/src/**`. The shared WordPress rules are
in the managed block below; these are the Saddle-specific additions.

- Every ability declares explicit `accessLevel` (`read`/`write`/`admin`) and
  `destructive` (`true`/`false`). **Don't infer the tier from the function body.**
- Ability `description` fields are read by the agent to decide when to call the
  tool. Write them like documentation, not code comments — that text *is* the
  interface.
- Outbound fetches go through `Saddle_HTTP`, which carries the SSRF guard. Don't
  hand-roll a second `wp_remote_get`.
- The internal CPTs — `saddle_log`, `saddle_skill`, `saddle_memory`,
  `saddle_oauth`, `saddle_approval` — stay `public => false`, out of search
  and out of REST.
- **Skill bodies are Markdown-as-DATA.** `sanitize_body()` keeps them
  byte-identical (UTF-8 and control-char strip only). Never run a skill body
  through `wp_kses` or `esc_html`: angle-bracket placeholders like `<id>` are
  instruction text the agent must receive verbatim.
- Regenerate `languages/saddle.pot` whenever strings change. It has gone stale
  before and shipped missing an entire feature's worth of msgids.
- React UI: **`@plugpress/ui`** is the kit, installed **from the npm registry**
  (`^0.12.0`), not from a GitHub tag. No `@wordpress/components`, no Tailwind,
  no second kit. Product-specific pieces (BrandMark, the app logos, the
  activity timeline) stay in-plugin, styled on `--pp-*` tokens.
  Light-only. The brand mark is single-sourced from `assets/brand/mark.svg`.
  Read `admin/DESIGN-ALIGNMENT.md` before writing admin CSS.
  - The old npm trap is gone with the git pin — `npm install` re-resolves a
    registry range normally, and the lockfile now carries an integrity hash
    instead of a commit. **Don't repin to `github:plugpressco/plugpress-ui#vX`.**
    `plugpress-ui`'s own `fleet:bump`/`fleet:release` still rewrite consumers to
    git tags, so running those from that repo will undo this; that tooling needs
    fixing there before it is used against Saddle again.

---

## Testing

PHPUnit, SQLite-backed, running against a real WordPress — the test files in
`tests/`. Setup is in `tests/README.md`.

**What a new ability needs, every time:**

- The happy path.
- A tier test: the ability is refused below its declared `accessLevel`.
- If `destructive`, a gate test: no token returns a preview and mutates nothing;
  a valid token executes exactly once; a reused token fails.
- A contract test if it has a stable output shape other code depends on.

**How to write them:**

- Drive the real code path. A test that re-implements the logic it is checking
  passes forever and proves nothing — this has bitten this repo before.
- When you find a bug, pin the *actual* behaviour with a regression test before
  fixing it, and leave the test naming the symptom.
- Third-party or core behaviour we depend on gets pinned too, so a core update
  surfaces as a red test rather than a customer email.

**Before any release, verified in a real install — not just in the UI:**

- [ ] Fresh install defaults to the `read` tier (check the DB row)
- [ ] A destructive call without `confirm_token` returns a preview and mutates nothing
      (from an agent without Run without asking)
- [ ] A destructive call with a valid, unused token executes exactly once
- [ ] Run without asking is off for every agent on a fresh install and after
      the update, and appears only for Manage the site
- [ ] `delete-post` / `delete-page` without `force` trashes, never permanently deletes
- [ ] The **wporg** zip contains no `class-saddle-updater.php`, and makes no
      outbound request until the owner clicks Subscribe, Send or Stop sharing
      (Insight), verified in the zip, not in the source tree
- [ ] Connect flow round-trips and revoke actually invalidates the credential
- [ ] Grep for the six execution functions — zero hits outside the vendored adapter
- [ ] Plugin Check runs clean **against the built zip**, not the dev tree

Two Plugin Check traps worth remembering: scanning the symlinked dev tree reports
files that never ship, and staging the zip under any folder name other than
`saddle` forces a text-domain mismatch on every string in the plugin.

---

## Release

- **Approval confirmed 2026-09-07**, when 1.0.0 went live on WordPress.org, so the
  old "no public version above 1.0.0" gate is released. The short-lived 1.1.0
  release was reversed on 2026-08-03; that is why the gate existed.
- **Interim builds use a release-candidate suffix: `1.0.0-rc1`, `-rc2`, …** Never
  ship two different zips under one number — three distinct builds were all
  called 1.0.0 at once, and "I'm on 1.0.0" stopped carrying information.
  `version_compare` sorts `1.0.0-rc2` **below** `1.0.0`, so every rc install
  upgrades cleanly onto the real release. `Stable tag` never moves for an rc.
- Never run `grunt release` / `npm run package` casually — they bump the version.
  Build with `npm run build && npx grunt build`.

### Two build channels

| Command | Zip | Updater | Use |
|---|---|---|---|
| `grunt build` | `saddle-<v>.zip` | **excluded** | WordPress.org. Safe by default |
| `grunt build --channel=selfhosted` | `saddle-<v>-selfhosted.zip` | included | plugpress.co, customer test builds |

A WordPress.org release runs from a `v*.*.*` tag: `.github/workflows/release.yml`
builds the wporg zip, checks it, makes the GitHub release and commits it to
WordPress.org's SVN.

`clean:dist` wipes `dist/` on every run, so the two zips cannot coexist — build
and upload one at a time. Submitting a `-selfhosted` zip to WordPress.org is an
instant rejection; the filename suffix exists to make that mistake visible.

Self-hosted releases publish to R2 through the shared worker
(`plugin-update-workers`), with that repo's script:
`./scripts/release.sh saddle <version> <zip> <manifest>`. The permanent download
link is `https://updates.plugpress.co/v1/latest?slug=saddle` — every
`/v1/update` package URL is a 7-day HMAC token, so nothing else is safe to link
to from a site or an email.

The version lives in five places and they must agree: the plugin header,
`SADDLE_VERSION`, `readme.txt` stable tag, `package.json`, `package-lock.json`.
Any change to user-facing behaviour updates `readme.txt`'s changelog in the same
change. `Tested up to:` moves only when Fahim has verified against a newer WP.

---

## What NOT to do, even if it looks like a small improvement

- Don't add a "quick mode" that skips the approval gate for trusted users. A real
  safety mechanism defaulted-out under friction pressure is what broke trust in
  all three competitors that were checked. **The one exception is Run without
  asking (Fahim, 2026-11-06, non-negotiable #3):** the owner's switch for one
  agent set to Manage the site, off by default. Don't add a second one, don't
  turn it on by default or for a role below Manage the site, don't let a tool
  or an agent's sign-in turn it on, and don't let it skip Off, the role, the
  pause, rehearsal, drafts only, the Trash or the log.
- Don't add PHP execution, filesystem writes or shell WP-CLI as a power-user
  convenience. See the hard line.
- Don't install a plugin or theme from a zip upload, a URL or a file path, and
  don't add a tool that takes one. Installs come only from the WordPress.org
  directory, by slug, with the package its API names. Don't activate anything
  as part of an install either; activation stays its own confirmed step.
- Don't add `delete-plugin` or `delete-theme`. Removing a plugin or theme
  stays in wp-admin.
- Don't change the default tier away from `read`, even temporarily for testing.
- Don't remove the Application Password path now that OAuth exists. Every
  header-capable client uses it, it needs no consent round-trip, and it is the
  only path that works while the OAuth toggle is off — which is the default.
- Don't turn OAuth on by default, and don't start a new app above `read` or let a
  tool change a role. All three are load-bearing for non-negotiable #2.
- Don't let a tool change a mode or Run without asking, and don't let the
  recommended set loosen anything. Since 2026-11-06 ("saddle approve mode off
  by default") a new changing tool arrives at Allow, but never let an update
  drop a tool the owner set to Ask first. Ask first is the owner's word in
  wp-admin; never accept a chat "yes" in its place.
- Don't wire up `Saddle_Ecosystem`.
- Don't put licensing or upsell code in free, and never let a free tool mention
  Pro or leave a visible gap for a Pro tool (wp.org guidelines 5 and 11).
  **Two exceptions, Fahim 2026-10-23 (#373) and 2026-11-02:** **Saddle →
  Get Premium** (Get Pro until 2026-11-02), the last menu item, shows Saddle
  Cloud's Free, Go, Pro and Ultimate plans (Ultimate's key stays `reach`) with their prices
  (`admin/src/get-pro-logic.js`, kept equal to saddle-cloud's
  `src/shared/plans.ts`), buttons to each plan's checkout through the
  account's `cloud.saddle.to/start?plan=` (#434; saddle.to's checkouts until
  then), and Free's button
  to Saddle Cloud. And the **one Saddle Cloud link** of non-negotiable #1's
  amendment: since Saddle 2.0 (#432) the one way in, at the top of Agent
  setup and as the welcome's connect step (`components/ConnectWays.jsx`).
  Nothing else: no notices, no nags, nothing locked, no outbound request; Get Premium is gone once Saddle Pro is
  installed, active or not (`Saddle_Modules::offers_pro()`, the
  `saddle_show_get_pro` filter), and no agent reads about either
  (`Saddle_Modules_View::all()` and the context skip them). Builder
  code other than Gutenberg and Divi 5 still does not belong here (ROADMAP NO list).
- Don't edit `includes/lib/wp-mcp/` — it is vendored. Fix upstream and re-vendor.
  **No zip ships the library:** the Gruntfile excludes `includes/lib/**` on
  both channels (#113). It exists so the development tree and the test suite
  run the adapter path that real sites get from the official MCP Adapter plugin
  or from another plugin that bundles it, such as Gravity Forms 3.1. Keep it on
  the version those sites run (0.6.1 since #218). **One deviation exists and
  is recorded, not hand-applied:** every i18n text domain in there is rewritten
  to `saddle`, so that if a build ever ships it again, translators see one
  domain instead of two. That rewrite lives in `scripts/revendor-wp-mcp.php`. Re-vendoring is: drop in
  upstream, run the script, run the suite. `--check` reports pending work and
  exits non-zero — run it before a release, because a fresh upstream copy
  silently reverts the rewrite and nothing else would notice. The script
  touches only the text-domain *argument*; `'mcp-adapter'` also appears as an
  ability category and the adapter's server id, and those are identifiers.

---

## WordPress plugin readme writing

Apply these rules when writing or editing a plugin's `readme.txt`.

### Agent workflow

1. Read the existing readme, plugin code, and current product notes.
2. Confirm features, requirements, and Free/Pro limits. Flag missing facts. Never guess.
3. Draft the copy. Remove hype and repeated ideas.
4. Check facts and WordPress formatting before finishing.

### Writing rules

- Use simple English, correct grammar, and active voice.
- Keep one idea per sentence. Aim for fewer than 20 words per sentence.
- Keep paragraphs to two or three short sentences.
- Open with what the plugin does and who it helps.
- Explain each feature as `Feature name: What the user can do.`
- Use concrete verbs: add, create, choose, edit, display, export.
- Group related features. Explain each feature once.
- Avoid repeating the same benefit in different words.
- No em dashes, emoji headings, all-caps slogans, or repeated exclamation marks.
- Avoid filler: "unlock," "seamless," "game-changing," "revolutionary," and "take it to the next level."
- Skip generic openings like "whether you're a beginner or a professional."
- Replace "powerful" or "easy to use" with a specific action or result.
- Never invent features, user counts, compatibility, speed gains, or guarantees.
- Use keywords naturally. Do not repeat the plugin name in every paragraph.

### Readme structure

- Keep the short description within 150 characters, without markup.
- Use WordPress headings: `=== Plugin Name ===`, `== Description ==`, and `= Feature group =`.
- Start with a short introduction, then list the main features.
- Separate Free and Pro features.
- State account, API key, payment, and external service requirements where relevant.
- Include useful setup steps, real FAQ answers, screenshot captions, and factual changelog entries when applicable.
- Preserve accurate metadata and links.
- Do not change versions or "Tested up to" without evidence.

### Feature example

Avoid:
"Unlock stunning visual experiences with our powerful carousel."

Use:
"Image carousel: Display selected images in a slider."

### Final check

Can a WordPress user quickly understand what it does, what is included, and how to start?

Remove any sentence that adds no useful information.

---

## Where state lives

**This repo is PUBLIC** — it is the WordPress.org source repo. Business record
lives in the private `plugpressco/saddle-planning`, cloned beside this one at
`../planning`. Never commit pricing, margins, competitor analysis, customer
detail or internal correspondence here. The public list prices on the Get
Premium page (#373) are the one exception: saddle.to shows the same numbers. Engineering docs and the agent skills
stay public on purpose: a repo where anyone can read the security rules and grep
for `eval(` is evidence for the "no code execution, no filesystem writes" claim.

- **`../planning/STATUS.md`** — read at the start of a session ("Last session" is
  what happened, "Next up" is what's queued) and update at the end. It is the
  session log; this file is the durable rules. **Private repo.**
- **`ROADMAP.md`** — direction and the ordered next moves. Public, and it stays
  the authorizer of what ships next.
- **`../planning/PLAN.md`** — the product plan: direction, what is free and
  paid, the roadmap, and the rules that protect current users (R1 to R10).
  Destination, not tickets. The app's architecture and security rules are in
  `../planning/CLOUD-PLAN.md`. **Private repo.**
- **GitHub Issues + project #3** — the backlog. Not chat, not a local file.
- **`admin/DESIGN-ALIGNMENT.md`** — read before writing admin CSS.
- **`tests/README.md`** — how the SQLite-backed suite runs.
- **WordPress.org review rules:** in the workspace guide one level up (`../AGENTS.md`), not in this repo.
- **`.claude/skills/wp-security-rules/`** — Saddle's tier/gate/escaping judgments
  that phpcs cannot make. Load it when writing request-handling PHP.

<!-- BEGIN plugpress:architecture (managed by fleet:blocks) -->
## Architecture rules

- Directory boundaries: the admin layer may call the core/domain layer. The core
  layer must never call the admin or REST layer. No REST controller renders HTML.
- Before writing a new helper, grep this plugin's shared helper location and
  `plugpress-sdk`. If something within 80% of what you need exists, extend it —
  don't add a variant.
- Every hook callback is a thin wrapper. Business logic goes in a class method
  that is callable and testable without WordPress loaded.
- No new top-level class without a stated reason it isn't a method on an existing
  one.
- No feature flags, config options, or abstraction layers for hypothetical future
  needs. Build the concrete case.
- Max ~300 lines per class. Hitting it is a signal to split, not to reformat.
<!-- END plugpress:architecture -->

<!-- BEGIN plugpress:security (managed by fleet:blocks) -->
## WordPress plugin rules

The baseline every PHP file is held to. None of it is optional, and a reviewer at
WordPress.org will check most of it.

**Security**

- `defined( 'ABSPATH' ) || exit;` at the top of every PHP file. `uninstall.php`
  guards on `WP_UNINSTALL_PLUGIN` instead.
- **Sanitize on the way in, escape on the way out** — always both, never one as an
  excuse for the other. `sanitize_text_field`, `absint`, `sanitize_key`,
  `wp_kses_post` in; `esc_html`, `esc_attr`, `esc_url`, `wp_kses_post` out.
  Escape at the point of output, not in a variable three functions earlier.
- Every SQL query goes through `$wpdb->prepare()`. Never interpolate a variable into
  a query string, including table-name fragments built from input.
- **Capability checks, never role checks.** `current_user_can( 'edit_posts' )`, not
  `in_array( 'editor', $user->roles )`.
- Nonces on every admin-initiated write (`wp_verify_nonce` / `check_admin_referer`).
- Every REST route declares a real `permission_callback`. `__return_true` is only
  acceptable on a genuinely public endpoint, and then it needs a comment saying why.
- No credentials, keys or tokens in the repo, in logs, or in an error message.

**Naming and isolation**

- Prefix everything: classes, functions, hooks, options, transients, constants and
  asset handles. No bare global anything.
- Never assume another plugin or theme is present. Guard with `class_exists()` /
  `function_exists()` at every consumption site, not once at boot — a guard that is
  always true is worse than none, because it hides a mistake for weeks.
- Don't break backward compat on a public hook or filter without flagging it
  explicitly in the PR body under a `## Breaking` heading.

**Data**

- Options: no unbounded growth, and think about autoload. Anything that accumulates
  (logs, tokens, codes) needs a bounded GC sweep.
- CPTs used as internal storage stay `public => false`, out of search and out of REST.
- Transients for cached remote reads, with a sane TTL. Never cache a permission
  decision.
- Activation seeds the safe default. Deactivation cleans up scheduled events.
  `uninstall.php` removes what the plugin created — and nothing it didn't.

**i18n**

- Every user-facing string goes through `__()` / `esc_html__()` / `_n()` with the
  plugin's text domain. No exceptions, including error messages.
- Never build a sentence by concatenating translated fragments. Use placeholders and
  `sprintf`, so translators see the whole sentence.
- Regenerate the `.pot` whenever strings change. It has gone stale before and
  shipped missing an entire feature's worth of msgids.

**Performance and hygiene**

- Admin assets enqueue only on the plugin's own screen, with an explicit dependency
  array and version. Nothing global.
- No queries in a loop, no `posts_per_page => -1` on a user-facing path.
- No `error_log()`, `var_dump()`, or commented-out dead code in a commit.
- Dev files never ship: `tests/`, `dist/`, configs, `.github`, root `*.md` and every
  dot-file are excluded from the zip. Verify in the built zip, don't assume.

**Coding standards**

- **WordPress Coding Standards (WPCS)** for PHP — *not* the ET/Divi `et-phpcs`
  ruleset, which is only for Divi/Elegant Themes products. Tabs, not spaces.
<!-- END plugpress:security -->

<!-- BEGIN plugpress:plugpress-ui (managed by fleet:blocks) -->
## @plugpress/ui

This plugin's admin UI is built on the PlugPress design system. Before building or editing any
admin UI, read the usage guide shipped with the package:

    node_modules/@plugpress/ui/docs/consumer-agent-guide.md

It covers setup, the design rules you must follow, the component inventory, and why UI changes
don't appear until the pinned tag is bumped and the plugin is rebuilt.

**Never edit the library from a plugin task.** If a component needs a change, that is a separate
issue in `plugpressco/plugpress-ui` — editing `node_modules/` fixes nothing and is lost on the
next install. Read the guide from the installed package rather than copying it into this repo:
a forked copy goes stale against a pinned tag and starts telling agents the wrong export surface.
<!-- END plugpress:plugpress-ui -->

<!-- BEGIN plugpress:session (managed by fleet:blocks) -->
## Session workflow

This repo is tracked on the [PlugPress HQ](https://github.com/orgs/plugpressco/projects/3) org board (plugpressco, project #3).

- **Start of session:** read `../planning/STATUS.md` (private repo) — "Last session" says what happened, "Next up" says what's queued.
- **During the session:** keep the board honest — move cards across Status (Todo → In Progress → Done), and set Tier (`build` / `slow-burn` / `maintain`) and Work Type (`bug` / `feature` / `support` / `marketing` / `interrupt`) on anything new.
- **End of session:** update `../planning/STATUS.md` — replace "Last session" with what actually happened this session, and refresh "Next up" for whoever (or whatever) picks this up next.
<!-- END plugpress:session -->

<!-- BEGIN plugpress:workflow (managed by fleet:blocks) -->
## GitHub workflow

Tracked on the **PlugPress HQ** org board, project #3
(`https://github.com/orgs/plugpressco/projects/3`). One board for everything; don't
spin up a second.

Every feature, bug or backlog idea that comes up in conversation becomes a GitHub
issue — not a note in chat, and **not a local `TASKS.md`** (that backlog was retired
on 2026-07-06; don't recreate it).

### Definition of done

A task is not done when the code works. It is done when all of these are true:

1. Every change is committed — no dirty tree, no untracked source files
2. The branch is **pushed to `origin`**
3. A PR exists, linked to the issue with a closing keyword
4. Checks are green, or the failure is reported explicitly
5. The merge policy below has been followed

**Never end a turn with unpushed commits or uncommitted changes.** If you stop
mid-task for any reason, commit and push what exists first, then say where you
stopped. If a push or PR step fails — auth, protected branch, no remote, network —
say so in the final message with the exact error. Don't stop silently, and don't
imply the work shipped.

### The loop

**1. Pick up the issue.** If it's vague or has no acceptance criteria, ask before
writing code.

```bash
gh issue view <N>
gh issue edit <N> --add-label "in-progress"
```

**2. Branch from an up-to-date `main`,** via `gh issue develop` so GitHub links it:

```bash
git checkout main && git pull --ff-only origin main
gh issue develop <N> --base main --name feat/<N>-short-slug --checkout
```

| Type | Prefix | Example |
|---|---|---|
| Feature | `feat/` | `feat/142-site-editor-reads` |
| Bug fix | `fix/` | `fix/151-nonce-stripped` |
| Refactor | `refactor/` | `refactor/160-lint-accessor` |
| Docs | `docs/` | `docs/163-readme-changelog` |
| Chore / deps | `chore/` | `chore/165-bump-wp-tested` |

**3. Commit at each logical checkpoint** — not one giant commit at the end.
Conventional Commits, one concern per commit, subject ≤ 72 chars, imperative mood:

```
feat(blocks): add list-templates and get-template abilities

Refs #142
```

Never commit `vendor/`, `node_modules/`, build output, `.env`, local WP config or
`.DS_Store` — if they appear, fix `.gitignore` in the same PR. Never commit
commented-out dead code or debug `error_log()` / `var_dump()`.

**4. Push after the first commit,** then after each one — the branch should be
visible on GitHub at any moment.

```bash
git push -u origin HEAD
```

**5. Open the PR as soon as the branch is pushed.** Draft is fine while work
continues; `gh pr ready <N>` when it's done.

```bash
gh pr create --base main --draft --title "feat: site-editor reads (#142)" --body-file .git/PR_BODY.md
```

```markdown
Closes #142

## What
One paragraph, plain language.

## Why
The problem from the issue.

## How
- Key decisions
- Anything non-obvious a future reader would trip on

## Testing
- [ ] The repo's own build / lint / test commands run clean (name them here)
- [ ] Verified in a real install, not just in a story or a unit test
- [ ] No notices or warnings with `WP_DEBUG` on

## Screenshots
(admin UI changes only)
```

`Closes #N` is mandatory — it auto-closes the issue and keeps the board honest. Use
`Refs #N` only when the PR genuinely doesn't finish the issue.

**6. Verify before merge.** Run `npm run ci` before opening the PR and again before merging. GitHub's CI workflow (`.github/workflows/ci.yml`) no longer runs on push or PR; it runs only by hand (Fahim, 2026-12-06). **Report a red check even when the failure predates your branch** — say which test and which issue tracks it. Never write "green" over an inherited failure.

**7. Merge — solo fast mode.** Once checks are green and the description is
complete, merge it yourself:

```bash
gh pr merge --squash --delete-branch
git checkout main && git pull --ff-only origin main
```

**Stop and ask Fahim first** if the PR touches licensing/activation, payments or
Freemius, database schema or migrations, uninstall routines, anything that ships to
WordPress.org, a version bump, or more than ~400 changed lines.

**8. Close the loop.** Remove the `in-progress` label, confirm the issue closed, move
the card to Done on project #3, and set its Tier (`build` / `slow-burn` / `maintain`)
and Work Type (`bug` / `feature` / `support` / `marketing` / `interrupt`).

### Issue hygiene

- **One issue = one PR = one branch.** Unrelated work found mid-task becomes a new
  issue (`gh issue create`), not scope creep.
- Post a short progress comment when a task spans sessions: what's done, what's left,
  branch name.
- If an issue turns out to be wrong — not reproducible, already fixed, bad premise —
  say so and ask before closing.

### Version bumps

**Do not bump the plugin header `Version:`, the version constant, or a published
package tag on your own.** Version bumps need Fahim's explicit OK, every time. If a
PR needs one, write the changelog entry against the intended version, say so in the
PR body, and ask. Unreleased plugins stay at `1.0.0`.

### Hard stops — ask before

- Force-pushing anything (`--force`, `--force-with-lease`)
- Rewriting history on a branch that already has a PR
- Pushing directly to `main`
- Deleting branches you didn't create
- Committing anything that looks like a credential, API key or license key
- Merging a PR that touches the ask-first surfaces above

### Final message format

```
Branch:  feat/142-site-editor-reads (pushed)
PR:      https://github.com/plugpressco/saddle/pull/57
Checks:  green
Issue:   #142 — will auto-close on merge
Status:  merged / awaiting your review / blocked on X
```

If any line would say "not pushed" or "no PR", go back and finish it.
<!-- END plugpress:workflow -->
