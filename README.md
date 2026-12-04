# Enter maps

Enter maps shows data from [Enter](https://github.com/itk-enter/enter) on maps that other sites can embed in an
`<iframe>`. It also has a builder: a form that makes a map configuration and gives the embed code.

> [!NOTE]
> The project is in the plan stage. The repository has no application code yet.

## Parts

- **The map** (`/embed/{renderer}`). A full-page map with an accessible sidebar. The settings come from the URL or
  from a stored configuration. There are two renderers: Leaflet and Septima Widget.
- **The builder** (`/builder`). A form that makes a map configuration, shows a live preview and gives the embed code.
  It stores the configuration as JSON in MariaDB.
- **The data proxy** (`/data/{dataSet}.geojson`). The map gets its data here, not from Enter directly. The proxy
  reads from Enter, pages through the results and caches them.

This project only reads from Enter. It does not write to Enter or to its broker.

## Tech stack

- Symfony on the [ITK Dev Docker template](https://github.com/itk-dev/devops_itkdev-docker): `phpfpm`, `nginx`,
  `mariadb` and Traefik.
- Doctrine ORM and migrations.
- Twig, Symfony UX Twig Components and Live Components, Stimulus, and AssetMapper. There is no Node build step.
- Leaflet 1.9.x and Septima Widget.
- Adressevælger from Klimadatastyrelsen for address search.

## Development

The project uses the `symfony-8` template from
[itk-dev/devops_itkdev-docker](https://github.com/itk-dev/devops_itkdev-docker). You need Docker and the
`itkdev-docker-compose` script from that repository.

To start the project:

```shell
itkdev-docker-compose traefik:start
docker compose up --detach
docker compose exec phpfpm composer install
docker compose exec phpfpm bin/console doctrine:migrations:migrate --no-interaction
itkdev-docker-compose open
```

The site is at <http://enter-maps.local.itkdev.dk/>.

`docker-compose.override.yml` changes the template for this project. Docker Compose reads it automatically. It removes
Mailpit, because the project does not send e-mail.

### Login

All pages need a login with OpenID Connect, except the front page `/`, and the map and its data: `/embed/`, `/data/` and
`/assets/`. Only a user in the group `Employee` can use the builder. Other users get the page "Ingen adgang". The pages
on `/contributions` need the login of citizens (see below).

`docker-compose.override.yml` includes `docker-compose.oidc.yml`, which runs a mock provider at
<http://idp-employee.enter-maps.local.itkdev.dk/>. Its login page has two users:

- `employee`, in the group `Employee`. This user can use the builder.
- `colleague`, an employee in another group. This user gets "Ingen adgang".

The login uses [itk-dev/openid-connect-bundle](https://github.com/itk-dev/openid-connect-bundle). The bundle runs the
authorization code flow with PKCE, and validates the ID token. `src/Security/EmployeeAuthenticator.php` makes the user
from the claims, and the session keeps the user. The login starts at `/openidconnect/login/employee`.

The first login of an employee makes a `User` in the table `app_user`. A later login finds the same user from the issuer
of the provider and the `sub` claim, which OpenID Connect keeps the same for a person. Each login updates the name, the
e-mail and the roles from the ID token. The browser tests log in as `employee` in
`tests/Browser/global-setup.js`.

### Login of citizens

A citizen logs in with MitID to see the pages on `/contributions`:

- `/contributions`: the list of the contributions of the citizen. The list is empty, because the project does not read
  contributions from Enter yet.
- `/contributions/form`: the page of the form. It shows only a text.

The front page has a link to `/contributions`. The login starts at `/openidconnect/login/citizen`.

The firewall `citizen` in `config/packages/security.yaml` has its own session context. A login of a citizen does not give
access to the builder, and a login of an employee does not give access to `/contributions`.

The login does not make a `User`, and the project does not store data about the citizen. `src/Security/Citizen/` makes a
`Citizen` from the claims `iss`, `sub` and `name`, and ignores all other claims. Only the session keeps the `Citizen`.
Its identifier is a pseudonym: an HMAC-SHA256 of the issuer and `sub`, with the key in `CITIZEN_PSEUDONYM_SECRET`. The
same citizen gets the same pseudonym at each login. On a server, set a long random key in `.env.local`. If the key
changes, each citizen gets a new pseudonym.

Set the provider in `CITIZEN_OIDC_METADATA_URL`, `CITIZEN_OIDC_CLIENT_ID` and `CITIZEN_OIDC_CLIENT_SECRET`. The login
asks for the scopes `openid` and `profile`, in `config/packages/itkdev_openid_connect.yaml`.

`docker-compose.oidc.yml` runs a mock of the MitID provider for this login, at
<http://idp-citizen.enter-maps.local.itkdev.dk/>. Its login page has five citizens: `citizen-anna`, `citizen-bo`,
`citizen-carl`, `citizen-dorte` and `citizen-erik`.

Each citizen has only the claims that the project needs: `sub`, which does not change between logins, and `name`.
`citizen-bo` has no name, because the login of citizens must not need a name.

To run the mock on a test server, add `docker-compose.idp-citizen.server.yml` after `docker-compose.server.yml`. Set
`CITIZEN_IDP_DOMAIN` to a host name that the DNS and the certificate of Traefik cover. Do not use the file on a
production server, because each person can log in as each citizen.

### Data from a local Enter

This project reads data from [Enter](https://github.com/itk-enter/enter). To use a local Enter, start the two projects
on the same Docker host. The `phpfpm` container of this project is on the `frontend` network. The `nginx` container of
Enter is also on that network, as `enter-nginx-1`.

`ENTER_BASE_URI` in `.env` is `http://enter-nginx-1:8080` by default. If Enter uses a different
`COMPOSE_PROJECT_NAME`, set the container name in `.env.local`.

To make sure that the connection works:

```shell
docker compose exec phpfpm curl --silent http://enter-nginx-1:8080/sources.json
docker compose exec phpfpm curl --silent 'http://enter-nginx-1:8080/ngsi-ld/v1/types'
```

If you change `docker-compose.override.yml` while the containers run, run `docker compose up --detach`. Then run
`docker compose restart nginx`, because nginx keeps the old address of `phpfpm`.

### Map configurations

The builder at <http://enter-maps.local.itkdev.dk/builder> lists the maps. On the list, you can:

- Make a new map, or edit a map, in a form with five steps: the settings, the data sets, the layers, the JSON and the
  preview. The JSON step shows the configuration from the form, and the form gets the values of the JSON again.
  "Gem og vis kortet" shows the map from the form, and asks you to confirm the save. For a stored map, the
  question tells that the change shows at once on all sites with the map. Then the builder saves and shows the map.
  The menu of the form links to the embed code of a saved map.
- Show a map.
- Get the embed code of a map: the `<iframe>` tag for the page that shows the map.
- Delete a map, and restore a deleted map.
- Export the configuration of a map as a JSON file, and import a JSON file as a new map. The import checks the JSON
  against the JSON Schema. The file has no id, so an import always makes a new map.

A tick on a data set adds a layer with the defaults of the NGSI-LD type of the data set. The type is `model` in
`/sources.json` of Enter. The defaults are in `config/packages/map_layer_defaults.yaml`, with the same keys as a layer
in the map configuration. To add the defaults of a type, add an entry to the file, and run `task test`. A test
validates each entry against the JSON Schema.

A condition of the fixed filter can be a condition that the user turns on and off. Then the sidebar of the map shows
a checkbox for it, below the layer.

The form does not edit all of a map configuration yet, for example the open filters in `filters` and the report
link. A save keeps these parts as they are.

The command `app:map-config:import` imports map configurations from JSON files, for example the fixtures. It gives
the embed URL of each map. The files in `tests/Fixtures/map-config/` are test data, not real maps.

```shell
task console -- app:map-config:import tests/Fixtures/map-config/*.json
```

To see the stored maps and their embed URLs:

```shell
task console -- app:map-config:list
```

The URLs start with `DEFAULT_URI` from `.env`. The page takes the embed options in the query string, for example
`?lang=en&sidebar=right`.

### Frontend

The frontend uses AssetMapper, Stimulus, Twig components and Tailwind CSS. There is no Node build step. Tailwind
runs as a standalone binary through `symfonycasts/tailwind-bundle`.

To build the CSS, and to build it again on each change:

```shell
task assets:build
task assets:build -- --watch
```

To add a JavaScript or CSS package from npm, give a version:

```shell
task console -- importmap:require leaflet@1.9.4
```

`Taskfile.yml` holds shortcuts for [Task](https://taskfile.dev/). Run `task` to see the list.

To run a Symfony console command:

```shell
task console -- debug:router
```

To check the code before you make a pull request:

```shell
task coding-standards:check
```

To correct the code style:

```shell
task coding-standards:apply
```

There is also a task for each type of file, for example `task coding-standards:php:check`.

To run PHPStan:

```shell
task code-analysis
```

To find code that [Rector](https://getrector.com/) can make better, and to apply the changes:

```shell
task rector:check
task rector:apply
```

`rector.php` holds the rules. Read the changes from `task rector:apply` before you commit them.

To run the tests:

```shell
task test
```

To run the tests with code coverage:

```shell
task test:coverage
```

The task fails if the coverage of `src/` is lower than `COVERAGE_THRESHOLD` in `task/test.yml`. The `Tests`
workflow runs the same task. Put unit tests in `tests/Unit` and integration tests in `tests/Integration`.

The tests use SQLite, not MariaDB, because the `Tests` workflow runs without MariaDB. The schema comes from the
entities, so a test does not run the migrations.

### Browser tests

The browser tests open the embed pages in Chromium with [Playwright](https://playwright.dev/), and check them with
[axe-core](https://github.com/dequelabs/axe-core). To run them:

```shell
task test:browser
```

You need only Docker. The task does these steps:

1. It asks you to continue, because the next step deletes all data in the dev database.
2. It deletes the data, runs the migrations and imports the fixtures in `tests/Fixtures/map-config`.
3. It runs the tests in the `playwright` container against the dev site.

After the tests, the dev database holds only the fixtures. To run the task without the question, give `--yes` to
Task: `task --yes test:browser`.

The tests do not call Enter, Adressevælger or the tiles. `tests/Browser/support.js` gives fixed answers.

To run some of the tests, give Playwright options after `--`:

```shell
task test:browser -- --grep detail
```

If a test fails, look at the report. It has a screenshot and a trace of each failed test. To see it, run this
command and open <http://localhost:9323>:

```shell
task test:browser:report
```

The site does not serve `var/`, so the report is not on the address of the site.

The `Browser tests` workflow runs the same tests, and uploads the report if a test fails.

The GitHub Actions workflows in `.github/workflows/` run the same checks.

## The data proxy

The maps get their data from this project, not from Enter:

```text
GET /data/{dataSet}.geojson
GET /data/{dataSet}.geojson?filter={"op":"=","args":[{"property":"isAccessibleForFree"},true]}
```

- `{dataSet}` is the ID of a data set in Enter's `/sources.json`. An unknown ID gives `404`.
- `filter` is a filter in [CQL2-JSON](https://docs.ogc.org/is/21-065r2/21-065r2.html) that the entities must also
  match. Encode it for the URL. `filter-lang` is optional. If it is given, it must be `cql2-json`.
- The proxy supports `and`, `or`, `=`, `<>`, `<`, `<=`, `>`, `>=`, `in` and `isNull`. A filter that is not valid,
  or that uses other operators, gives `400`. `config/schema/cql2-filter.json` defines the supported part.
  `Cql2FilterParser` validates the filter against it and makes the NGSI-LD query.
- The proxy reads all pages from Enter on each request. It follows the `rel="next"` link of the broker. It has no
  cache.
- If Enter is not available, the proxy returns `503`.

`config/packages/enter.yaml` holds the HTTP client for Enter.

### Why the maps do not call Enter directly

- **Paging.** The broker of Enter returns at most 1000 entities for each request. A Septima layer reads one URL and
  cannot page. The proxy reads all pages and returns one response.
- **NGSI-LD requests.** The broker needs a `Link` header with the context and `Accept: application/geo+json`. A map
  layer cannot send these headers.
- **Stable URLs.** Embed codes stay on other sites for a long time. They contain `/data/{dataSet}.geojson`, which this
  project controls. The filters are in CQL2-JSON, not in the query language of the broker. If Enter changes its
  broker or its query format, we change the proxy, not the embed codes.
- **Credentials.** On staging, Enter is behind basic auth. The proxy keeps the password on the server.
- **Control of the requests.** The proxy accepts only data sets from `/sources.json`. It makes the NGSI-LD query
  from a filter in CQL2-JSON, so a map cannot send a query to the broker. Enter does not need CORS headers for the
  sites that embed a map.
- **Smaller responses.** The proxy removes the `location` and `source` properties, which the broker adds and a map does
  not use.

The proxy has no cache now. Each request to the proxy sends requests to Enter. If the load on Enter or its outages
become a problem, add a cache to the proxy.

## Deployment

[Woodpecker](https://woodpecker-ci.org/) deploys a `release/*` branch to the staging server. The steps are in
`.woodpecker/stg.yml`. Woodpecker gets the server and the login from these secrets: `id`, `secret`, `stg_host`,
`stg_path` and `user`.

On the server, set `ENTER_BASE_URI` in `.env.local` to the address of Enter. On staging, also set
`ENTER_BASIC_AUTH` to `user:password`, because the staging site of Enter is behind basic auth.

The builder at `/builder` can change and delete the maps on all sites, so it needs a login. On the server, set the
values of the OpenID Connect provider in `.env.local`:

- `OIDC_METADATA_URL`: the full address of the discovery document of the provider, as the provider gives it. The
  bundle uses it without a change, so it can have a query string, for example
  `https://login.microsoftonline.com/<tenant>/v2.0/.well-known/openid-configuration?p=<policy>`.
- `OIDC_CLIENT_ID` and `OIDC_CLIENT_SECRET`: the client of the app at the provider. Register
  `https://<server>/openidconnect/callback` as the redirect URI, and `https://<server>/logged-out` as the address after
  a logout.
- `OIDC_GROUPS_CLAIM` and `OIDC_EMPLOYEE_GROUP`: the claim with the groups of the user, and the group that can use the
  builder. The defaults are `groups` and `Employee`.

The provider must use https. Only the development environment allows http, for the mock provider.

`docker-compose.dev-server.override.yml` puts basic auth on all paths, except `/embed/`, `/data/` and `/assets/`. A map
on another site needs these paths without a login. Use the file after `docker-compose.server.yml`. On staging, put it
after `docker-compose.dev.yml`. To check the setup, send these requests:

```shell
curl --head https://<server>/embed/leaflet/<id>   # 200
curl --head https://<server>/builder              # 401
```

The address search sends `ADRESSEVAELGER_TOKEN` from `.env` to Adressevælger. If Klimadatastyrelsen gives the project
its own token, set it in `.env.local`.

The address search gives only addresses in the municipality in `ADRESSEVAELGER_MUNICIPALITY_CODE`. The default is
`0751`, Aarhus. For another municipality, set its code in `.env.local`.

## Related projects

- [itk-enter/enter](https://github.com/itk-enter/enter): the data platform that this project reads from.
- [itk-enter/enter-map-examples](https://github.com/itk-enter/enter-map-examples): the prototypes for the map, published
  at <https://itk-enter.github.io/enter-map-examples/>.

## Contributing

Make a pull request to `develop`. See [CLAUDE.md](CLAUDE.md) for the conventions for branches, commits and the
CHANGELOG.
