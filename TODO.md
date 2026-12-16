# TODO — iRest for Dolibarr

**Nothing is deleted: tick it, with the date and the proof.** Each open line
carries a priority right after the box: `- [ ] [P1] …`.

- **P0**: risk of loss or security issue, or immediate blocker;
- **P1**: decision or work that unblocks others;
- **P2**: debt, quality, tooling;
- **P3**: watch, comfort, ideas.

A line waiting for the decision-maker also carries "(decision-maker)".

Guide: `PILOTAGE.md`. Light decisions: `irest-dolibarr:REF-0001` (hub).

---

## Priority order

No open P0.

- P1 — Retrospective (socle:FLOW-0008), then gate (socle:FLOW-0007, PORTES)
- P1 — Release the three commits made since 1.2.0

## Current development

Open points carried over from `.claude/notes/contexte.md` (archived on
2026-12-16 as `#Archives/Module-iREST-contexte.2026-12-16.md`) and from the
state check of 2026-12-16. Nothing below is done; everything is done on
approval.

- [ ] [P1] (decision-maker) Release the three commits made since 1.2.0
      (`f56f526` rights of the quoted services, `b01e27e` rights of the
      proposals under `propale`, `fb1e077` registration with i-Context):
      version number (1.2.1 or 1.3.0), date of the `ChangeLog.md`, tag and
      push. 2026-12-16: the tab "Affair" of the quoted services (lot 5e1 of
      irest:SPEC-0013) sets the version to 1.3.0, its
      `ChangeLog.md` section keeping these entries
- [ ] [P2] Cause of the first opening of "Preparation" in push mode that
      wrote no report to i-REST (2026-11-22, not found: the Dolibarr log
      was not readable from the container); the page now reports a report
      not sent
- [ ] [P2] (decision-maker) Affairs of quoted services in push mode: the
      tab "Affair" works in read mode only (decision of 2026-12-16);
      showing them in push mode needs i-REST to write a document per
      affair, and the decisions on the overruns a way back to i-REST
- [ ] [P2] (decision-maker) Multicompany compliance (local:STD-0004, R6),
      review of 2026-12-16 in `.claude/notes/2026-12-16-bilan-multisociete.md`:
      mostly compliant, the `IM_RST_*` settings are per entity. E1 (option
      `--entity=N` of `scripts/irest_install.php`) and E3 (`README.md`,
      docblock of `ImRstClient`) done in `1b65dbe`. Tested on DoliDev
      (Dolibarr 24.0.4, two entities) on 2026-12-16: settings per entity,
      mode push per entity, API user created in entity 2 (test register
      irest-dolibarr:REF-0002, R-011 to R-014). Left: run the install script
      with `--entity` (R-013, as the user of the site); E2, API user in
      `MULTICOMPANY_TRANSVERSE_MODE` (R-014), not tested yet.
- [ ] [P2] Check the module against the Dolibarr 24 sources before a
      delivery (`need_dolibarr_version` 23, targets 23 and 24)
- [ ] [P2] (decision-maker) Submodule of `Dolibarr-i-faktur` (SellYourSaas
      instances): to decide when the package is made (local:FLOW-0001)
- [ ] [P3] Report the entries of `.claude/notes/documentation-utilisateur.md`
      into the user documentation, on the decision-maker's request
      (local:STD-0002, G9)

## Hub connection

Space `irest-dolibarr`, root `projets/irest-dolibarr`, corpus in the hub
(J-001). Hub: `../codex-fondations`. Entry report: hub `TODO.md`, section
"Raccordement de Module-iREST" (closed when this file was written,
2026-12-16).

- [ ] [P1] Run the retrospective (socle:FLOW-0008) on the code, the git
      history (8 commits from 2026-10-31, tags `v1.1.0` and `v1.2.0`), the
      `ChangeLog.md` and `README.md`, the notes in `.claude/notes/` and the
      archived context (`#Archives/Module-iREST-contexte.2026-12-16.md`,
      `#Archives/Module-iREST-CLAUDE.2026-11-22.md`), and the decisions
      recorded on the i-REST side (irest:ADR-0007, irest:REF-0001, i-REST
      notes); it rebuilds the project manifest and the ADR "Technical
      environment", with a coverage matrix
- [ ] [P1] (decision-maker) Audience, real stage of the project
      (socle:FLOW-0006) and central bet: instructed by the retrospective,
      settled by the decision-maker
- [ ] [P1] (decision-maker) Sign the project manifest and the ADR
      "Technical environment" (socle:FLOW-0007, CORPUS)
- [ ] [P1] Gate of the project (socle:FLOW-0007, PORTES): `verifier.json`
      reaching the hub lint, both false-green tests, then green
- [x] [P2] (decision-maker) Commit `PILOTAGE.md` and `TODO.md` in this
      repository, and the hub side of the declaration — approved on
      2026-12-16 ("Commit et push"), committed with this file; hub side:
      commit 793ee0b
- [ ] [P3] (decision-maker) Connect the other companion,
      `glpi-plugin-irest`, in its own space (`irest-glpi` suggested,
      irest-dolibarr:REF-0001, J-001)
