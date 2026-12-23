# Changelog

What changed for people who use or run strichliste, newest first. Routine dependency updates are left out.

## Unreleased

- Settings are environment variables only, `config/strichliste.yaml` is no longer shipped. Your own file at that path keeps working for now, it is turned into variables.
- If a setting is in your `strichliste.yaml` and in an environment variable, the variable now wins. Before, the file won. Check your `.env` for leftovers before you update.
- Settings missing in your `strichliste.yaml` now get their normal default. If you removed a `boundary` to have no limit, set it to `false` or use a very high number.
- `STRICHLISTE_PAYPAL_FEE` accepts decimals, for example `2.5`.
- Building from source: if you edited `config/strichliste.yaml`, make a copy before `git pull` and put it back afterwards.

## [3.4.1](https://github.com/strichliste/strichliste-backend/releases/tag/v3.4.1) (2026-12-23)

- You can use your own booking sound. With Docker, mount it over `/app/public/ka-ching.wav`, see the example in `docker-compose.yml`. Without Docker, replace `public/ka-ching.wav`.

## [3.4.0](https://github.com/strichliste/strichliste-backend/releases/tag/v3.4.0) (2026-12-23)

- strichliste can send bookings and new users to an MQTT broker. Set `MQTT_HOST` to turn it on, see [MQTT events](OVERVIEW.md#mqtt-events).

## [3.3.0](https://github.com/strichliste/strichliste-backend/releases/tag/v3.3.0) (2026-12-23)

- `GET /api/settings` is gone. The old frontend needed it, the current one doesn't. If your uptime monitor checks it, use `/api/tag` instead.
- `STRICHLISTE_I18N_CURRENCY_NAME` is gone too, strichliste never showed it. You can delete it from your `.env`.

## [3.2.2](https://github.com/strichliste/strichliste-backend/releases/tag/v3.2.2) (2026-12-23)

- "This is me" now works on every device, not only on phones. The button moved to *Edit user*, and the star is shown next to your name.

## [3.2.1](https://github.com/strichliste/strichliste-backend/releases/tag/v3.2.1) (2026-12-23)

- New on phones: tap the star below your name to say "This is me". strichliste then opens your page first on that phone and doesn't jump back to the user list. Done and the logo still open the list.

## [3.2.0](https://github.com/strichliste/strichliste-backend/releases/tag/v3.2.0) (2026-12-23)

- strichliste now speaks French and Spanish. Set `STRICHLISTE_I18N_LANGUAGE` to `fr` or `es`.
- Phones can scan barcodes with the camera: tap the barcode icon next to Done to buy, or the one next to *New barcode* to add a barcode to an article. It needs HTTPS, without it the icon is not shown.
- Environment variables are now the preferred way to change settings. Your own `strichliste.yaml` keeps working for now, but it will be removed in a future version.
- The README is much shorter and links to the guides on strichliste.org. Building from source is explained in [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md).
- The README and `example.env` list every environment variable with its default.

## [3.1.4](https://github.com/strichliste/strichliste-backend/releases/tag/v3.1.4) (2026-12-22)

- On phones, the user name is as large as the titles on other pages.

## [3.1.3](https://github.com/strichliste/strichliste-backend/releases/tag/v3.1.3) (2026-12-22)

- Search engines are told not to list strichliste or follow its links (`noindex, nofollow`).

## [3.1.2](https://github.com/strichliste/strichliste-backend/releases/tag/v3.1.2) (2026-12-22)

- The Buy tab shows the articles you buy most often first, then the ones everyone buys most often, then the rest by name.

## [3.1.1](https://github.com/strichliste/strichliste-backend/releases/tag/v3.1.1) (2026-12-22)

- Prometheus metrics moved from `/metrics/prometheus` to `/metrics`, the Prometheus default. If you already scrape them, remove `metrics_path` from your `prometheus.yml`.
- The metrics page is now called Statistics and lives at `/statistics`. While Prometheus is off, `/metrics` still leads there. The JSON API did not change.

## [3.1.0](https://github.com/strichliste/strichliste-backend/releases/tag/v3.1.0) (2026-12-22)

- Titles and content start at the same position on every page.
- Every setting can be set with an environment variable, for example `STRICHLISTE_I18N_LANGUAGE=de`. With Docker, put them in `.env`. Your own `strichliste.yaml` keeps working.
- New Prometheus endpoint at `/metrics/prometheus` with users, balances, bookings and purchases per article. It is off by default, turn it on with `metrics.prometheus: true`.

## [3.0.4](https://github.com/strichliste/strichliste-backend/releases/tag/v3.0.4) (2026-12-22)

- The user page shows your three most bought articles as buttons. One tap buys. Change the number with `article.favorites`, or set it to `0` to hide them.
- The Buy tab shows the 20 most bought articles, with a "Show more" button for the rest. The search still finds all of them. Change the number with `article.perPage`, or set it to `0` to show everything.
- Pages are wider on large screens, and the transactions no longer jump sideways when you switch tabs on the user page.
- Remove the "Ready to scan" label. Scanning works as before.
- On phones, the purchase message with Undo is now at the bottom of the screen.

## [3.0.3](https://github.com/strichliste/strichliste-backend/releases/tag/v3.0.3) (2026-12-22)

- The footer shows the installed version.

## [3.0.2](https://github.com/strichliste/strichliste-backend/releases/tag/v3.0.2) (2026-12-22)

- Much easier Docker install: download one `docker-compose.yml` and run `docker compose up -d`. No checkout, no build.
- Docker images are also built for arm64 (Raspberry Pi). The `3` tag is always the latest 3.x.
- The container creates its own `APP_SECRET` if you don't set one.
- Fix the Docker container not starting after an update from 2.x (`Class "App\Command\ImportCommand" not found`).
- All pages now have the same width.

## [3.0.1](https://github.com/strichliste/strichliste-backend/releases/tag/v3.0.1) (2026-12-22)

**Check your scripts**

- `app:user:status <user> true` now activates the user, as documented. It did the opposite before.
- `app:user:cleanup` now handles negative limits correctly: `--maxBalance=-100` matches accounts at -1.00 or below.

**Fixed**

- The home page works without the `user.stalePeriod` setting.
- Buying, sending and custom amounts are really blocked in the UI when turned off, not just hidden.
- API: no more errors when searching by barcode and tag together, using a negative limit or offset, or undoing with `payment.undo.delete` on.
- MySQL: overlapping bookings stay safe after a lost database connection.

## [3.0.0](https://github.com/strichliste/strichliste-backend/releases/tag/v3.0.0) (2026-12-22)

**Before you update**

- The import commands for strichliste 1 and LDAP are gone. ([#153](https://github.com/strichliste/strichliste-backend/pull/153))
- API: changing the price of a purchased article keeps its ID. Only renaming it creates a new article. ([0578f64](https://github.com/strichliste/strichliste-backend/commit/0578f64))
- Pressing Enter in the custom amount field no longer books anything. Tap **+** or **−** instead. ([f5a4310](https://github.com/strichliste/strichliste-backend/commit/f5a4310))

**New**

- Cleaner, more consistent UI on desktop and phone. The buy tab shows the most bought articles first. ([#154](https://github.com/strichliste/strichliste-backend/pull/154))
- Times can be shown in your own timezone with `i18n.timezone`. ([492711c](https://github.com/strichliste/strichliste-backend/commit/492711c))
- The UI now uses the `i18n.dateFormat` setting. ([#154](https://github.com/strichliste/strichliste-backend/pull/154))
- After a booking, you see a receipt with an Undo button. You can buy several articles in a row without leaving the page. ([f5a4310](https://github.com/strichliste/strichliste-backend/commit/f5a4310))
- Find users by typing part of their name in the header, including inactive ones. ([f5a4310](https://github.com/strichliste/strichliste-backend/commit/f5a4310))
- Split invoice shows everyone's exact share before you submit. ([f5a4310](https://github.com/strichliste/strichliste-backend/commit/f5a4310))

**Fixed**

- Clearer wording when splitting an invoice, and history links open the right article. ([d8f46f7](https://github.com/strichliste/strichliste-backend/commit/d8f46f7))
- Error messages name the limit you hit, and a failed transfer keeps what you typed. ([f5a4310](https://github.com/strichliste/strichliste-backend/commit/f5a4310))
- Renaming an old version of an article no longer crashes. ([0578f64](https://github.com/strichliste/strichliste-backend/commit/0578f64))

## [2.3.0](https://github.com/strichliste/strichliste-backend/releases/tag/v2.3.0) (2026-12-21)

- Update to Symfony 8.2.2. ([#151](https://github.com/strichliste/strichliste-backend/pull/151))

## [2.2.0](https://github.com/strichliste/strichliste-backend/releases/tag/v2.2.0) (2026-12-16)

- Ready-made Docker images are published for every release. ([#128](https://github.com/strichliste/strichliste-backend/pull/128))
- The home page shows 30 users per page. ([#135](https://github.com/strichliste/strichliste-backend/pull/135))
- Deposit and withdraw stay visible when transfers are turned off. ([300aa91](https://github.com/strichliste/strichliste-backend/commit/300aa91))
- Fix hard-to-read input text in dark mode. ([#133](https://github.com/strichliste/strichliste-backend/pull/133))
- Fix the plus button showing twice or covering the footer. ([#134](https://github.com/strichliste/strichliste-backend/pull/134), [#132](https://github.com/strichliste/strichliste-backend/pull/132))
- Add a dev container for contributors. ([#130](https://github.com/strichliste/strichliste-backend/pull/130))

## [2.1.2](https://github.com/strichliste/strichliste-backend/releases/tag/v2.1.2) (2026-07-28)

- Fix the Docker quick start failing on a fresh clone. ([32a3201](https://github.com/strichliste/strichliste-backend/commit/32a3201))

## [2.1.1](https://github.com/strichliste/strichliste-backend/releases/tag/v2.1.1) (2026-07-21)

- **New built-in web UI.** The separate React frontend is no longer needed. ([#114](https://github.com/strichliste/strichliste-backend/pull/114))
- Simpler setup. ([#117](https://github.com/strichliste/strichliste-backend/pull/117))
- Searchable user pickers. ([#118](https://github.com/strichliste/strichliste-backend/pull/118))
- Interactive API docs at `/api/doc`. ([#119](https://github.com/strichliste/strichliste-backend/pull/119))
- Update to Symfony 8.1. ([#120](https://github.com/strichliste/strichliste-backend/pull/120))

## [2.1.0](https://github.com/strichliste/strichliste-backend/releases/tag/v2.1.0) (2026-05-27)

- Articles can have several barcodes and tags. ([#95](https://github.com/strichliste/strichliste-backend/pull/95))
- Safer handling of simultaneous bookings, and undo works on Postgres. ([#100](https://github.com/strichliste/strichliste-backend/pull/100))
- The database is now set up through migrations. ([#105](https://github.com/strichliste/strichliste-backend/pull/105))
- Fix the `user:cleanup` command. ([#104](https://github.com/strichliste/strichliste-backend/pull/104))

## [2.0.1](https://github.com/strichliste/strichliste-backend/releases/tag/v2.0.1) (2026-04-16)

- Fix a wrong setting name in the config docs. ([#99](https://github.com/strichliste/strichliste-backend/pull/99))

## [2.0.0](https://github.com/strichliste/strichliste-backend/releases/tag/v2.0.0) (2026-04-15)

- Update to Symfony 7 and Doctrine 3. PHP 8.1 and older no longer work. ([#90](https://github.com/strichliste/strichliste-backend/pull/90))
- Fix transactions being reverted twice. ([#86](https://github.com/strichliste/strichliste-backend/pull/86))
- Fix errors with empty comments and a wrong HTTP error code. ([#89](https://github.com/strichliste/strichliste-backend/pull/89), [#85](https://github.com/strichliste/strichliste-backend/pull/85))

## 1.8 (2022 to 2023)

- **1.8.2:** Add an `.htaccess` for simple web hosting. ([ce45a35](https://github.com/strichliste/strichliste-backend/commit/ce45a35))
- **1.8.1:** Fix the transaction route not accepting a username. ([fabe6d2](https://github.com/strichliste/strichliste-backend/commit/fabe6d2))
- **1.8.0:** Support PHP 8.0 and 8.1, and drop older versions. ([e7115d2](https://github.com/strichliste/strichliste-backend/commit/e7115d2), [54f526c](https://github.com/strichliste/strichliste-backend/commit/54f526c))

## [1.7.0](https://github.com/strichliste/strichliste-backend/releases/tag/v1.7.0) (2019-08-12)

- Split invoice can be turned off. ([33419cf](https://github.com/strichliste/strichliste-backend/commit/33419cf))
- More metrics, including article statistics. ([20fc30f](https://github.com/strichliste/strichliste-backend/commit/20fc30f), [ad6beb5](https://github.com/strichliste/strichliste-backend/commit/ad6beb5))
- Filter articles by active or inactive. ([7f764fd](https://github.com/strichliste/strichliste-backend/commit/7f764fd))
- Metrics work on more databases. ([6371bec](https://github.com/strichliste/strichliste-backend/commit/6371bec))

## 1.6 (2019)

- **1.6.1:** Fix the idle timeout setting. ([6331095](https://github.com/strichliste/strichliste-backend/commit/6331095))
- **1.6.0:** Settings moved to their own config file, and input length is checked. ([519e117](https://github.com/strichliste/strichliste-backend/commit/519e117), [8be310b](https://github.com/strichliste/strichliste-backend/commit/8be310b))

## 1.4 (2019)

- **1.4.1:** Change the default `.env` file. ([ae726c2](https://github.com/strichliste/strichliste-backend/commit/ae726c2))
- **1.4.0:** The frontend is no longer bundled. ([bd1a6a0](https://github.com/strichliste/strichliste-backend/commit/bd1a6a0))

## 1.3 (2019)

- **1.3.0:** Add PayPal settings. ([064ff87](https://github.com/strichliste/strichliste-backend/commit/064ff87))

## 1.2 (2019)

- **1.2.3:** Add search for users and articles, and an LDAP import. ([cb22f81](https://github.com/strichliste/strichliste-backend/commit/cb22f81), [5026e09](https://github.com/strichliste/strichliste-backend/commit/5026e09))
- **1.2.0:** Unused articles are edited directly instead of copied. ([0564f11](https://github.com/strichliste/strichliste-backend/commit/0564f11))
- **1.2.0:** Fix disabling users and reject empty names. ([1a53745](https://github.com/strichliste/strichliste-backend/commit/1a53745), [9701334](https://github.com/strichliste/strichliste-backend/commit/9701334))

## 1.1 (2019)

- **1.1.7:** Document the import command. ([7999561](https://github.com/strichliste/strichliste-backend/commit/7999561))
- **1.1.5:** Account and transaction limits can be turned off. ([f8f5195](https://github.com/strichliste/strichliste-backend/commit/f8f5195))
- **1.1.2:** Sort users naturally by name. ([a4f2c36](https://github.com/strichliste/strichliste-backend/commit/a4f2c36))
- **1.1.1:** Rework undo. ([e2cf78d](https://github.com/strichliste/strichliste-backend/commit/e2cf78d))

## 1.0 (2018 to 2019)

- **1.0.2:** Add metrics per user. ([0cdf509](https://github.com/strichliste/strichliste-backend/commit/0cdf509))
- **1.0.0:** First stable release.

For 0.x and small releases not listed here, see [all releases](https://github.com/strichliste/strichliste-backend/releases).
