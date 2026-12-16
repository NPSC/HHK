# Upgrade notes

Manual steps for upgrading an existing site. Each section lists what has to be done by hand on the server; anything the site update (patchSQL) does on its own is not listed.

## .env config and public/ web root

Site configuration moved from `conf/site.cfg` to a `.env` file, and everything served to browsers moved into `public/`. Code, config, `vendor/`, `sql/` and `patch/` stay outside the web root.

Do these in order, on each site.

### 1. Create `.env` from `site.cfg`

Copy `.env.example` to `.env` in the site root, next to `public/` (not inside it), and copy the values over from `conf/site.cfg`:

| site.cfg                    | .env                   |
|-----------------------------|------------------------|
| `[site] sitePepper`         | `SITE_PEPPER`          |
| `[db] DBMS`                 | `DBMS`                 |
| `[db] URL`                  | `DB_URL`               |
| `[db] User`                 | `DB_USER`              |
| `[db] Password`             | `DB_PASSWORD`          |
| `[db] Schema`               | `DB_SCHEMA`            |
| `[db] ReadonlyUser`         | `DB_READONLY_USER`     |
| `[db] ReadonlyPassword`     | `DB_READONLY_PASSWORD` |

- Passwords are still stored encrypted. Copy them exactly as they are; don't decrypt them.
- `[site] SSL`, `[backup]` and `[webServices]` aren't used any more and have no `.env` equivalent.
- `DB_SCHEMA` must match the old `Schema` exactly. The session cookie name is built from it, so if it changes, everyone is logged out.
- Make `.env` readable by the web server user **and** by the user the cron jobs run as. Nobody else needs it.
- Without `.env`, every page (and every cron run) stops with "Site configuration file (.env) is missing."

### 2. Move custom files out of `conf/`

Logos and images that pages link to now live in `public/conf/`. Move the site's own files there from the old `conf/` folder: receipt, statement and registration logos, SAML IdP logos, and the `img/` folder used by confirmation form templates, if the site has one.

### 3. Point the web server at `public/`

Change the vhost's document root from the site folder to its `public/` subfolder, and update the matching `<Directory>` block. Apache example:

```apache
DocumentRoot /var/www/<site>/public
<Directory /var/www/<site>/public>
    AllowOverride All
</Directory>
```

Do this for both the `:80` and `:443` vhosts, then reload the web server. URLs don't change (`/house/`, `/admin/`, … stay the same).

Check it: `https://<site>/.env` and `https://<site>/vendor/autoload.php` must return 404, and the login page must load.

### 4. Update the crontab

| Old                     | New                            |
|-------------------------|--------------------------------|
| `admin/ws_cron.php`     | `bin/cron.php`                 |
| `house/GenLedger.php`   | removed, see below             |

The Job Scheduler runner moved out of the web root to `bin/cron.php`, and it only runs from the command line now. Replace the old line with:

```
* * * * * php /var/www/<site>/bin/cron.php
```

Keep the same user and schedule the old line had. It works from any directory; no `cd` needed. Errors go to stderr and the script exits non-zero when the database can't be reached.

If a site ran the scheduler by calling the `admin/ws_cron.php` URL (an outside cron service, with an HHK login) instead of the command line, that no longer works. Set up a command-line cron job on the server instead.

**GL transfer (sites with `useGLCodes` on):** `GenLedger.php` is gone; the transfer is now a Job Scheduler job instead of its own crontab line. Until the job is set up, no GL file is sent.

1. Delete the `GenLedger.php` crontab line. The script no longer exists, so the line only produces "file not found" errors.
2. In the Job Scheduler, add a **General Ledger Transfer** job. Set it to monthly, on or after the fiscal month start day (Site Configuration, `fm_Start_Day`). Set the notification email; it defaults to `NotificationAddress`.
3. Do a dry run first. The log should show the period and the number of journal lines, and nothing is uploaded.

The job only runs if the site has the `bin/cron.php` crontab line above.

### 5. Clean up

Once the site works from `public/`, delete what's left of the old layout in the site root:

- `admin/`, `house/`, `install/`, `api/`, `auth/`, `js/`, `css/`, `images/`, `index.php`, `favicon.svg`, `robots.txt`
- `conf/`, after checking nothing from step 2 is still in it. `site.cfg` holds the database credentials, so delete it rather than leaving it around.

Unzipping a release over a site only adds files, so these won't go away by themselves.

### 6. Remove old payment logs

HHK no longer writes SOAP payment logs. An old `patch/soapLog.xml` may contain card transaction data and the Vantiv merchant password in plain text. In the old layout, `patch/` was inside the web root, so the file may have been downloadable.

Check every site for `patch/soapLog.xml`, including its backups. Do this before upgrading if the upgrade deletes files that aren't in the release (such as `rsync --delete`). If you find one:

1. Block web access to it.
2. Check the web server logs for requests to `/patch/soapLog.xml` (with the site's path in front, if it has one).
3. Follow the payment data process, then securely delete the file and any backup copies.
4. If it may have been downloaded, change the Vantiv merchant password.

### 7. Choose what happens to current logins

**Decide this before updating the code.** Each login session now works only on the site that created it. Sessions from before the upgrade don't record their site, so by default **everyone has to log in again once**. Unsaved work may be lost, so upgrade outside busy hours.

**To keep people logged in,** set a grace period just before updating the site's code. Until it ends, the site accepts an old session if its database details match `.env`, and records the site in it.

1. Get a time two hours from now: `date -d '+2 hours' +%s`
2. Add it to the site's `.env`: `SESSION_GRACE_UNTIL="<number>"`
3. Update the site's code before that time.
4. Remove the line once the time has passed. If it's left in, it has no effect after that time.

- Two hours is enough: HHK logs people out after 45 minutes of inactivity at most, and active sessions are updated on their next request.
- The value must be a Unix timestamp in seconds, no more than 24 hours ahead. If it's missing, invalid, too far ahead or in the past, old sessions aren't accepted.
- `DB_URL` and `DB_SCHEMA` must exactly match the old `site.cfg` values. `localhost` and `127.0.0.1` don't match.
- **Don't use a grace period if you suspect someone has used one site's login on another.** It can't detect a session where that already happened, and once accepted, that session can stay active after the grace period ends.

Whether or not you use a grace period:

- Each site needs its own `DB_URL` and `DB_SCHEMA` combination.
- Changing either value later logs everyone out again.
- Sites that haven't been upgraded don't check sessions, so they can still accept another site's login. If sites share `session.save_path`, upgrade all of them as soon as you can.

### Developers

- Run `composer install` (adds `vlucas/phpdotenv`).
- Local `phpstan.neon` (not in git): change `admin`, `house`, `install` paths to `public/admin` etc.
- `public/debugbar-assets` is a symlink into `vendor/` for the debug bar; it only works with dev dependencies installed and is left out of release zips.

## Third-party JavaScript built with Vite

jQuery, jQuery UI, DataTables, Bootstrap JS, FullCalendar, toastr, moment and the other third-party libraries now come from npm and are built by Vite into one script and one stylesheet in `public/build/`. Pages load them with `VENDOR_JS` and `VENDOR_CSS`.

Release zips already contain `public/build/`, so sites upgraded from a release need nothing extra. Once the site works, delete the old library files that unzipping left behind:

- `public/js/`: `jquery-min.js`, `jquery-ui.min.js`, `datatables3.min.js`, `bootstrap.min.js`, `toastr.min.js`, `toastr.js.map`, `he.js`, `purify.min.js`, `moment.min.js`, `jquery.multiselect.min.js`, `buffer.min.js`, `libphonenumber.min.js`, `fullcalendar6.1.min.js`, `fullcalendar5.11.0.min.js`, `formBuilder/form-builder.min.js`, `formBuilder/form-render.min.js`, `jSignature.min.js`
- `public/css/`: `datatables3.min.css`, `datatables.min.css`, `toastr.css`, `bootstrap-icons.min.css`, and the `fonts/` folder
- `public/house/css/fullcalendar5.11.0.min.css`
- `public/house/js/bootstrap-icons.js` (the icon list for Resource Builder's icon fields now comes from the bootstrap-icons package)
- `public/house/js/jquery.serializejson.js` (Resource Builder's lookup saves are now sent as a JSON request)

A site run from a git checkout, rather than a release, has to build `public/build/` itself, as described under Developers.

### Developers

- Install Node.js 22.12 or newer (release builds use 24), then run `npm ci` and `npm run build` in the project root. Run `npm run build` again after pulling changes to `package.json`, `package-lock.json` or `resources/js/`.
- If `public/build/` hasn't been built, pages load without their libraries, and the PHP error log shows "HHK Vite: 'resources/js/vendor.js' not found".
- To add or upgrade a library, change `package.json` and `resources/js/vendor.js`, then rebuild. The bundle is a classic script, not an ES module, because the pages' inline scripts use its globals (`$`, `DataTable`, `FullCalendar`, ...) as soon as they run.
