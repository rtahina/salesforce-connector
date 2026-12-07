# WordPress Plugin — Claude Code Context

## Project identity

- Plugin name: SalesForce Connector
- Text domain: rtahina-salesforce-connector
- WordPress minimum: 6.6
- PHP minimum: 8.2

## Directory Structure

- `salesforce-connector.php` — Entry point and bootstrap only
- `src/` — PHP classes and hook registrations (one class per file, namespace `RTahina\SalesforceConnector\Slug`)
- `build/` — Gutenberg source JS/CSS and compiled build output

## Skills

Read the relevant file in `.agents/skills/` before starting a matching task:

- `skills/wp-plugin-development/SKILL.md`: developing WordPress plugins, architecture and hooks, activation/deactivation/uninstall, admin UI and Settings API, data storage, cron/tasks, security (nonces/capabilities/sanitization/escaping), and release packaging.

## Commands

- Lint PHP: `.\vendor\bin\phpcs`
- Build blocks: `npm run build:blocks`
- Run Static Analysis: `.\vendor\bin\phpcs`

## Before you generate anything

Read the main plugin file and one existing class before writing any new code.
If blocks exist, read one complete block (block.json + edit.js + render.php) before creating another.
If patterns exist, read patterns/ before creating a new pattern.
Match naming, class structure, and file organization to what already exists.

## Architecture

- Hooks register through a Loader class (includes/class-loader.php). Add new hooks there, not inline.
- One class per file. Filename: class-[classname].php in kebab-case.
- Blocks: src/blocks/[block-name]/ — each block has its own directory.
- Custom post types: includes/class-post-types.php
- REST endpoints: includes/class-rest-api.php
- Admin: admin/class-admin.php
- Frontend: public/class-public.php

## JavaScript

- No jQuery. Use native wp.\* APIs or vanilla JS.
- REST API for async operations. No new wp*ajax* hooks.
- ES modules only. No CommonJS require().
- For interactive blocks: use the Interactivity API (wp-interactivity), not custom event listeners.

## Security — non-negotiable

- Sanitize all input: `sanitize_text_field()`, `absint()`, `wp_kses_post()` — match the function to the data type.
- Escape all output: `esc_html()`, `esc_url()`, `esc_attr()` — never echo raw.
- Verify nonces on all form submissions and REST write handlers.
- Check capabilities before any data write. Use the most specific capability available, not `edit_posts` as a catch-all.
- `$wpdb->prepare()` on every direct query, no exceptions.

## What not to do

- No deprecated functions. If unsure, check the WP changelog against the version minimum.
- No hardcoded plugin version in `wp_enqueue_*`. Use the plugin constant.
- No `extract()`. No short PHP tags.
- Don't set `publicly_queryable => true` on a CPT unless it needs a public archive.
- No WP_Query that fetches full post objects when only IDs or meta are needed.
- No hooks inside class constructors. They go through the Loader.
- No `update_option()` calls without checking current value first on large data.

## Standards

- PHPCS with WordPress ruleset throughout.
- All user-facing strings wrapped with the plugin text domain.
- DocBlocks on all classes and public methods.

## Before you call a task done

Scan the files you created or modified for:

1. Deprecated functions for this WP version minimum
2. Unescaped output
3. Missing capability checks on write operations
4. Nonces on every form and REST write endpoint
5. Any `publicly_queryable` set incorrectly
6. Strings missing internationalization
7. Hooks registered outside the Loader
