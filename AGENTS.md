# AGENTS.md

How this app works, how to run it and the ground rules are in
[CLAUDE.md](CLAUDE.md). This file holds notes on putting changes live.

## Deployment

The production server and every deploy are documented in a separate folder
on the owner's computer:

    /Users/johnny/projects/grocery-crud/grocery-crud-3/production-environment

Read it before giving deploy steps. The legacy-forums parts are:

- `deploy.md`, section "forums.grocerycrud.com (legacy-forums)": the deploy
  command and its expected output.
- `ops/setup/16-site-legacy-forums.sh`: the server script (`--deploy` and the
  first setup).
- `config/apache-sites/legacy-forums.*`, `config/php-fpm/legacy-forums.conf`:
  the Apache site and the PHP-FPM pool.

### Putting a change live

1. Commit and push to GitHub `master` (`grocerycrud/legacy-forums`).
2. From the owner's computer:

   ```bash
   ssh deploy@NEW_SERVER_IP 'legacy-forums --deploy'
   ```

   `NEW_SERVER_IP` is the production server's address (not written here: this
   repository is public). The user `deploy` can only run the deploy commands.

What `--deploy` does: `git pull --ff-only` of `master`, owners and modes,
**empties the page cache** (`writable/cache/webpages`), then tests 3 URLs
(expect `200`, `200`, `404`). New PHP code is live within 60 seconds (OPcache
re-checks files every 60 seconds; PHP-FPM is not reloaded).

What it does **not** do:

- **Regenerate `public/sitemap.txt`.** The file is not in Git, so a change to
  the URLs (new pages, such as the member profiles) needs `php public/index.php
  sitemap generate` run on the server as root. Ask the agent in the
  production-environment folder for the exact command.
- **Update `vendor/`.** It is not in Git. If `composer.lock` changed, the deploy
  prints a warning; ask the agent in the production-environment folder.
- **Change the database.** Production reads the full original IPB database
  (`legacy_ipboard_forums`, every `fm_` table, including `fm_members` and
  `fm_groups`), not the light dump in `database/`.
