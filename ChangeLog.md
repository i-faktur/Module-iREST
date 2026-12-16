# Changelog

All notable changes of iRest for Dolibarr. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- Prerequisites of the surcharges of i-REST (irest:SPEC-0001, "Majorations"; irest:REF-0001, J-120): extra fields of
  type checkbox (its values checked like a list) and link (to a service, parameter given by i-REST) created and
  checked by the page "Preparation"; names of the categories, proposals and orders in the labels of the extra fields.

### Fixed
- A product category declared by i-REST (quoted services, surcharges) is looked for among the product categories: it
  was always reported missing.

## [1.3.0] - 2026-12-16

### Added
- Registration with i-Context, the contextual help companion (local:STD-0003, D15): the module declares the part
  `icontext` and, in `knowledge/screens.json`, that it completes the third parties and the contracts of Dolibarr
  (tab "Banks of hours"). Passive: no check of i-Context. Taken into account after deactivating and reactivating
  the module.
- Tab "Affair" on the proposals, the orders and the invoices (irest:SPEC-0013, version 1.3.0, mode read only): the
  affair of quoted services i-REST keeps for the document, line by line (planned, spent within the package, overrun,
  supplements, overrun billed again), the task "Divers", the totals and the state of the invoice of the affair. With
  the new right "Decide the overruns", the hours of overrun billed again (a number or "all") are saved in i-REST, until
  the invoice of the affair is validated. On a proposal or an order without affair, the GLPI projects of the customer,
  read in i-REST, to attach the document to an existing affair (extra field `irest_glpi_project`). In mode push, the
  tab says it needs the mode read: i-REST writes no document of the affairs. Needs the routes
  `/api/v1/quote-projects` of i-REST. Taken into account after deactivating and reactivating the module (tabs, right).

- Option `--entity=N` of `scripts/irest_install.php`: installs and configures i-REST in another entity than the first
  one, with the module Multicompany (local:STD-0004, R6); the entity is checked and given in the output (key `entity`
  in JSON, first line in text).

### Changed
- The README says that the module *API REST* of Dolibarr is needed in both modes: it is a dependency of the module
  since 1.2.0.
- The README and the class `ImRstClient` state that the whole setup is per entity with the module Multicompany: one
  connection in i-REST per entity.
- The installation manifest (`install/manifest.json`), regenerated from the prerequisite catalog of i-REST, now
  also gives the rights of the quoted services workflow (`quote_projects`): quotes and orders on Dolibarr; projects,
  project tasks and tickets on GLPI.

### Fixed
- The rights of the proposals are given under the module `propale`, the name Dolibarr records them under: the
  setup no longer reports them as "Module disabled".

## [1.2.0] - 2026-11-24

### Added
- Automatic setup, on a Dolibarr not yet configured for i-REST: module API REST, group "i-REST API" with its rights
  and API user `irest`, from a manifest produced by i-REST (`install/manifest.json`). Only the elements created by
  the module are completed; an element of the same name is reported and left alone.
- Tab "Installation" of the setup: state of each element, creation (read and write, or read-only for a trial), API key
  generated on demand and shown once.
- Command `scripts/irest_install.php` for the packages (`--read-only`, `--generate-token`, `--irest-url`,
  `--irest-key`, `--format=json`).

### Changed
- The module now depends on the module API REST.
- The prerequisites of the workflows are created without a click once the setup is saved with a working key.
- Disabling the module disables its API user (nothing is deleted); enabling it again restores that user.

## [1.1.0] - 2026-11-23

First published version.

### Added
- Tab "Banks of hours" of the third parties and contracts, read from the API of i-REST (version 1).
- Right "See the banks of hours computed by i-REST".
- Menu Third parties > Banks of hours: banks of hours of all the customers (current ones only or all, sorted by
  customer or by hours left, few or no hours left highlighted), with the right "See the banks of hours of all the
  customers".
- Setup: address of i-REST, key of its API (encrypted, write-only), time-out, test of the connection.
- Tab "Preparation" of the setup: prerequisites declared by i-REST (extra fields, categories), checked and reported
  back, the missing ones created on demand.
- Mode "push" (version 1.1.0, needed by i-REST for this mode): i-REST writes its data in Dolibarr through the API of
  the module (`irest/documents/{key}`, table `llx_irest_document`) and reads back the report of the prerequisites, so
  that Dolibarr never calls i-REST. Mode chosen in the setup ("read" by default); right "Write the data sent by
  i-REST", for the API user of i-REST only. The tab, the menu and the preparation read the documents in this mode.
