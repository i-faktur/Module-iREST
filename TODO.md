# TODO — GLPI for Dolibarr (i-REST)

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

- [x] [P1] SMS of the modules through the point of exchange (irest:ADR-0017)
      and their state on the page "Services" — done 2026-12-30, branch
      `feature/sms-service`, unit tests without network
- [x] [P1] Postal codes and towns filled from the public registers of i-REST
      (irest:ADR-0015, point 11) — done 2026-12-30, branch
      `feature/public-registers`, unit tests on tables in memory
- [ ] [P1] Trials on DoliDev: page "Services" with the SMS, call of a module
      with the simulation (test register irest-dolibarr:REF-0002)
- [ ] [P2] Translate the texts written in French only (translation session):
      `LanguagesTest` stays red until then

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
- [x] [P1] (decision-maker) Release 1.3.1 (irest-dolibarr:REF-0001, J-015):
      code done on 2026-12-16 (Q4, Q5, Q9, Q10, Q12, part of E8, with the
      surcharge prerequisites of `95d03c1`); left: version number and date
      of the `ChangeLog.md`, tag and push; then tell the session of i-REST,
      which recommends the companion version. Trials: test register R-034
      to R-041. Done on 2026-12-16: version 1.3.1 released, tag `v1.3.1`
      ("Publie la 1.3.1", irest-dolibarr:REF-0001, J-016)
- [x] [P2] Cause of the first opening of "Preparation" in push mode that
      wrote no report to i-REST (2026-11-22, not found: the Dolibarr log
      was not readable from the container); the page now reports a report
      not sent. Log of DoliDev read on 2026-12-17 (test register R-033,
      to be confirmed): the first opening, at 01:11:47, did write the
      report, 24 minutes after i-REST sent the prerequisites; no report
      before that time only means the page had not been opened yet
- [ ] [P2] (decision-maker) Affairs of quoted services in push mode: the
      tab "Affair" works in read mode only (decision of 2026-12-16);
      showing them in push mode needs i-REST to write a document per
      affair, and the decisions on the overruns a way back to i-REST.
      Decided on 2026-12-16: wait for a need, no customer in push mode
      uses the quoted services yet (J-015)
  - Decision-maker's answer (2026-12-18, hub dashboard): yes, go ahead
  - Next step, 2026-12-18: this changes the contract with i-REST on both sides
    (documents written in push mode, and for GLPI for Dolibarr a way back for
    the decisions on the overruns), so it needs a design first: an RFC in the
    irest space, proposed to the decision-maker before any code
  - Done 2026-12-18: irest:RFC-0004 and irest:ADR-0011 signed,
    irest-dolibarr:SPEC-0005 signed; i-REST writes the documents (`424cdf9`);
    this module reads them and writes `affair-decisions-<third party>`
    (`class/imrstaffairs.class.php`, unit tests), released in 1.4.0 on
    2026-12-18 on the decision-maker's order. Remaining: trials R-044 to R-048 of irest-dolibarr:REF-0002 in
    DoliDev, mark the push part of SPEC-0005 done (decision-maker)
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
  - Decision-maker's answer (2026-12-18, hub dashboard): yes, go ahead
  - State on 2026-12-18: R-013 and R-014 are in the test plan (ENT-03,
    ENT-04). R-013 is run by the decision-maker on im-dev, as the user of the
    site: `sudo -u http php84 custom/irest/scripts/irest_install.php
    --entity=2 --format=json` from `/volume1/web/DoliDev/htdocs`. R-014 needs
    DoliDev in the transverse mode of Multicompany, a setting shared with the
    other sessions that test on DoliDev: to run in a slot given by the
    decision-maker
- [x] [P2] Check the module against the Dolibarr 24 sources before a
      delivery (`need_dolibarr_version` 23, targets 23 and 24). Done on
      2026-12-16: the step `phpstan` of the gate analyses the module
      against the sources of DoliDev (Dolibarr 24.0.4), 0 error at level 6
      with 1.3.1; the functions moved in 24 (`dolEncrypt()`,
      `dolDecrypt()`) were also checked in the 23 sources
- [ ] [P2] (decision-maker) Submodule of `Dolibarr-i-faktur` (SellYourSaas
      instances): to decide when the package is made (local:FLOW-0001)
  - Decision-maker's answer (2026-12-18, hub dashboard): postponed
- [ ] [P2] (later version) irest:ADR-0014, point 8 and step 6: remove from
      the database of each entity the former constants of iAvance and
      i-Catalog (`IM_AVI_API_URL`, `IM_AVI_API_KEY`, `IM_CAT_API_URL`,
      `IM_CAT_API_KEY`, and `IM_AVI_SANDBOX`, `IM_CAT_SANDBOX`), in a
      version after the one that relays the modules. The companion removes
      them itself, entity by entity, only after a checked import (key
      checked by `GET status`, same address of i-REST); nothing to code
      before. Decided on 2026-12-22 (decision-maker, "Oui, plus tard",
      relayed by the piloting session): the constants stay in the database
      until then
- [x] [P3] Report the entries of `.claude/notes/documentation-utilisateur.md`
      into the user documentation, on the decision-maker's request
      (local:STD-0002, G9). Done on 2026-12-17: the nine entries, in
      `README.md` (rights, online help, troubleshooting)

## Gate debts

Requirements of socle:STD-0004 that apply to a module in service and that
the gate does not run yet; raised as debts by the decision-maker on
2026-12-16 (irest-dolibarr:REF-0001, J-013). Until then, trials go through
the test register irest-dolibarr:REF-0002.

- [x] [P2] [DETTE] (decision-maker) E3: unit tests of the classes without
      Dolibarr state (API version check and answers of `ImRstClient`,
      states of `ImRstPrerequisites`, rights expected by `ImRstInstaller`
      from `install/manifest.json`), with a step `tests_unitaires` in
      `verifier.json`. Kept as a debt on 2026-12-16, PHPStan coming first
      (J-015). Done on 2026-12-17: `dev/tests/unit` with the PHPUnit of
      i-REST, step `tests_unitaires`; also the version of the module, the
      keys of documents and the three languages
- [x] [P2] [DETTE] (decision-maker) E4: an automated end-to-end run (smoke)
      against DoliDev, with a step `e2e` in `verifier.json`. Kept as a debt
      on 2026-12-16: the test plan (irest-dolibarr:GUIDE-0001), run by the
      agent on request, stands for it (J-015). Done on 2026-12-17:
      `dev/tests/e2e`, step `e2e`, not blocking (pages and API deployed,
      without key); the round trip of a document waits for a key file given
      by the decision-maker (`IM_RST_E2E_KEY_FILE`)
- [x] [P2] [DETTE] (decision-maker) E8: anti-drift test of operability:
      every state shown to a user also reachable by the console
      `scripts/irest_install.php` (JSON output) or the Dolibarr log,
      checked by a test. Decided on 2026-12-16: in 1.3.1, the mode and the
      date of the last data written by i-REST in the JSON output, and the
      errors of i-REST shown on screen written to the Dolibarr log; the
      test waits for E3 (J-015). That part done on 2026-12-16 (register
      R-041); the line stays open for the test. Test done on 2026-12-17:
      `dev/tests/operability`, step `anti_derive`

## Questions of the retrospective

Open questions of irest-dolibarr:REPORT-0001 (2026-12-16), each with the
default the decision-maker kept ("Oui, tous"); detail in the draft named.
Q6 is the P2 line on the report not sent, in "Current development" above.

- [x] [P2] (decision-maker) Q4: fix in the next version the four findings
      of the installation of 1.2.0 on gescom (2026-11-25): cause given by
      Dolibarr lost when the user is not created; rights not given to the
      group in that case; key shown as missing before its wanted manual
      generation (neutral state "To generate"); `generateKey()` without
      effect when `API_IN_TOKEN_TABLE` is on (irest-dolibarr:SPEC-0004);
      default: yes. Decided on 2026-12-16: fixed now, in 1.3.1, with their
      elements in the test register (irest-dolibarr:REF-0001, J-015). Done
      on 2026-12-16 for 1.3.1 (`ImRstInstaller`; register R-035 to R-038)
- [x] [P2] (decision-maker) Q5: check `install/manifest.json` in the
      release build (`.github/scripts/build-release.sh`), planned from
      1.2.0 (irest-dolibarr:SPEC-0004); default: with the next release.
      Decided on 2026-12-16: check of the form only (valid JSON, `schema`,
      `application`, names, rights), in 1.3.1 (J-015). Done on 2026-12-16:
      `.github/scripts/check-manifest.php`, called by `build-release.sh`
- [x] [P2] (decision-maker) Q9: accept the list of API versions decided by
      irest:ADR-0007, D7 instead of the strict equality in `ImRstClient`
      (irest-dolibarr:SPEC-0002); default: with the next version.
      Decided on 2026-12-16: in 1.3.1 (J-015). Done on 2026-12-16
      (`SUPPORTED_API_VERSIONS`; register R-039)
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
- [x] [P3] (decision-maker) Q12: show an error when the mode could not be
      saved (`admin/setup.php`) (irest-dolibarr:SPEC-0002); default: yes,
      minor fix. Decided on 2026-12-16: in 1.3.1, also taking into account
      a failed write of the constant (J-015). Done on 2026-12-16 (register
      R-040)
- [x] [P3] (decision-maker) Q10: unit tests or static analysis (PHPStan
      with the DoliDev sources) (irest-dolibarr:ADR-0001); default: not for
      now. Decided on 2026-12-16: PHPStan with the DoliDev sources, as a
      step of the gate, in 1.3.1; unit tests stay the debt E3 (J-015). Done
      on 2026-12-16: `phpstan.neon.dist`, level 6, step `phpstan` of
      `verifier.json`, run by the PHPStan of i-REST (no download); findings fixed (`_load_tables()` failure not seen at
      the activation, types of the choices and of the API answers, badge)
- [ ] [P3] (decision-maker) Q11: home widget "Banks of hours running out"
      (irest-dolibarr:SPEC-0001); default: later. Confirmed on 2026-12-16:
      later (J-015)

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
- [ ] Enable the feature sheets (local:STD-0012, F2): create the registers
  and run the initial inventory; requested by the decision-maker from
  the hub dashboard on 2026-12-18.
