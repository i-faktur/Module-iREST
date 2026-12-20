# Pilotage of Module-iREST

**This document is the operating guide of this project.** It is written for
an agent, or for a human taking over the work, and must be enough to run the
repository without asking questions. If information is missing, this is the
file to complete. In case of conflict, the Codex governance prevails, and
this is the file to correct.

---

## 1. This repository in five lines

GLPI for Dolibarr (i-REST) is a Dolibarr module by I-Motion SARL, its authors: there
is no upstream to follow. It is the Dolibarr companion of i-REST
(irest:ADR-0007): it shows what i-REST computes (banks of hours) and creates
what i-REST declares (prerequisites, and since 1.2.0 the API user, group and
rights i-REST needs); it holds no business rule. Two modes, chosen in the
setup (`IM_RST_MODE`): **read** (the module calls the API of i-REST with a
key) or **push** (i-REST writes its documents through the API of the module).
Module number 407006, issuer `IM`, code `RST` (local:REF-0001). The code
lives in this repository; its governance corpus lives in the
`irest-dolibarr` space of the Codex hub (mode "corpus in the hub",
irest-dolibarr:REF-0001, J-001).

Golden rule: **every business rule stays in i-REST**; the module only checks
and creates the kinds of elements i-REST declares (extra field, category,
group, user, rights).

## 2. The pillars

| File | Role |
|---|---|
| `README.md` | Public presentation: requirements, versions, installation |
| `ChangeLog.md` | Written memory: what changed, when, why |
| `TODO.md` | What remains to be done, per socle:STD-0005 |
| `PILOTAGE.md` | This document |
| Corpus | `irest-dolibarr` space of the hub, root `projets/irest-dolibarr` (in French) |
| `.claude/CLAUDE.md` | Local agent entry point (not versioned): a pointer to this file and to local:STD-0002, nothing else |

## 3. Where things live

| What | Where |
|---|---|
| Module code | this repository, branch `main` |
| Remote | `git@github.com:i-faktur/Module-iREST.git` (public since 2026-11-21) |
| Releases | tag `v<version>`; `.github/workflows/release.yml` checks the PHP syntax and builds `module_irest-<version>.zip` |
| Install folder in Dolibarr | `htdocs/custom/irest` (folder and class names `irest` / `modIrest` are imposed) |
| Working clone on im-dev | `/volume1/web/Module-iREST` (local development) |
| Test instance | DoliDev (`dolidev.i-motion.syno`, Dolibarr 24.0.4 on 2026-12-16), link `/volume1/web/DoliDev/htdocs/custom/irest -> /volume1/web/Module-iREST` (absolute, not in git); connection 1 of the development i-REST |
| i-REST side | `i-faktur/i-REST` (`/volume1/web/i-REST`), space `irest` of the hub |
| Other companion | `i-faktur/glpi-plugin-irest` (`/volume1/web/glpi-plugin-irest`), space `irest-glpi` of the hub (connected on 2026-12-16) |
| Agent notes (not versioned) | `.claude/notes/`: user documentation changes. The former context is archived as `#Archives/Module-iREST-contexte.2026-12-16.md` |
| Codex hub | `../codex-fondations` (`/volume1/web/codex-fondations` on im-dev) |

Documents of record, by identifier:

| What | Identifier |
|---|---|
| Decision log | `irest-dolibarr:REF-0001` |
| Companion applications of i-REST | `irest:ADR-0007` |
| Quoted services (rights of the manifest) | `irest:SPEC-0013` |
| Naming charter | `local:STD-0001` |
| Dolibarr module registry | `local:REF-0001` |
| Dolibarr external module rules | `local:STD-0003`, `local:STD-0004` |
| Delivery into i-Faktur | `local:FLOW-0001` |
| Requests to the SellYourSaas and i-Faktur environment | `local:STD-0008` |
| General agent rules | `local:STD-0002` |

Cite an identifier, never a path: the identifier is immutable.

Environments running the module:

| Environment | Agent may modify |
|---|---|
| DoliDev (im-dev, development) | on approval |
| SellYourSaas instances (production, I-Motion.cloud) | **never** (local:STD-0002, G7); not delivered yet (not a submodule of `Dolibarr-i-faktur`) |

## 4. The gate

`verifier.json`, at the root of this repository, is run by the hub:

    python ../codex-fondations/outils/verifier.py --racine .

Two required steps (socle:STD-0004, E1, E2 and E5):

- `codex_lint`, the lint of the whole hub corpus: it fails closed without
  the hub, and an error in any space of the hub turns it red;
- `php_syntax`, `php -l` on every PHP file, tracked or new, with the `php`
  of the PATH (`.github/scripts/lint-php.sh`); the release workflow runs
  the same check under PHP 8.1, 8.2, 8.3 and 8.4.

No unit tests, automated end-to-end run nor anti-drift test of
operability yet (E3, E4, E8): debts in `TODO.md` (irest-dolibarr:REF-0001,
J-013). Until then, trials go through the test register
irest-dolibarr:REF-0002.

## 5. Opening a session

Follow socle:FLOW-0003, ENTRY state; this file does not repeat it. In
addition: check the current branch and any uncommitted change left by
another session.

## 6. Closing a session

Follow socle:FLOW-0003, CLOSING and REPORT states: a SESSION document in the
`irest-dolibarr` space of the hub, then commit per section 9.

## 7. What requires human approval

Only the decision-maker signs (socle:ADR-0007). An agent never decides alone:

- the **signature** of any document (DRAFT or REVIEW to VALIDATED);
- any **commit** or **push**, and any **tag** or release
  (local:STD-0002, G8);
- any **change on a server** (section 3), and never in production;
- any **renaming of an exposed identifier** (constant stored in database,
  rights class, table, API route, document key);
- any change of the **contract** with i-REST (API of i-REST read by
  `ImRstClient`, documents written by i-REST in push mode, installation
  manifest): both sides move together;
- a **deletion** outside its working folder (archive instead, in
  `#Archives`);
- a **write to another repository** (i-REST, Dolibarr-i-faktur, the hub);
- a **persistent configuration** or a **hook**, one at a time.

**When in doubt: propose without applying**, and write it in `TODO.md` with
"(decision-maker)".

## 8. Resources shared with the human

| Resource | Lock | Free slots |
|---|---|---|
| DoliDev | none declared | to be declared by the decision-maker |

## 9. Commit delegation

| Repository | Who commits | Who merges | Working branch |
|---|---|---|---|
| this repository | the agent, on explicit approval for each commit | the decision-maker | `main` |
| hub (`irest-dolibarr` space) | the agent, on explicit approval | the decision-maker | `main` |

Git runs on the NAS only, over SSH with the im-dev key, never through `Y:`
nor with an agent-forwarded SSH key (local:STD-0002, G6). Several sessions
may work here: stage file by file, never `git add -A`.

This right does not include deciding the design: a permitted commit
authorises neither an architecture nor an undecided choice.

## 10. This repository and the others

| What is read elsewhere | From whom | What others read here |
|---|---|---|
| Status, banks of hours, prerequisites (`/api/v1/`, read mode) | i-REST | — |
| Installation manifest (`install/manifest.json`, regenerated by `irest:prerequisite:list --scope=install`) | i-REST | — |
| — | — | i-REST writes and reads `irest/documents/{key}` through the Dolibarr REST API (push mode) |
| — | — | i-Context reads `knowledge/screens.json` (local:STD-0003, D15) |
| Dolibarr core objects (third parties, contracts, extra fields, categories, users, groups, rights) | Dolibarr 23 | — |

A server need raised by this code (package, PHP setting, cron) is recorded
in the hub list `REMONTEES.md` when it appears (local:STD-0008).

## 11. Project conventions

- **Language: everything produced in this repository is in English** —
  code, comments, docblocks, hard-coded messages, commit messages,
  `README.md`, `ChangeLog.md`, `PILOTAGE.md`, `TODO.md`, file names
  (irest-dolibarr:REF-0001, J-002; default rule of local:STD-0002, G3).
  Translation values in `langs/en_US`, `langs/fr_FR` and `langs/de_DE` are
  in their own language. The hub corpus stays in French; exchanges with the
  agent stay in French.
- **Languages of the project**: no "Languages:" line, so the default set of
  local:STD-0002, G3 applies, brick by brick; French is the source language.
  The module's translation files (`langs/`) cover that set, without
  hard-coded label (local:STD-0003, D9).
- Targets: Dolibarr 23 and 24 (`need_dolibarr_version` 23; check the 24
  sources before a delivery), PHP 8.1 or later; depends on the modules Third
  parties, Contracts and API REST.
- Naming: module family `I-Motion` (local:STD-0001); own identifiers use the
  **`IM_RST`** prefix: constants `IM_RST_…`, classes `ImRst…`, language
  keys `IM_RST_…`. Imposed names stay: `modIrest`, folder `irest`, table
  `llx_irest_document`, API class `Irest`, `Module407006Name/Desc`.
- Licence: GPL v3 or later (`COPYING`).
- Dolibarr rules: local:STD-0004 and local:STD-0003, applied without being
  asked (local:STD-0002, G9).
- Line endings: LF (`.gitattributes`, `* text=auto eol=lf`).
- User documentation: every user-visible change adds an entry to
  `.claude/notes/documentation-utilisateur.md` (local:STD-0002, G9).
- Test register: activated on 2026-12-16 (local:STD-0010): register
  irest-dolibarr:REF-0002, test data irest-dolibarr:REF-0003; no test plan
  yet. A trial still to do goes to the register and blocks neither a commit
  nor the next step (local:STD-0002, G8).
- Feature sheets: activated on 2026-12-20 (local:STD-0012, F2), on the
  request of the decision-maker ("activate, for all active projects, the
  documentation and the test data", 2026-12-20); sheets
  irest-dolibarr:REF-0004, one per feature of `dolibarr/irest`, user
  documentation irest-dolibarr:REF-0005 (taken over from the site). Every
  user-visible change adds a proposed notice to the sheet of its feature, no
  longer an entry to `.claude/notes/documentation-utilisateur.md`, whose
  open entries were taken over as notices on 2026-12-20 (local:STD-0014,
  RD2; local:STD-0012, F7).

## 12. Known pitfalls

- Synology ACLs: `sed -i`, `perl -i`, `chmod` and the Edit tool of Claude
  Code drop them; edit a copy in the scratchpad, then `cat copy > file`
  (local:STD-0002, G6).
- Never load Dolibarr from the command line as `tu_admin`
  (local:STD-0002, G6): check syntax with `php84 -l` only. Never run
  `bin/console` of i-REST as root.
- After a change of the descriptor (table, right, menu, `icontext` part):
  disable then enable the module in DoliDev.
- Dolibarr records the rights of proposals under the module `propale`, not
  `propal` (commit `b01e27e`).
- Read a push-mode document of DoliDev from i-REST:
  `php84 bin/console irest:dev:dolibarr-probe 1 --raw irest/documents/<key>`.

## 13. The TODO

Rule: socle:STD-0005 — Task tracking.

## 14. Useful links

- Hub: `../codex-fondations`. Skills: `../codex-fondations/.claude/skills/`.
  They are not invocable from this repository: read the `SKILL.md` and follow
  it as a written procedure, or open the agent in the hub.
- Hub tools: `../codex-fondations/outils/`.

## Hub connection

- Space `irest-dolibarr`, root `projets/irest-dolibarr`, corpus in the hub
  (irest-dolibarr:REF-0001, J-001); interview and declaration on
  2026-12-16. Separate from the space `irest` of the application
  (irest:REF-0001, J-003).
- Entry report: hub `TODO.md`, section "Raccordement de Module-iREST"
  (closed).
- Retrospective (socle:FLOW-0008) closed on 2026-12-16
  (irest-dolibarr:REPORT-0001); gate set up on 2026-12-16 (section 4,
  irest-dolibarr:REF-0001, J-013).
