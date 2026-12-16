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


## Current development

Open points carried over from `.claude/notes/contexte.md` (archived on
2026-12-16 as `#Archives/Module-iREST-contexte.2026-12-16.md`) and from the
state check of 2026-12-16. Nothing below is done; everything is done on
approval.

- [x] [P1] (decision-maker) Release the three commits made since 1.2.0
      (`f56f526` rights of the quoted services, `b01e27e` rights of the
      proposals under `propale`, `fb1e077` registration with i-Context):
      version number (1.2.1 or 1.3.0), date of the `ChangeLog.md`, tag and
      push. 2026-12-16: the tab "Affair" of the quoted services (lot 5e1 of
      irest:SPEC-0013) sets the version to 1.3.0, its
      `ChangeLog.md` section keeping these entries. Done on 2026-12-16:
      version 1.3.0 released, tag `v1.3.0` ("Publie la version 1.3.0",
      irest-dolibarr:REF-0001, J-014)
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

## Gate debts

Requirements of socle:STD-0004 that apply to a module in service and that
the gate does not run yet; raised as debts by the decision-maker on
2026-12-16 (irest-dolibarr:REF-0001, J-013). Until then, trials go through
the test register irest-dolibarr:REF-0002.

- [ ] [P2] [DETTE] (decision-maker) E3: unit tests of the classes without
      Dolibarr state (API version check and answers of `ImRstClient`,
      states of `ImRstPrerequisites`, rights expected by `ImRstInstaller`
      from `install/manifest.json`), with a step `tests_unitaires` in
      `verifier.json`
- [ ] [P2] [DETTE] (decision-maker) E4: an automated end-to-end run (smoke)
      against DoliDev, with a step `e2e` in `verifier.json`
- [ ] [P2] [DETTE] (decision-maker) E8: anti-drift test of operability:
      every state shown to a user also reachable by the console
      `scripts/irest_install.php` (JSON output) or the Dolibarr log,
      checked by a test

## Questions of the retrospective

Open questions of irest-dolibarr:REPORT-0001 (2026-12-16), each with the
default the decision-maker kept ("Oui, tous"); detail in the draft named.
Q6 is the P2 line on the report not sent, in "Current development" above.

- [ ] [P2] (decision-maker) Q4: fix in the next version the four findings
      of the installation of 1.2.0 on gescom (2026-11-25): cause given by
      Dolibarr lost when the user is not created; rights not given to the
      group in that case; key shown as missing before its wanted manual
      generation (neutral state "To generate"); `generateKey()` without
      effect when `API_IN_TOKEN_TABLE` is on (irest-dolibarr:SPEC-0004);
      default: yes
- [ ] [P2] (decision-maker) Q5: check `install/manifest.json` in the
      release build (`.github/scripts/build-release.sh`), planned from
      1.2.0 (irest-dolibarr:SPEC-0004); default: with the next release
- [ ] [P2] (decision-maker) Q9: accept the list of API versions decided by
      irest:ADR-0007, D7 instead of the strict equality in `ImRstClient`
      (irest-dolibarr:SPEC-0002); default: with the next version
- [x] [P3] (decision-maker) Q7: say in `README.md` that the module "API
      REST" is required in both modes since 1.2.0
      (irest-dolibarr:ADR-0001); default: with the next release. Done with
      the release 1.3.0, on 2026-12-16
- [x] [P3] (decision-maker) Q8: write "23 (24 not checked yet)" in
      `README.md` until Dolibarr 24 is checked, see the line on Dolibarr 24
      above (irest-dolibarr:ADR-0001); default: with the next release.
      Closed on 2026-12-16 without change: DoliDev runs Dolibarr 24.0.4,
      where the trials of 1.3.0 were made; "23 or 24" is kept (decision of
      the decision-maker, "Garder « 23 or 24 »")
- [ ] [P3] (decision-maker) Q12: show an error when the mode could not be
      saved (`admin/setup.php`) (irest-dolibarr:SPEC-0002); default: yes,
      minor fix
- [ ] [P3] (decision-maker) Q10: unit tests or static analysis (PHPStan
      with the DoliDev sources) (irest-dolibarr:ADR-0001); default: not for
      now
- [ ] [P3] (decision-maker) Q11: home widget "Banks of hours running out"
      (irest-dolibarr:SPEC-0001); default: later

## Hub connection

Space `irest-dolibarr`, root `projets/irest-dolibarr`, corpus in the hub
(J-001). Hub: `../codex-fondations`. Entry report: hub `TODO.md`, section
"Raccordement de Module-iREST" (closed when this file was written,
2026-12-16).

- [x] [P1] Run the retrospective (socle:FLOW-0008) on the code, the git
      history (8 commits from 2026-10-31, tags `v1.1.0` and `v1.2.0`), the
      `ChangeLog.md` and `README.md`, the notes in `.claude/notes/` and the
      archived context (`#Archives/Module-iREST-contexte.2026-12-16.md`,
      `#Archives/Module-iREST-CLAUDE.2026-11-22.md`), and the decisions
      recorded on the i-REST side (irest:ADR-0007, irest:REF-0001, i-REST
      notes); it rebuilds the project manifest and the ADR "Technical
      environment", with a coverage matrix. Done on 2026-12-16:
      irest-dolibarr:REPORT-0001 (318 lines, validated by the
      decision-maker), FOUND-0001 and ADR-0001 signed, SPEC-0001 to
      SPEC-0004 in draft; the code is read at `629e813`, version 1.3.0
      (`146eb74`) not covered (Q15)
- [x] [P1] (decision-maker) Audience, real stage of the project
      (socle:FLOW-0006) and central bet: instructed by the retrospective,
      settled by the decision-maker. Done on 2026-12-16: questions Q1 to
      Q3 of irest-dolibarr:REPORT-0001, recorded in
      irest-dolibarr:FOUND-0001
- [x] [P1] (decision-maker) Sign the project manifest and the ADR
      "Technical environment" (socle:FLOW-0007, CORPUS). Done on
      2026-12-16: irest-dolibarr:FOUND-0001 and ADR-0001 in 1.0.0
      (irest-dolibarr:REF-0001, J-012)
- [x] [P1] Gate of the project (socle:FLOW-0007, PORTES): `verifier.json`
      reaching the hub lint, both false-green tests, then green. Done on
      2026-12-16: `codex_lint` and `php_syntax`, tried on a true green and
      three false greens; E3, E4 and E8 raised as debts above; connection
      closed, stage VIVANT (irest-dolibarr:REF-0001, J-013)
- [x] [P2] (decision-maker) Commit `PILOTAGE.md` and `TODO.md` in this
      repository, and the hub side of the declaration — approved on
      2026-12-16 ("Commit et push"), committed with this file; hub side:
      commit 793ee0b
- [x] [P3] (decision-maker) Connect the other companion,
      `glpi-plugin-irest`, in its own space (`irest-glpi` suggested,
      irest-dolibarr:REF-0001, J-001). Done on 2026-12-16 by another
      session: space `irest-glpi` (irest-glpi:REF-0001, J-001)
