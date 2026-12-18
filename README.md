# Saddle: connect your AI agent to WordPress

Saddle is a free MCP server for WordPress. It runs on your own site. Your AI agent can read and edit posts, pages and media, build pages, and run updates. A new agent can only read, and big changes show a preview first.

- **Requires:** WordPress 6.9 or later, PHP 7.4 or later
- **Website:** [saddle.to](https://saddle.to)
- **Download:** [WordPress.org](https://wordpress.org/plugins/saddle/)
- **License:** GPL-2.0-or-later
- **Author:** [PlugPress](https://plugpress.io/)

## Who it is for

Saddle helps site owners, developers and agencies who already use an AI agent. Connect through your Saddle account, with one address for all your sites. Or connect an agent straight to your site, with no account.

It works with:

- Claude and Claude Code
- ChatGPT
- Cursor and VS Code
- Codex, Gemini CLI and Windsurf
- Any other AI agent that supports [MCP](https://modelcontextprotocol.io)

## Features

### Content

- **Posts and pages:** Create, edit and delete posts and pages.
- **Custom content types:** Work with the post types your plugins and theme add.
- **Media:** Upload images and files from a URL or from your computer, and edit their details.
- **Categories, tags and search:** Create categories and tags, and find any post, page or media item.
- **Menus:** Create menus, change their items, and choose which menu shows in each theme location.
- **Users:** List users and read their profiles.

### Page building

- **Block pages:** Build pages with blocks you can still edit in the block editor, and add, edit, move or remove single blocks.
- **Theme styles:** Use your theme's colors, fonts, spacing and patterns, and add a design system to a block theme.
- **Templates and patterns:** On a block theme, change a template, the header or the footer, add a template part, or save a section as a pattern. Theme files are never edited.
- **Divi 5 pages:** Build and edit pages with real Divi modules, loops, dynamic content, interactions and presets.
- **Page check:** Find layout, contrast and accessibility problems, with a fix for each one.
- **Preview:** Get a short-lived preview link for a page.

### Integrations

- **SEO:** Read and edit SEO titles and descriptions with Saddle Rank, Yoast SEO, Rank Math or All in One SEO.
- **WooCommerce:** List and read products and variations, and orders with Edit content.
- **Unsplash:** Find and import free stock photos. You need your own Unsplash API key.

### Site management

These tools stay off until you give an agent **Manage the site**.

- **Settings:** Change the site title, permalinks and reading options.
- **Plugins and themes:** Activate, deactivate and switch them. Install by name from WordPress.org only.
- **Updates:** Apply plugin, theme, WordPress and translation updates through WordPress's own updater, which keeps a backup.
- **Site Health and cache:** Read Site Health results and clear the cache.

### Skills and memory

- **Skills:** Add Markdown guides that tell your AI how you work. Guides to build a page and fix a page are included.
- **Memory:** Let your AI save notes for later sessions.
- **Recent changes:** Show each new session what changed on the site.

## Safety

- **Access levels:** Choose Read only, Edit content or Manage the site for each agent. A new agent starts at Read only.
- **Previews:** See a preview before anything is deleted, overwritten or installed.
- **Tool modes:** Set each tool to Allow, Ask first or Off. Ask first waits for your OK in wp-admin.
- **Drafts only, Practice mode and Pause:** Keep new posts as drafts, let an agent practise while nothing is saved, or block all AI requests with one switch.
- **Logs and Undo:** Every change and blocked request is logged. Most changes can be undone.
- **Protected settings:** The AI cannot change the site URL, security keys, user roles or admin email.

Saddle never runs code from the AI. It has no shell access. It does not write files.

A delete or overwrite takes two calls. The first call shows a preview and returns a one-time token. The second call must send that token. The token expires after 15 minutes. You can let one agent with Manage the site skip the preview. That switch is off until you turn it on.

## Getting started

1. Install and activate Saddle from **Plugins → Add New**.
2. In Saddle's welcome, click **Connect this site**. It turns on sign-in for agents and opens your Saddle account. Or choose **Connect directly instead**, pick your agent and paste the address into it.
3. Approve the connection when your site asks.
4. To allow changes, choose Edit content or Manage the site next to the agent on **Saddle → Agent setup**.

The MCP endpoint is `POST /wp-json/saddle/v1/mcp`.

### Connecting an AI agent

Agents that sign in get the access an administrator approves on your site. Sign-in needs HTTPS and pretty permalinks. Without them, an agent uses a WordPress Application Password that works only with Saddle. It cannot reach the rest of the REST API.

## Writing a Skill

A Skill is a Markdown file. Only an administrator can add one. A Skill cannot give the AI more access than the level you chose.

```markdown
---
name: publish-a-post
description: How we publish posts on this site.
when_to_use: publishing or scheduling a post
---

# Steps
- Draft first, never publish directly.
- File under a category from list-categories.
- Keep the excerpt under 155 characters.
```

## Privacy

- A direct connection goes from your AI agent to your site. Nothing passes through our servers.
- Through your Saddle account, an agent's calls and your site's answers pass through `cloud.saddle.to`.
- Saddle sends nothing about your site unless you opt in.
- Saddle stores its settings, Skills, memory and logs on your site. Uninstalling removes them.

`readme.txt` lists every outside request Saddle can make.

## Saddle Pro

[Saddle Pro](https://saddle.to/pricing/) is a paid add-on for Divi 5 sites. It needs this free plugin. Pro adds:

- **Divi design system:** Create, edit and delete Divi global colors, fonts, variables and presets.
- **Divi Library and Theme Builder:** Save, update, apply and delete Library items, and assign Theme Builder templates.
- **Whole pages:** Build a new Divi page in one step, or clone one.
- **Site-wide changes:** Swap an image or apply a preset across many pages, with undo.
- **Design brief:** Save a page's design plan and check the page against it.
- **WooCommerce:** Update prices, stock, status and categories across many products, with undo.

Divi 5 page editing, the SEO tools, and the WooCommerce product and order reads are part of the free plugin. Every feature in the free plugin stays free.

## How it works

Saddle registers each tool as a WordPress Ability and serves them over MCP itself. If the MCP Adapter plugin is active, Saddle uses it instead. You do not need to install anything else.

Each tool checks the agent's access level and the user's capabilities. Delete tools also need the two-step confirmation.

## Add Saddle support to your plugin

Any plugin can offer its own tools through Saddle. Register them on the WordPress Abilities API, then add one entry to the `saddle_integrations` filter. Saddle applies its access levels, confirmations and logs to them. Tools from other developers stay off until the site owner switches them on.

See [Build a Saddle integration](docs/integrating.md).

## Development

The admin app uses `@wordpress/scripts`. Composer installs the test tools.

```bash
# Every check before a pull request: phpcs, JS lint, JS tests, build, PHPUnit
npm run ci

# Admin app
npm install
npm run build          # production build
npm start              # watch mode

# PHP tests (WordPress on SQLite)
composer install
composer test

# Build the zip without changing the version
npm run build && npx grunt build
```

Do not run `npm run package` or `grunt release` unless you are making a release. Both change the version number.

## License

[GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html). The copy of the MCP Adapter (`WP\MCP`) in `includes/lib/` is GPLv2 or later. It is used for development and tests, and no zip ships it.

Made by [PlugPress](https://plugpress.io/).
