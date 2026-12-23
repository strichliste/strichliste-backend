<div align="center">

<img src="public/favicon.svg" alt="" width="96" height="96">

# strichliste

**The digital tally sheet for hackerspaces, clubs and offices.**

[Website](https://www.strichliste.org) ·
[Live demo](https://demo.strichliste.org) ·
[Install](https://www.strichliste.org/install/) ·
[Docs](https://www.strichliste.org/docs/) ·
[FAQ](https://www.strichliste.org/faq/)

</div>

strichliste replaces the paper list by the fridge. Tap your name, tap your drink,
done. It keeps track of everyone's balance.

![A user's page with articles to buy and recent transactions](docs/screenshots/user-buy.png)

- **Quick:** your favorite drinks are one tap away, and a wrong tap can be undone.
- **More than drinks:** send money to others, split a bill, see statistics.
- **Easy to run:** one Docker container, a Raspberry Pi is enough.
- **Open:** connect your own tools with the REST API, MQTT or Prometheus.

## Install

You need [Docker](https://docs.docker.com/engine/install/) with Compose v2.

```
mkdir strichliste && cd strichliste
curl -fLO https://github.com/strichliste/strichliste-backend/releases/latest/download/docker-compose.yml
docker compose up -d
```

Open **http://localhost:8080**, or `http://<server-ip>:8080` from another device.

> [!IMPORTANT]
> strichliste has no passwords, just like a paper list. Keep it inside your own
> network.

The [install guide](https://www.strichliste.org/install/) also covers
[HTTPS](https://www.strichliste.org/install/#https),
[other databases](https://www.strichliste.org/install/#choosing-a-database),
[running without Docker](https://www.strichliste.org/install/#bare-metal-without-docker)
and [upgrading from strichliste 2](https://www.strichliste.org/docs/migrate-from-strichliste2/).

## Update

[Make a backup](https://www.strichliste.org/install/#backup), then:

```
docker compose pull && docker compose up -d
```

The [changelog](CHANGELOG.md) shows what's new.

## Settings

Settings go into a file called `.env` next to your `docker-compose.yml`:

```dotenv
STRICHLISTE_I18N_LANGUAGE=de
STRICHLISTE_ACCOUNT_BOUNDARY_LOWER=-5000
```

Run `docker compose up -d` to apply them. [`example.env`](docker/example.env) has all
settings, ready to edit. The [configuration guide](https://www.strichliste.org/docs/configuration/)
explains them in detail.

> [!NOTE]
> Environment variables are the preferred way to change settings. Your own
> `strichliste.yaml` keeps working for now, but it will be removed in a future version.

### Environment variables

<details>
<summary>Show all variables and their defaults</summary>

**Server** (for `docker-compose.yml`)

| Variable | Default | What it does |
| --- | --- | --- |
| `HTTP_PORT` | `8080` | Port strichliste is reachable at |
| `STRICHLISTE_VERSION` | `3` | Image version, `3` is always the latest 3.x |
| `DATABASE_URL` | `sqlite:////app/var/data.db` | Database: SQLite, MySQL, MariaDB or Postgres, see [`example.env`](docker/example.env) |
| `SERVER_NAME` | `:80` | Public hostname for [built-in HTTPS](https://www.strichliste.org/install/#https) |
| `TRUSTED_PROXIES` |  | `private_ranges` behind a reverse proxy |
| `TRUSTED_HOSTS` |  | Only answer requests for this hostname |
| `APP_SECRET` |  | Created on the first start if empty |
| `MQTT_HOST` |  | Broker that gets [events for bookings and new users](OVERVIEW.md#mqtt-events), empty turns it off |
| `MQTT_PORT` | `1883` | Port of the broker, usually `8883` with TLS |
| `MQTT_TLS` | `false` | Encrypts the connection to the broker |
| `MQTT_USERNAME` |  | Empty if the broker needs no login |
| `MQTT_PASSWORD` |  | Password for the broker |
| `MQTT_BASE_TOPIC` | `strichliste` | First part of every topic |

**App settings.** All amounts are in cents. Put values with spaces in quotes.

| Variable | Default | What it does |
| --- | --- | --- |
| `STRICHLISTE_I18N_LANGUAGE` | `en` | `en`, `de`, `fr` or `es` |
| `STRICHLISTE_I18N_TIMEZONE` | `auto` | For example `Europe/Berlin`. `auto` is the server timezone, UTC in Docker |
| `STRICHLISTE_I18N_DATE_FORMAT` | `YYYY-MM-DD HH:mm:ss` | How dates are shown |
| `STRICHLISTE_I18N_CURRENCY_NAME` | `Euro` | Currency name |
| `STRICHLISTE_I18N_CURRENCY_SYMBOL` | `€` | Shown next to every amount |
| `STRICHLISTE_I18N_CURRENCY_ALPHA3` | `EUR` | Currency code, used for PayPal |
| `STRICHLISTE_ARTICLE_ENABLED` | `true` | Turns articles on or off |
| `STRICHLISTE_ARTICLE_AUTO_OPEN` | `false` | Opens the Buy tab first instead of Cash |
| `STRICHLISTE_ARTICLE_PER_PAGE` | `20` | Articles on the Buy tab before *Show more*, `0` shows all |
| `STRICHLISTE_ARTICLE_FAVORITES` | `3` | Most bought articles on the user page, `0` hides them |
| `STRICHLISTE_ACCOUNT_BOUNDARY_UPPER` | `20000` | Highest balance of a user |
| `STRICHLISTE_ACCOUNT_BOUNDARY_LOWER` | `-20000` | Lowest balance of a user, so how much they can owe |
| `STRICHLISTE_PAYMENT_BOUNDARY_UPPER` | `15000` | Highest amount of one transaction |
| `STRICHLISTE_PAYMENT_BOUNDARY_LOWER` | `-2000` | Largest single deduction |
| `STRICHLISTE_PAYMENT_DEPOSIT_ENABLED` | `true` | Allows deposits |
| `STRICHLISTE_PAYMENT_DEPOSIT_CUSTOM` | `true` | Allows custom deposit amounts |
| `STRICHLISTE_PAYMENT_DEPOSIT_STEPS` | `[50,100,200,500,1000]` | Deposit buttons |
| `STRICHLISTE_PAYMENT_DISPENSE_ENABLED` | `true` | Allows withdrawals |
| `STRICHLISTE_PAYMENT_DISPENSE_CUSTOM` | `true` | Allows custom withdrawal amounts |
| `STRICHLISTE_PAYMENT_DISPENSE_STEPS` | `[50,100,200,500,1000]` | Withdrawal buttons |
| `STRICHLISTE_PAYMENT_TRANSACTIONS_ENABLED` | `true` | Allows sending money to other users |
| `STRICHLISTE_PAYMENT_SPLIT_INVOICE_ENABLED` | `true` | Shows the Split Invoice page |
| `STRICHLISTE_PAYMENT_UNDO_ENABLED` | `true` | Shows the undo button |
| `STRICHLISTE_PAYMENT_UNDO_TIMEOUT` | `5 minute` | How long undo is possible, empty means forever |
| `STRICHLISTE_PAYMENT_UNDO_DELETE` | `false` | `true` deletes undone transactions instead of keeping them in the history |
| `STRICHLISTE_PAYPAL_ENABLED` | `false` | Shows PayPal. Change the recipient first |
| `STRICHLISTE_PAYPAL_SANDBOX` | `true` | PayPal's test system, `false` for real payments |
| `STRICHLISTE_PAYPAL_RECIPIENT` | `foo@bar.de` | PayPal address that gets the money |
| `STRICHLISTE_PAYPAL_FEE` | `0` | Percent the user pays on top |
| `STRICHLISTE_USER_STALE_PERIOD` | `10 day` | Users without a transaction for this long are listed as inactive |
| `STRICHLISTE_COMMON_IDLE_TIMEOUT` | `30000` | Back to the user list after this many milliseconds without input, `0` turns it off |
| `STRICHLISTE_METRICS_PROMETHEUS` | `false` | Serves Prometheus metrics at `/metrics`, without a login |

</details>

## Development

```
git clone https://github.com/strichliste/strichliste-backend.git && cd strichliste-backend
make up
```

Open **https://localhost** and accept the certificate warning. `make help` lists more
commands.

- [Development guide](docs/DEVELOPMENT.md): source builds, running without Docker, tests
- [Project overview](OVERVIEW.md): how the code works
- [REST API](https://www.strichliste.org/docs/api/): also at `/api/doc` on your own instance

<a id="switch-from-a-source-build"></a>
Running a source build and want the ready-made image?
[Switch without losing data](docs/DEVELOPMENT.md#switch-from-a-source-build).

## License

[MIT](LICENSE)
