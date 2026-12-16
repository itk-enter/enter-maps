# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

* [PR-41](https://github.com/itk-enter/enter-maps/pull/41)
  Changed the conditions of a filter to take the type, the operators and the codes from the data model of Enter
* [PR-40](https://github.com/itk-enter/enter-maps/pull/40)
  Changed the coding standards to require global functions without a leading backslash
* [PR-39](https://github.com/itk-enter/enter-maps/pull/39)
  Changed the builder to take the labels, formats and code texts of the fields from the data model of Enter
* [PR-38](https://github.com/itk-enter/enter-maps/pull/38)
  Added `ModelCatalog`, which gives the fields of a data set from the model metadata of Enter, with Danish texts
* [PR-37](https://github.com/itk-enter/enter-maps/pull/37)
  Added a link to the front page on the pages after the logout
* [PR-36](https://github.com/itk-enter/enter-maps/pull/36)
  Added a login of citizens with MitID in front of `/contributions`, and a link to it on the front page
* [PR-35](https://github.com/itk-enter/enter-maps/pull/35)
  Added a mock of MitID with five test citizens, for development and a test server
* [PR-34](https://github.com/itk-enter/enter-maps/pull/34)
  Added a login with OpenID Connect to the builder, and a `User` for each person. `/`, `/embed/` and `/data/` stay open
* [PR-29](https://github.com/itk-enter/enter-maps/pull/29)
  Numbered the steps of the map form, and moved the embed code from the steps to a button
* [PR-33](https://github.com/itk-enter/enter-maps/pull/33)
  Added an import and an export of the JSON of a map to the list of maps in the builder
* [PR-31](https://github.com/itk-enter/enter-maps/pull/31)
  Added a JSON step to the map form, before the preview
* [PR-30](https://github.com/itk-enter/enter-maps/pull/30)
  Added a question over the map before the builder saves it
* [PR-28](https://github.com/itk-enter/enter-maps/pull/28)
  Deleted the old Symfony cache before `composer install` in the staging deploy
* [PR-22](https://github.com/itk-enter/enter-maps/pull/22)
  Added basic auth on the server for all paths, except `/embed/`, `/data/` and `/assets/`
* [PR-25](https://github.com/itk-enter/enter-maps/pull/25)
  Added a front page at `/` with a card for the builder
* [PR-24](https://github.com/itk-enter/enter-maps/pull/24)
  Added a height field to the embed code page in the builder
* [PR-21](https://github.com/itk-enter/enter-maps/pull/21)
  Improved how the map loads tiles and moves to a selected place
* [PR-23](https://github.com/itk-enter/enter-maps/pull/23)
  Removed the value `off` of the embed option `sidebar`
* [PR-24](https://github.com/itk-enter/enter-maps/pull/24)
  Added a height field to the embed code page in the builder
* [PR-20](https://github.com/itk-enter/enter-maps/pull/20)
  Added the map form in the builder in four steps, with a fixed filter for each layer
* [PR-15](https://github.com/itk-enter/enter-maps/pull/15)
  Added the MIT license
* [PR-19](https://github.com/itk-enter/enter-maps/pull/19)
  Added the list of maps in the builder at `/builder`, with the embed code, delete and restore
* [PR-18](https://github.com/itk-enter/enter-maps/pull/18)
  Added browser tests with Playwright and axe-core, and the `task test:browser` command
* [PR-17](https://github.com/itk-enter/enter-maps/pull/17)
  Added the embed page for Leaflet at `/embed/leaflet/{id}`, with Tailwind, Stimulus and Twig components
* [PR-16](https://github.com/itk-enter/enter-maps/pull/16)
  Added the `MapConfiguration` entity and the `app:map-config:import` command
* [PR-13](https://github.com/itk-enter/enter-maps/pull/13)
  Added icons for the layers of a map: a list of icons, an SVG from the editor and a default pin
* [PR-12](https://github.com/itk-enter/enter-maps/pull/12)
  Added `LeafletConverter`, which makes the settings of the Leaflet map from the map configuration
* [PR-11](https://github.com/itk-enter/enter-maps/pull/11)
  Added the JSON Schema of the map configuration and `MapConfigParser`
* [PR-7](https://github.com/itk-enter/enter-maps/pull/7)
  Added the data proxy for Enter at `/data/{dataSet}.geojson`
* [PR-8](https://github.com/itk-enter/enter-maps/pull/8)
  Added Doctrine with MariaDB
* [PR-6](https://github.com/itk-enter/enter-maps/pull/6)
  Added Rector with `task rector:check` and `task rector:apply`
* [PR-5](https://github.com/itk-enter/enter-maps/pull/5)
  Added PHPUnit with a code coverage gate and `task test:coverage`
* [PR-3](https://github.com/itk-enter/enter-maps/pull/3)
  Added PHPStan, the Woodpecker deploy to staging and the PR template
* [PR-2](https://github.com/itk-enter/enter-maps/pull/2)
  Added the Symfony 8.1 skeleton and the ITK Dev `symfony-8` Docker template, with a connection to a local Enter
* [PR-1](https://github.com/itk-enter/enter-maps/pull/1)
  Added the project README, CHANGELOG and CLAUDE.md, and removed plan.md from Git

[Unreleased]: https://github.com/itk-enter/enter-maps
