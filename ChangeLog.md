# Changelog

All notable changes of the module i-REST (formerly "GLPI for Dolibarr (i-REST)"). Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- Postal codes and towns filled from the public registers of i-REST (irest:ADR-0015): on the page "Services", the
  administrator fills the dictionary `llx_c_ziptown`, then has the forms read it (`MAIN_USE_ZIPTOWN_DICTIONNARY`). Only
  missing lines are added; those of the user are never changed, and what was added is kept apart in
  `llx_irest_register_line` so that a line removed or corrected by hand does not come back. A line that leaves the
  register is made inactive. One entity fills it for all of them. A weekly job brings it up to date when the version has
  changed. **Enable the module again** to create the table and the job. Texts in French only for now.
- Service messages by SMS for the modules (irest:ADR-0017): class `ImRstSms` (`class/imrstsms.class.php`) gives the
  preview, the sending, the state and the consumption through the point of exchange. A module declares the service
  `sms` and the administrator assigns it on the page "Services"; nobody has it by default. A message that names a sender
  is refused; the same identifier never makes two SMS; neither the number nor the text is kept or logged. This module is
  no SMS engine (`MAIN_SMS_SENDMODE`). Key `IM_RST_SMS_KEY` in the keyring; the page "Services" shows
  the state, the sender, the consumption of the month and the cap. Needs an i-REST with the SMS; texts in French only for
  now; no real SMS tried yet.
- Page "Services" of the setup (irest:RFC-0006, lot 1): the services of i-REST used by the enabled modules of this
  Dolibarr, their state, last run and last call, in both modes, and a button that asks the administrator of i-REST for
  a service. A module declares its services with `'irest' => array('contract' => 1, 'services' => array(…))` in its
  `module_parts`. In mode push, i-REST writes the document `services` and reads the requests in `service-requests`.
  Needs an i-REST with the services; with an older one the page says so. The console gives the same states with
  `irest_install.php --services`.
- Page "Services" declared to i-Context in `knowledge/screens.json`, so that its help opens in the panel.
- Single point of exchange between the modules of this Dolibarr and i-REST (irest:ADR-0014, step 3):
  - façade `class/imrstexchange.class.php`, loaded with `dol_include_once('/irest/class/imrstexchange.class.php')`:
    `offer($service)` and `call($module, $service, $operation, $body, $options)`. It reads the offer of i-REST in
    contract 2 (`GET /api/v1/services?contract=2`, kept 5 minutes per entity), accepts a call only for a service the
    module declares and is assigned, chooses the key of the connection that serves the service, sends
    `X-Irest-Client` (the module) and `X-Irest-Relay` (this module), and gives the answer back as it is, decoded and as
    raw text (an answer that is not JSON stays readable for the trace of the module). No body is logged, cached or
    stored;
  - sandbox: `X-Irest-Sandbox` set from the state of i-REST, read fresh by `GET /api/v1/sandbox` before an operation
    that writes; after a `sandbox_mismatch` the offer is read again and the error given back, without a new call;
  - keyring (`class/imrstkeyring.class.php`): per entity, the address of i-REST, the key of this Dolibarr
    (`IM_RST_API_KEY`) and the keys of the attached connections (`IM_RST_URSSAF_KEY`, `IM_RST_PRODUCT_SHEETS_KEY`),
    encrypted, never shown; the setup page takes them, in both modes;
  - declarations in contract 2, `'irest' => array('contract' => 2, 'services' => array('immediate_advance' =>
    array('contract' => 1)))`, read with those of contract 1;
  - assignment of each service to the modules that declare it, on the page "Services" (`IM_RST_ASSIGNMENTS`); by
    default, the module the catalogue of i-REST names;
  - import of the settings of iAvance and i-Catalog into the keyring, entity by entity, on the page "Services"
    (`class/imrstimport.class.php`): each key checked by `GET /api/v1/status`, none issued, replaced or removed; the
    import stops for an entity whose addresses of i-REST differ; a sandbox setting that does not match i-REST is
    reported. The result is kept in `IM_RST_IMPORT_RESULT`, without any key.
  - the calls of the point of exchange, and now also those of `ImRstClient` (setup, services, banks of hours,
    affairs), are made with curl directly, not `getURLContent()`, which writes the headers sent (the key of this
    Dolibarr) and the URL with its parameters in the log of Dolibarr. They keep the checks of `getURLContent()`: http
    and https only, no redirection, host name of a metadata server or all in digits refused, address resolved once,
    checked (metadata servers of the clouds) and used for the connection; the link-local range is refused too;
    bounded time-outs; version of TLS, proxy and check of the certificate as set in Dolibarr. A host of i-REST that
    cannot be resolved now gives "unavailable" (it gave "invalid response"). A value `.` or `..` of a parameter of a
    path is refused; nothing that writes is sent while the connection is suspended; with the option
    `sandbox_required` (data of a demonstration), a call is sent only while a simulation session is open, read
    again just before it; a call the kept offer gives in simulation reads the mode fresh too, so that a session
    closed meanwhile gives no simulated answer taken for a real one; `sandboxMode()` reads the mode fresh, for what is
    shown to the user;
  - on the setup page, the actions need the posted form and its token, and a new address of i-REST needs every saved
    key typed again;
  - data set for iDemo (`class/imrstdemo.class.php`, declared in `module_parts['imdemo']`): no object; at the start of
    a demonstration, the connection of this Dolibarr is suspended and the connection of each service whose module
    declares the contract 2 goes to the simulation; a module in contract 1 keeps driving its own; a session already
    open is kept, and only the sessions opened by the demonstration are closed at its end. The connection "product
    sheets" is left as it is: its key has no right on the sandbox, and i-Catalog keeps finding sheets. The start is
    done whole or not at all: without the offer of i-REST it fails and opens nothing, and when one connection fails
    it closes again what it opened. Its gestures carry `X-Irest-Relay`.

### Changed
- Display name of the module: **i-REST** (was "GLPI for Dolibarr (i-REST)"), the same in French, English and German, in
  the list of modules, the setup title and the texts that name it; its description says it is the Dolibarr side of
  i-REST. Technical names are unchanged (folder, class, number 407006, prefix IM_RST, constants, rights).

## [1.4.0] - 2026-12-18

### Added
- Tab "Affair" in mode push (irest:ADR-0011, irest-dolibarr:SPEC-0005): the affair of the document and the GLPI
  projects of the third party are read in the document `affairs-<third party>` that i-REST writes; the decisions on the
  overruns are written in Dolibarr, in the document `affair-decisions-<third party>` (last decision of each line of each
  open affair, user and date), in one transaction, and i-REST reads it at its next push or billing run. Until then the
  tab says the decision is saved and taken into account within 5 minutes; a refusal of i-REST (invoice validated, line
  or hours not valid) is shown with its message. An affair is dropped from the document as soon as i-REST shows it
  billed. Needs i-REST with the documents of the affairs; with an older i-REST the tab says the data are not written.

### Removed
- Message "The affairs of quoted services are shown in mode read only" (`IM_RST_ErrorReadModeOnly`).

### Changed
- Name shown to the users: *GLPI for Dolibarr (i-REST)*, formerly *iRest for Dolibarr*, and a description that says
  the module shows the hours and affairs of the GLPI tickets computed by i-REST, with no direct connection to GLPI
  (decision of 2026-12-18, irest-dolibarr:REF-0001). The technical names do not change: folder `irest`, class
  `modIrest`, constants `IM_RST_*`, table, API routes and archive `module_irest-X.Y.Z.zip`.

### Fixed
- Page "Preparation": the extra fields of the products declared by i-REST for the catalogue of the website
  (`irest_exclusive_group`, `irest_min_users`, irest:SPEC-0012 1.1.1) were shown as "… of IM_RST_Element_product":
  the name of the products is now translated in French, English and German.

## [1.3.2] - 2026-12-17

### Added
- Gate: tests run with the PHPUnit of i-REST (`phpunit.xml.dist`, `dev/tests`): unit tests of the classes without
  database (E3), anti-drift test of operability between the screens, the console and the log (E8), and a smoke run of
  the pages and the API deployed in DoliDev (E4, not blocking). Not in the release archive.
- `README.md`: rights of the module, online help with i-Context, troubleshooting (states of the installation, mode not
  saved, errors in the log, exit codes of the install script).

### Fixed
- Page "Preparation": after the click on "Create the ticked elements", the button is turned off and says the creation
  is running; a second click no longer sends the form again, whose answer could hide what the first one created.

## [1.3.1] - 2026-12-16

### Added
- Prerequisites of the surcharges of i-REST (irest:SPEC-0001, "Majorations"; irest:REF-0001, J-120): extra fields of
  type checkbox (its values checked like a list) and link (to a service, parameter given by i-REST) created and
  checked by the page "Preparation"; names of the categories, proposals and orders in the labels of the extra fields.
- `scripts/irest_install.php` also gives the mode of the entity and the date of the last data written by i-REST
  (`mode`, `last_push`), and every failure of i-REST shown to a user is written to the Dolibarr log, so that the state
  of an entity is read without a browser (socle:STD-0004, E8).
- Release: the form of `install/manifest.json` is checked before the archive is built
  (`.github/scripts/check-manifest.php`).
- Gate: static analysis by PHPStan, level 6, against the sources of DoliDev (`phpstan.neon.dist`).

### Changed
- The module accepts a list of versions of the API of i-REST (`SUPPORTED_API_VERSIONS`, today 1) instead of one
  version, so that a version of the module can accept the next one before i-REST switches (irest:ADR-0007, D7).
- Tab "Installation": before its first generation, the key of the API user is shown "To generate" with a neutral badge,
  not "Missing"; the install script no longer counts it as missing.

### Fixed
- A product category declared by i-REST (quoted services, surcharges) is looked for among the product categories: it
  was always reported missing.
- "Generate the key" had no effect when the Dolibarr option `API_IN_TOKEN_TABLE` is on: the key is now also written
  to `llx_oauth_token`, where Dolibarr reads it then, and the previous keys of the API user in the entity are removed.
- When Dolibarr refuses to create the API user or the group, its reason is shown and written to the log.
- The rights are given to the group even when the API user could not be created.
- A mode that could not be saved is reported, instead of a silent reload with the previous mode.
- The activation reports a failure to create the tables of the module (`_load_tables()` answers 0, not a negative
  number).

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
