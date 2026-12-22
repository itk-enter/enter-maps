# CLAUDE.md

Instructions for Claude Code and other AI agents in this repository. The audience is the agent. For
documentation for people, see [README.md](README.md).

If an instruction here conflicts with the user's global `~/.claude/CLAUDE.md`, this file wins.

## Project overview

Enter maps shows data from [Enter](https://github.com/itk-enter/enter) on maps that other sites embed in an
`<iframe>`.

The design, the phases and the open questions are in `plan.md` in the project root. The file is not in Git, so
it is possible that it does not exist. If it exists, read it before you start a task.

The project has four parts:

- **The map**, `/embed/{renderer}`. The settings come from the URL (`c`) or from a stored configuration (`{id}`). The
  renderers are `leaflet` and `septima`.
- **The builder**, `/builder`. A Live Component form that stores a `MapConfiguration` and gives the embed code.
  `MapFormMapper` keeps the parts of `config` that the form does not edit. If you add a field to the form, add its key
  to the known keys of the mapper.
- **The data proxy**, `/data/{dataSet}.geojson`. It reads from Enter, pages through the results and returns GeoJSON.
- **The contributions**, `/contributions`. Pages for a citizen who logs in with MitID. The firewall `citizen` has its
  own context. The project does not store citizens. Use the pseudonym of `Citizen`, never the `sub` claim.

Rules that apply to all parts:

- This project only reads from Enter. Do not write to Enter or to its broker.
- The browser never calls Enter. All data goes through the data proxy.
- The proxy accepts only data sets that are in Enter's `/sources.json`.
- Filters to the proxy are in CQL2-JSON. Do not send NGSI-LD queries from the map or put them in `config`.
- Credentials for Enter stay on the server. Read them from environment variables, for example `ENTER_BASIC_AUTH`.
- `config` is the source of the map. The converters make `map_json.leaflet` and `map_json.septima` from it on each
  save. Do not edit `map_json` by hand.
- Validate `config` against the JSON Schema in `config/schema/`. Do not remove support for an old schema version,
  because embed codes stay on other sites for a long time.
- Field definitions in `config` are data, not code. Do not put JavaScript functions into `config`.
- The map must have zero axe-core violations on both renderers. The browser tests check this.

## Tech stack

- Symfony on the ITK Dev Docker template for Symfony: `phpfpm`, `nginx`, `mariadb` and Traefik.
- Doctrine ORM and migrations, with MariaDB.
- Twig, `symfony/ux-twig-component`, `symfony/ux-live-component` and Stimulus.
- AssetMapper with `importmap.php`. Do not add a Node build step.
- Tailwind CSS v4 through `symfonycasts/tailwind-bundle`, with a pinned binary. See "Frontend".
- Symfony Form and Validator for the builder.
- `itk-dev/openid-connect-bundle` for the login of the builder with OpenID Connect.
- `symfony/http-client` with a scoped client for Enter, and Symfony Cache for the data proxy.
- Leaflet 1.9.x from the importmap.
- Septima Widget as an ES module from its CDN, with a pinned version. This is the only CDN.
- Adressevælger from Klimadatastyrelsen for address search. `proj4` from the importmap changes its positions to WGS84.
- PHPUnit for unit tests. Playwright and axe-core for browser tests, in `tests/Browser/`.

## Project structure

The structure now:

```text
assets/controllers/                Stimulus controllers for the map and the builder. See its README.
assets/lib/                        JavaScript modules without Stimulus: fields, Adressevælger and the map flight
assets/styles/                     app.css, the design tokens, the base styles and changes to Leaflet
config/packages/enter.yaml         The HTTP client for Enter
config/packages/map_layer_defaults.yaml The defaults of a new layer in the builder, for each NGSI-LD type
config/schema/map-config.v1.json   JSON Schema for config, version 1
migrations/                        Doctrine migrations for MariaDB
src/Builder/                       Import, export, embed code, the data sets, the layer defaults, the open filters and the preview store
src/Builder/Form/                  The data of the map form, and MapFormMapper between the form and config
src/Command/                       Console commands, for example app:map-config:import
src/Controller/CitizenLoginController.php The callback of the login of citizens, its logout and its logged-out page
src/Controller/ContributionController.php /contributions: the list of the contributions and the page of the form
src/Controller/BuilderController.php /builder: the list of the maps, the embed code, import, export, delete and restore
src/Controller/DataController.php  GET /data/{dataSet}.geojson
src/Controller/EmbedController.php GET /embed/leaflet/{id}
src/Controller/HomeController.php  GET /: the front page, with a card for each part of the site
src/Controller/LoginController.php The callback of the login, /logout and /logged-out
src/Embed/                         The embed options from the query string, and LeafletPage renders the page
src/Enter/                         EnterClient reads from Enter. DataProxy validates the request.
src/Entity/MapConfiguration.php    The stored configuration, on itk-dev/entity-bundle
src/Entity/User.php                A user of the builder, made on the first login with OpenID Connect
src/Form/                          The Symfony form types of the map form
src/MapConfig/                     MapConfigParser, the config value objects and MapConfigurationFactory
src/Model/                         The fields of the data models: ModelFieldsFactory reads the metadata of Enter, ModelCatalog gives it for a data set
src/Renderer/                      The converter of each renderer, the base maps and the icons
src/Security/                      The login on itk-dev/openid-connect-bundle: the authenticator, the user and the pages of a denied access
src/Security/Citizen/              The login of citizens: Citizen, its pseudonym, the authenticator and the user provider
src/Twig/Components/MapEditor.php  The Live Component of the map form
tests/Unit/                        Unit tests
tests/Integration/                 Tests that boot the kernel or send requests
tests/Support/FakeEnter.php        A fake Enter for tests, on MockHttpClient. It gives the metadata in tests/Fixtures/models/v1
tests/Support/Database.php         Makes an empty SQLite database for a test
tests/Support/OidcTestLogin.php    Logs a test client in as an employee or a citizen
tests/Browser/                     Playwright and axe-core tests of the pages, with stubs for services
templates/builder/                 The pages of the builder
templates/contributions/           The pages of a citizen on /contributions
templates/components/              Twig components: Layout, Map, Search, Form, Icon, Heading, Card and Table
templates/embed/                   The embed page and the page for a map that is not available
templates/home/                    The front page
templates/form/theme.html.twig     The form theme: the classes of the design tokens on the Symfony forms
translations/                      The texts of the pages, in Danish and English. models.*.yaml has the texts of the fields of the data models
```

The structure that the plan adds later:

```text
src/Controller/                    /embed/septima
```

Update this section when the structure changes.

In tests, do not send requests to a real Enter. Use `FakeEnter`.

The test environment uses SQLite, because CI runs the tests without MariaDB. A test that uses the database calls
`Database::reset()` first. The schema comes from the entities, so write a migration for MariaDB for each change.

## Frontend

The rules come from `itk-dev/aibibliotek`.

### Tools and CDNs

- Get JavaScript and CSS packages from npm, with a pinned `version` in `importmap.php`. Add them with
  `bin/console importmap:require`. The site serves them from its own domain.
- Do not load scripts, styles or fonts from a CDN. The only exception is the Septima Widget.
- After a change to a template or a CSS file, run `task assets:build`. The tests need the built CSS.

### Twig components

- Before you write raw HTML for a common shape, look in `templates/components/`. Use `<twig:…>`.
- If a call site needs more, add a prop, a variant or `{{ attributes }}` to the component.
- Before a PR, search the diff for raw `<button`, `<h1` to `<h6`, `<label`, `<input` and `role="alert"`. Each
  must be a `<twig:…>` call, or have a comment that tells why it stays raw.
- Text that people read goes through `|trans`, in `translations/messages.da.yaml` and `messages.en.yaml`.

### Stimulus

- The HTML from the server is the source. A controller adds behaviour.
- Markup that a controller adds comes from a `<template>` that a Twig component renders. The controller fills it
  with `textContent`. Do not use `innerHTML` with data.
- The `map` controller holds the state. The other controllers send events to it and get calls through outlets.

### CSS and Tailwind

- Write utility classes in the Twig component. There is no CSS file for each component.
- A variant is a map of complete class names. Do not make a class name from parts, for example `'bg-' ~ colour`.
- Components use only the tokens in `assets/styles/theme.css`. No hex values in a component.
- A value from `config`, for example the colour of a layer, is a CSS variable: `style="--layer-colour: …"` and
  `bg-(--layer-colour)`.
- Use `@apply` only for markup that we do not make, for example Leaflet, in `assets/styles/vendor/`.
- The CSS of Leaflet is not in a cascade layer, so the changes to it in `assets/styles/vendor/leaflet.css` are not
  in a layer either.
- JSON from `map_json` must keep `{}` as an object. Give Stimulus the `stdClass` objects. A PHP array that is empty
  becomes `[]`.

## Coding standards

The ITK Dev templates supply the coding standards and the Taskfile tasks. PHPStan runs at level 6 without a baseline.
Do not add a baseline file. Correct the error.

Before you make a pull request, run `task coding-standards:check`, `task code-analysis`, `task rector:check`,
`task test:coverage` and `task test:browser`. Commit the changes from `task rector:apply` separately, for example
"Applied Rector".

The test coverage of `src/` must not be lower than `COVERAGE_THRESHOLD` in `task/test.yml`. Do not write the value
in other files. Write a test for each new class in `src/`. Put unit tests in `tests/Unit` and integration tests in
`tests/Integration`.

### Language: ASD-STE100

All English text that people read is in ASD-STE100 Simplified Technical English. This applies to:

- Docblocks and comments in PHP, Twig and JavaScript.
- Markdown files: `README.md`, `docs/`, ADRs and this file.
- `CHANGELOG.md` entries, commit messages and PR descriptions.
- Console output and log messages.

The rules that apply most often:

- Write sentences of 20 words or fewer for instructions, and 25 words or fewer for descriptions.
- Write one instruction in each sentence. Use the imperative: "Run the import." Put a condition first: "If the
  broker is not available, start Scorpio."
- Write one topic in each paragraph, with 6 sentences or fewer.
- Use the active voice: "The merge deletes the stale entities", not "The stale entities are deleted".
- Use the simple tenses: present, past and future.
- Use each word with one meaning only. Use the same term for the same thing each time: "data set", "source",
  "merge", "merged entity".
- Do not use words that end in "-ing" as verbs or nouns. "To merge the records", not "merging the records".
- Use "the", "a" and "an". Do not leave them out to make text shorter.
- Do not use noun clusters of more than three words. Use "of" or write the text again.
- Use a vertical list for steps or for three or more items.

Code identifiers, technical names and quoted text are not changed. Examples are class names, routes, NGSI-LD terms
and the Danish titles of data sets. If you are not sure that a word is approved, use the most simple word with one
meaning.

Apply the rules to the text that you write or change. Do not write old text again in an unrelated change.

## Coding practices

These are conventions in addition to the linter rules in "Coding standards".

### Use symfony.com/doc for Symfony features

Before you add or change a feature on a Symfony component, read the applicable chapter on
<https://symfony.com/doc>. Examples are console commands, event listeners, HTTP clients and Twig. Use the approach
that the documentation shows.

If the documentation shows more than one approach, use the one that this codebase uses. This codebase uses
attributes and autowiring: `#[AsCommand]`, `#[AsEventListener]`, `#[Autowire]`, `#[When('dev')]` and scoped HTTP
clients. If nothing similar exists, use the most recent approach in the documentation.

If a change uses a Symfony approach for the first time, give the documentation URL in the PR description.

### Controllers stay thin

A controller receives a request, calls a service and returns a response. Put logic in a service class. A controller
class has a one-line docblock or none.

### Docblocks explain the code

A docblock tells what the code does and how to use it. If the reason is necessary to understand the code, write the
reason in plain words in the docblock.

Do not refer to project history in code. Do not write:

- ADR numbers (`ADR 004`, `see docs/adr/...`).
- Issue, ticket or PR numbers.
- Follow-up work, milestones or sprints.

Put this context in the PR description, the commit message or the CHANGELOG.

You can write a `@todo` for a known defect that the code does not fix yet. The `@todo` tells what to correct, without
an issue number. Do not write a `@todo` for a new feature or an idea. Do not remove a `@todo` while the defect exists.

You can write an example in the docblock of a class. Do not write an example in the docblock of a method or a
function, or in a comment in the code.

A class or method that other code extends needs more than `@param` lines.

- When the code calls the method.
- What each parameter holds.
- What the method must return.

Put a small, concrete example of the method in the docblock of its class.

Give `@param` and `@return` when they tell more than the signature, for example an array shape or a `list<…>`.

## Branching and PRs

- The base branch is **`develop`**. Make a PR to `develop` in `itk-enter/enter-maps`.
- Branch name: **`feature/<ticket>-<short-slug>`**, for example `feature/8395-developer-map`. If there is no ticket,
  use `feature/<short-slug>`.
- Open a new PR as a draft.
- A PR branch holds only its own commits. In a stack of PRs, make each branch from its parent PR branch only. Do not
  merge a branch that combines many PRs into a PR branch. If you do, that PR brings the other PRs into `develop`
  without review.
- The CI workflows in `.github/workflows/` come from
  [`itk-dev/devops_itkdev-docker`](https://github.com/itk-dev/devops_itkdev-docker). Do not edit them here. Make a PR
  upstream.
- Before a merge, all CI checks must pass. One check makes sure that `CHANGELOG.md` changed.

### PR description

Use the sections in `.github/PULL_REQUEST_TEMPLATE.md`: "Link to ticket", "Description", "Screenshot of the result"
and "Checklist". Keep the order of the sections. Write in ASD-STE100.

- A reviewer must understand the description in 30 seconds.
- Each bullet is one or two lines. If a bullet needs more, make two bullets.
- Give only the primary files of the change. The diff shows all the files.
- In the checklist, tick only the items that are true. If a test fails, give its name and tell if it also fails on
  `develop`.

## Commits

Write the subject in the past tense, with a capital letter and no prefix. This repository does not use Conventional
Commits.

```text
Added the conflation fetch step
Grouped the conflation classes into Data, Spatial, Pipeline and Io
Applied coding standards
```

- Keep the subject shorter than 70 characters.
- Use the body to tell why. Write the body in ASD-STE100.
- Make a separate commit for a coding-standards run, for example "Applied coding standards".

## CHANGELOG

`CHANGELOG.md` follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). There is no release yet. All entries
go under `## [Unreleased]`.

Each PR adds one entry at the top of `[Unreleased]`. The entry starts with a link to the PR, so add it after the PR
has a number:

```markdown
* [PR-82](https://github.com/itk-enter/enter/pull/82)
  Listed the merged data sets on /sources, in sources.json and on the map
```

### Entry style

An entry tells **what** changed. It does not tell why, how or which files.

- Start with a verb in the past tense: "Added", "Changed", "Fixed", "Removed".
- Write one or two lines. Three lines is the maximum. If an entry needs more, split the PR or cut the entry.
- Do not give the reason, the alternatives or the mechanism. Put them in the PR description or the commit body.
- Name one or two identifiers at most: a command, a class, a route or an environment variable. Do not give a list
  of files.
- Write one entry for each PR. Do not put an unrelated change into the entry.
- If a later PR in the same release reverts or replaces a change, edit or delete the old entry.
- Write in ASD-STE100.

Good:

```markdown
* [PR-83](https://github.com/itk-enter/enter/pull/83)
  Grouped the conflation classes into Data, Spatial, Pipeline and Io
```

Bad, with the reason, the mechanism and a file list in the entry:

```markdown
* [PR-83](https://github.com/itk-enter/enter/pull/83)
  The conflation classes were grouped into folders, because src/Conflation had become too large to read.
  Record, Cluster and StatedValue were moved to Data, and the tests were moved to match.
```
