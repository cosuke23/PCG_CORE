# End-to-end user walkthrough deck — how to update it

The deck and its companion files are generated from the **running application**.
Nothing is drawn by hand: `capture.js` performs every step in a real browser on the
development database and records where each control is on screen; `build_deck.js`
places those screenshots in PowerPoint and draws the arrows, outlines and numbered
markers as editable shapes on top.

> The deck starts at **PCG HRMIS** (`/`, the main landing page) and continues in
> **MEPCOM HRMIS** (`/mepcom` and the member, checker and admin pages).

The presenter script lives in `script.js`: one entry per step id (`S02-01` …) and
per overview slide (`cover`, `roles`, `div3` …). When a step changes in `capture.js`,
update its script entry too; `build_deck.js` warns about any slide without one.

## What gets produced

| File | What it is |
|---|---|
| `PCG_HRMIS_End_to_End_Walkthrough.pptx` | The editable deck (16:9) in the design of the PCG HRMIS website (crimson / azure / gold / sand, Cambria headings, the hero's diagonal band), from the PCG HRMIS landing page to re-enlistment. Screenshots are pictures; every arrow, outline, marker, card and table is a PowerPoint shape. The speaker notes of every slide hold the presenter script (`script.js`), then the route, role and evidence file. |
| `PCG_HRMIS_End_to_End_Walkthrough.pdf` | The same deck as a PDF (rendered with LibreOffice). |
| `ROAP_Workflow_Inventory.xlsx` | Coverage of the requested storyboard (Verified / NOT IMPLEMENTED / NOT VERIFIED), every captured step with its exact labels and source code, all routes with their roles, the permission matrix, the admin roles. |
| `ROAP_QA_Validation.xlsx` | One row per screenshot: slide, workflow, role, route, screenshot, target found, error/loading state, personal data and secret checks, status. |
| `ROAP_Screenshot_Evidence/original/` | Untouched captures (1920×1080 desktop, 390×844 phone at 2× pixels). |
| `ROAP_Screenshot_Evidence/zoomed/` | Real crops of the originals used on slides where the controls are small. |
| `ROAP_Screenshot_Evidence/annotated/` | Flattened copies with the same annotations (for documents and email). |
| `ROAP_Screenshot_Evidence/manifest.csv` | File, slide, route, role, viewport and capture time of every screenshot. |
| `steps.json`, `deck_steps.json` | Raw capture data (targets in CSS pixels) and what the deck used. |

## Regenerate after a change in the system

Requirements: the dev setup from `tests/e2e/README.md` (MariaDB with `pcg_core_dev`,
`.env` with `APP_ENV=local`, `DB_DATABASE=pcg_core_dev`, `PCG_ADMIN_2FA=totp`),
Node 18+, Python 3 with Pillow and openpyxl, LibreOffice (`soffice`) and `pdftoppm`.

```bash
cd tools/walkthrough && npm install && cd ../..
```

```bash
php artisan serve --host=127.0.0.1 --port=8123
```

```bash
bash tools/walkthrough/reseed.sh
```

```bash
node tools/walkthrough/capture.js walkthrough-out
```

```bash
DECK_COMPACT=1 node tools/walkthrough/build_deck.js walkthrough-out
```

(`DECK_COMPACT=1` stores the screenshots as quality-88 JPEG: about 8 MB instead of 18 MB, easier to download and email. Leave it out for lossless PNG.)

```bash
php artisan route:list --json > walkthrough-out/routes.json
```

```bash
python3 tools/walkthrough/build_docs.py walkthrough-out walkthrough-out/routes.json .
```

```bash
bash tools/walkthrough/render.sh walkthrough-out/PCG_HRMIS_End_to_End_Walkthrough.pptx walkthrough-out/render
```

### Video (full run-through as one MP4)

```bash
bash tools/walkthrough/reseed.sh
```

```bash
WALKTHROUGH_VIDEO=1 node tools/walkthrough/capture.js walkthrough-video
```

```bash
node tools/walkthrough/build_video.js walkthrough-video
```

The capture records every browser page (with a visible pointer), holds each step with an
on-screen caption and outlines what it points at, and saves `video/timeline.json`.
`build_video.js` (needs ffmpeg) cuts it into `PCG_HRMIS_End_to_End_Walkthrough.mp4`
(1920×1080, title card before every workflow, chapters in the file and in
`PCG_HRMIS_Walkthrough_chapters.txt`); waits for a fresh authenticator code are cut out.
About 14 minutes; the capture takes about 25. Never commit the output.

#### With voice narration (Kokoro)

Every spoken voice is Kokoro-82M, voice `af_heart` (Apache-2.0). Once: `pip install kokoro-onnx soundfile`
and download `kokoro-v1.0.onnx` and `voices-v1.0.bin` from the kokoro-onnx GitHub releases
(`model-files-v1.0`) into a folder, then:

```bash
node tools/walkthrough/voice_lines.js walkthrough-video
```

```bash
KOKORO_DIR=<model folder> python tools/walkthrough/kokoro_say.py walkthrough-video/video/voice/lines.json
```

```bash
WALKTHROUGH_VIDEO=1 WALKTHROUGH_NARRATION=walkthrough-video/video/voice/durations.json node tools/walkthrough/capture.js walkthrough-video
```

```bash
KOKORO_PYTHON=python node tools/walkthrough/build_video.js walkthrough-video
```

`voice_lines.js` takes one line per step from `script.js` (so keep it in step with `capture.js`), one per
title card (the part introductions `div2` … and the workflow names) and the opening and closing words, and
spells abbreviations the way they are said (S O I, H R M I S …; the captions keep the real spelling).
`kokoro_say.py` records each line once (unchanged lines are skipped). The capture holds every step at least
as long as its line, and `build_video.js` starts each line when its caption appears and mixes them into one
AAC track (about 25 minutes of film; the capture takes about 45).

Shorter film (about 16 minutes, owner request 2026-11-29): `VOICE_SHORT=1` for `voice_lines.js` (each step
keeps its first and last sentence), `KOKORO_SPEED=1.1` for `kokoro_say.py`, and `WALKTHROUGH_SLOWMO=45
WALKTHROUGH_GAP_MS=600` for the capture. MEPCOM is spoken as M-E-P-C-O-M.

### Per-role films (about 6 minutes each, owner request 2026-12-07)

`film.js` records one member's journey from registration, with its own Kokoro narration (one line per
step in the script itself): find the registration page, register (the four steps, selfie, privacy
notice), the HR administrator approves, first sign-in, the six SOI steps and submission, required
documents and 201 files, the unit checker's decision (the M1 checker approves off camera, so the member
gets the notification), filing a leave, training tracks, the Android app and sign-in security. ROLE is
`non_officer` or `officer` (rank list, ETE and re-enlistment wording). The dev copy has no published APK,
so the run puts a placeholder file in the git-ignored `storage/app/private/mobile/` (dev only) to show the
download card.

```bash
node tools/walkthrough/film.js non_officer film-non_officer --lines
```

```bash
KOKORO_SPEED=1.1 KOKORO_DIR=<model folder> python3 tools/walkthrough/kokoro_say.py film-non_officer/video/voice/lines.json
```

```bash
bash tools/walkthrough/reseed.sh
```

```bash
WALKTHROUGH_GAP_MS=500 WALKTHROUGH_SLOWMO=45 node tools/walkthrough/film.js non_officer film-non_officer
```

```bash
WALKTHROUGH_ACTION_SPEED=2.5 KOKORO_PYTHON=python3 node tools/walkthrough/build_video.js film-non_officer
```

`WALKTHROUGH_ACTION_SPEED` plays the typing and page loads between narrated steps faster (2.5 = two and
a half times); every narrated hold stays at normal speed. 2.5 brings each film to about 6 minutes.

`film-checker.js` does the same for the checkers (ROLE `unit` = own-unit checker of MEPLEF, `m1` = M1
checker): the super admin creates the account (and grants M1 access), the first sign-in with the
emailed temporary password, the emailed code and the checker's own password, then document review
(a return refused without a comment, a return, an approval), 201 file review, leave approval, leave
credits (RNR days), and readiness with the duty roster and recall (unit) or the unit filter and leave
summary (M1). Same commands with `film-checker.js unit film-unit` / `film-checker.js m1 film-m1`. Build these with
`WALKTHROUGH_ACTION_SPEED=1` (their steps are shorter; 1 gives about 5:45, 2.5 about 4:35).
Shared helpers (recording, pointer, captions, targets) are in `film_lib.js`.

The result is `MEPCOM_HRMIS_Walkthrough_Non-officer.mp4` (or `_Officer.mp4`) with a chapters file;
`build_video.js` takes the film's titles and file names from `video/film.json`. Re-seed before each role.
Pronunciations (S O I, two-oh-one, M E P C O M …) live in `say.js`, shared with `voice_lines.js`.

The last command writes `render/deck.pdf` (copy it to `PCG_HRMIS_End_to_End_Walkthrough.pdf`)
and `render/grid-NN.jpg` contact sheets for a visual check. `walkthrough-out/` is
ignored by git: never commit screenshots.

Notes:

- **Re-seed before every capture.** The capture changes data (it registers a sample
  member, returns and approves documents, creates the unit `MEPSAM`, approves a registration).
- `capture.js` uses full Chromium (`channel: 'chromium'`), not the headless shell,
  because the review dialog shows PDFs in the browser's PDF viewer. The registration
  photo comes from Chromium's built-in test camera (the green test pattern).
- Admin sign-in passes the real second step with the dev-only authenticator key the
  seeder enrols; no step is bypassed. Two admin sign-ins of the same account need
  different 30-second codes, so the run waits when needed (about 5 minutes in total).
- When a page changes, adjust its step in `capture.js` (selectors, action and expected
  text). `capture.js` prints each step with how many of its targets it found and lists
  warnings at the end; the run should end with `warnings 0`.
- To make PowerPoint use the deck colours in its theme, set `PPTX_APPLY_THEME` to the
  path of the pptx skill's `scripts/apply_theme.js` (optional).
- Steps that the system does not have are listed as NOT IMPLEMENTED on the coverage
  slides and in the inventory. Do not add slides for them.
