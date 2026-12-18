# GLPI for Dolibarr (i-REST)

Dolibarr module of I-Motion (number 407006, prefix `IM_RST`), companion of the **i-REST** application (billing of
GLPI tickets in Dolibarr, creation of the GLPI entities and users of the Dolibarr customers). It computes nothing: it
shows what i-REST computes and creates what i-REST declares, in one of two modes chosen in its setup:

- **Read** (by default): the module reads the API of i-REST, server to server, with a key issued by i-REST.
- **Push**: i-REST writes its data in Dolibarr through the API of the module (`irest/documents/{key}`, table
  `llx_irest_document`) and reads back the state of the prerequisites; Dolibarr never calls i-REST.

- **Tab "Banks of hours"** of the third parties and contracts: banks of hours of the customer (bought, carried over,
  used, left, end of period, scope) and the tasks taken from them, as computed by i-REST from the contracts. Shown to
  the users with the right *See the banks of hours computed by i-REST*.
- **Menu Third parties > Banks of hours**: one row by bank of hours of every customer, current banks only or all,
  sorted by customer or by hours left, few or no hours left highlighted; the name of a customer opens its tab. Shown
  to the internal users with the right *See the banks of hours of all the customers*.
- **Tab "Affair"** of the proposals, orders and invoices: the affair of quoted services that i-REST keeps for the
  document, line by line (planned, spent within the package, overrun, supplements, overrun billed again), with the
  state of its invoice. With the right *Decide the overruns*, the hours of overrun to bill again are saved until the
  invoice of the affair is validated: in i-REST in mode read; in mode push, in Dolibarr (document
  `affair-decisions-<third party>`), which i-REST reads at its next push, within 5 minutes, or at its next billing run,
  the tab saying so until then. A proposal or an order without affair can be attached to a GLPI project of the
  customer (amendment).
- **Preparation** (setup of the module): what the workflows of i-REST need in this Dolibarr (extra fields of the
  third parties and contract lines, category of the third parties to sync), with its state; the missing elements are
  created with the rights of the administrator signed in, nothing that exists is changed. While they are created,
  the button *Create the ticked elements* is greyed out and reads *Creating the elements…*: a second click sends
  nothing. The state is sent back to i-REST, which refuses to turn on a workflow while a required element is
  missing.

## Requirements

- Dolibarr 23 or 24 (modules Third parties and Contracts), PHP 8.1 or later.
- Mode read: i-REST reachable from the Dolibarr server (server to server: the browsers of the users never call
  i-REST).
- Module *API REST* of Dolibarr, in both modes: a dependency of the module since 1.2.0, enabled with it.
- Mode push: the mode push chosen in i-REST on its Dolibarr connection.

## Versions

Releases: <https://github.com/i-faktur/Module-iREST/releases> (archive `module_irest-X.Y.Z.zip` and its SHA-256). The
version follows SemVer, independently of the one of i-REST: i-REST tells which version it needs, on the screen
*Companion application* of the connection and in its online help (minimum version by mode, recommended version and its
download), and refuses an older one (calls answered `426` in mode read, nothing but its state written in mode push).

| GLPI for Dolibarr (i-REST) | i-REST | Modes |
| --- | --- | --- |
| 1.1.0 | 1.0.0 or later | read, push |
| 1.2.0 | 1.0.0 or later | read, push, setup at the installation (manifest exported by i-REST) |
| 1.3.0 | with the routes `/api/v1/quote-projects` | as 1.2.0; tab "Affair" of the quoted services in read only; option `--entity` of the install script |
| 1.3.1 | as 1.3.0 (API version 1) | as 1.3.0; prerequisites of the surcharges; key generated also with `API_IN_TOKEN_TABLE` |
| 1.4.0 | with the documents `affairs-<third party>` (irest:ADR-0011) | as 1.3.1; tab "Affair" also in mode push |

Version 1.0.0 was never released. i-REST 1.0.0-rc.1 and 1.0.0-rc.2 have no API for the companion applications.

## Installation

1. Download `module_irest-X.Y.Z.zip` (link on the screen *Companion application* of i-REST, or the releases), then
   *Home > Setup > Modules/Applications*, tab *Deploy/install external app/module*: send the archive. Or extract it
   in `htdocs/custom`, which receives the directory `irest` (the name must stay `irest`). To update, disable the
   module, deploy the new archive, then enable the module again.
2. *Home > Setup > Modules*: enable *GLPI for Dolibarr (i-REST)*. On a Dolibarr not yet configured for i-REST, this creates the
   module API REST, the group *i-REST API* with its rights and the API user `irest`; tab *Installation*: check their
   state and generate the API key, shown once, to copy into the i-REST connection. From the command line, as the user
   of the site: `php htdocs/custom/irest/scripts/irest_install.php --generate-token --format=json` (option
   `--entity=N` for another entity than the first one, with the module Multicompany). Its output also gives the mode
   of the entity and the date of the last data written by i-REST (`mode`, `last_push`). With the Dolibarr option
   `API_IN_TOKEN_TABLE`, the key is written where Dolibarr then reads it (table `llx_oauth_token`).
3. Mode read: in i-REST, screen of the Dolibarr connection, *Companion application*: issue a key; then setup of the
   module: address of i-REST, key, then *Test the connection to i-REST*.
   Mode push: in i-REST, same screen, choose the mode push; give the API user of i-REST the right *Write the data
   sent by i-REST*; setup of the module: mode push, then *Check the data written by i-REST*.
4. *Preparation* tab: create the missing elements.
5. Users who may see the banks of hours: right *See the banks of hours computed by i-REST* (tabs) and *See the
   banks of hours of all the customers* (menu).

The key is stored encrypted (`dolEncrypt()`, constant `IM_RST_API_KEY`); errors of the calls to i-REST go to the
Dolibarr log, never the key.

With the module Multicompany, everything is set per entity: address of i-REST, key, mode and time-out (constants
`IM_RST_API_URL`, `IM_RST_API_KEY`, `IM_RST_MODE`, `IM_RST_TIMEOUT`), group *i-REST API* and API user, documents
written by i-REST. Each entity is thus its own connection in i-REST: install and configure the module in each entity
that uses i-REST. In mode push, i-REST writes into the entity of its API user (header `DOLAPIENTITY` recommended).

## Rights

| Right | Give it to |
| --- | --- |
| *See the banks of hours computed by i-REST* | the users who see the tab "Banks of hours" of the third parties and contracts |
| *See the banks of hours of all the customers* | the internal users who use the menu *Third parties > Banks of hours* |
| *Write the data sent by i-REST* | the API user of i-REST only, in mode push |
| *Decide the overruns of the affairs of quoted services* | the users who set, in the tab "Affair", the hours of overrun billed again |

The group *i-REST API* created at the installation receives the rights that the workflows of i-REST need, including
those of the quoted services (proposals and orders in Dolibarr; projects, tasks and tickets in GLPI).

## Online help

With the module i-Context, the module registers its help: the help panel offers it next to the help of the third
parties and of the contracts, for the tab "Banks of hours". After an update, disable then enable the module so that
i-Context takes it into account.

## Troubleshooting

- **Tab *Installation***: each element is *Present*, *Missing*, *Already exists, not managed* (an element of the same
  name that the module did not create: left as it is), *Module turned off*, or *To generate* for the API key. *To
  generate* is the normal state before the first generation of the key, not a fault. When Dolibarr refuses to create
  the API user or the group, its reason is shown; the group still receives its rights. With the Dolibarr option
  `API_IN_TOKEN_TABLE`, *Generate the key* replaces the previous keys of the API user in the entity.
- **Setup, mode**: when the mode cannot be saved, the page says so and the previous mode stays in force.
- **Errors of i-REST**: an error shown on a screen of the module is also written to the Dolibarr log, with the mode
  of the entity; the key never is.
- **Command line** (`scripts/irest_install.php`, as the user of the site): exit code 0 when everything is in place
  (the key may still be to generate), 1 when something is missing, 2 when waiting for i-REST (no address given), 3
  when i-REST cannot be reached. The output gives the states, the entity, its mode (`mode`) and the date of the last
  data written by i-REST (`last_push`, `null` if none).

## Development

The module has no Composer dependency. The gate (`verifier.json`) runs the PHPStan installed in the repository of
i-REST, next to this one: `php ../i-REST/vendor/bin/phpstan analyse` analyses the module against the sources of the
Dolibarr in `../DoliDev` (`phpstan.neon.dist`; copy it to `phpstan.neon` to read another Dolibarr). It also runs the
tests with the PHPUnit of i-REST (`phpunit.xml.dist`, `dev/tests`), one suite per step:

- `unit`: the classes of the module without database nor network, loaded with the functions of the Dolibarr in
  `../DoliDev` (variable `IM_RST_TEST_DOLIBARR` for another one); translations in the three languages.
- `operability`: every state shown to a user is also given by the console or written to the Dolibarr log.
- `e2e` (not blocking): the pages and the API of the module deployed in DoliDev answer (variable `IM_RST_E2E_URL` for
  another test Dolibarr, never a production one). With `IM_RST_E2E_KEY_FILE`, path of a file outside the repository
  holding the API key of a user allowed to write the documents of i-REST, a document is also written, read and deleted.

Run one with `php ../i-REST/vendor/bin/phpunit --testsuite unit`. None of these files is in the release archive.

## License

GPL-3.0-or-later, see `COPYING`. Copyright (C) 2026 I-Motion SARL.
