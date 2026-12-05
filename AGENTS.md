# AGENTS.md

How this app works, how to run it and the ground rules are in
[CLAUDE.md](CLAUDE.md). This file holds notes on putting changes live.

## Production commands: only the site owner runs them

**The agent never runs a command on the production server.** No `ssh`, `scp`
or `rsync` to it, no deploy command (`ssh deploy@... '...'`), not even a
read-only check. The agent writes the commands and the site owner runs them
(site owner, 2026-12-05; the same rule as "Manual mode" in the
production-environment folder's `AGENTS.md`).

- Give one step at a time: what and why, where it runs (the computer or the
  server), the exact commands with a very short description of each, and the
  expected result. Then wait for the output.
- For a bigger command or one that needs root, give `ssh root@NEW_SERVER_IP` as
  its own command, then the commands to run on the server, then `exit`.
- Commands on the computer only (Git, tests, a local server) are fine.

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

### Wait one minute before checking the site

For up to 60 seconds after the deploy, OPcache can serve the old copy of some
PHP files next to the new copy of others. Pages then show CodeIgniter's
"Whoops! We seem to have hit a snag" page. This happens most with a change to
`app/Common.php`, which every request loads first: the new views call a
function that the old `Common.php` does not have yet.

Seen on 2026-12-05 (deploy of the member profiles): `Call to undefined function
gravatar_url()` at 05:23:07 and `member_link()` at 05:23:22, then no error
again. It fixes itself. So wait a minute, then load the pages. If a page still
fails after that, read the log (see "When a page shows Whoops!" below).

### Regenerate the sitemap (when URLs were added or removed)

The deploy does not do it: `public/sitemap.txt` is not in Git, and the user
`deploy` cannot run it. Give the site owner these steps.

1. Log in to the server (on the computer):

   ```bash
   ssh root@NEW_SERVER_IP
   ```

2. On the server, go to the site folder and write the sitemap again from the
   database:

   ```bash
   cd /var/www/legacy-forums
   ```

   ```bash
   php public/index.php sitemap generate
   ```

   Expected: `Sitemap generated for N urls` (7,665 on 2026-12-05, with the
   2,797 member profiles). Then `exit`.

3. The command ran as root, so its files belong to root. Run the deploy again
   (on the computer) to set the owners back (code `root:www-data`, `writable/`
   `www-data`, 750/640):

   ```bash
   ssh deploy@NEW_SERVER_IP 'legacy-forums --deploy'
   ```

   Expected: `same: ... (no new commit on master)`, then `same: owners and
   modes` or `changed: ... owner(s) or mode(s)`, then `200`, `200`, `404`.
   On 2026-12-05 it printed `same: owners and modes`.

4. Check (on the computer, read-only):

   ```bash
   curl -s https://forums.grocerycrud.com/sitemap.txt | grep -c "/user/"
   ```

   Expected: the number of member profiles (2,797 on 2026-12-05). `0` means
   the old sitemap is still there: step 2 has not run yet or failed.

### When a page shows Whoops!

The production error page hides the error. It is in the CodeIgniter log on
the server. Give the site owner these commands (after `ssh root@NEW_SERVER_IP`):

```bash
date -u
```

```bash
grep -A 12 CRITICAL /var/www/legacy-forums/writable/logs/log-$(date +%F).log | tail -n 60
```

```bash
tail -n 30 /var/log/php8.5-fpm-legacy-forums.error.log
```

Compare the times of the errors with `date -u`: errors only in the first
minute after a deploy are the OPcache delay above. A `BadRequestException ...
disallowed characters` is a bad address from a bot, not a bug.

### What the deploy does not do

- **Regenerate `public/sitemap.txt`.** See above.
- **Update `vendor/`.** It is not in Git. If `composer.lock` changed, the deploy
  prints a warning; ask the agent in the production-environment folder.
- **Change the database.** Production reads the full original IPB database
  (`legacy_ipboard_forums`, every `fm_` table, including `fm_members` and
  `fm_groups`), not the light dump in `database/`.
