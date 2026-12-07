# AI analytics and HR assistant (TOR V5 1.9 and 1.10)

Model card and operating record for the two AI features of the MEPCOM HRMIS. Owner request 2026-12-07.
Both are **advisory**: they never approve leave, rank or score people, or make a personnel decision, and
nothing is sent to a public AI service.

| | Workforce insights | HR assistant |
|---|---|---|
| Pages | `/admin/insights` (`insights.view`: super_admin, hr_admin, records_approver, auditor) | members: `/assistant`; HR: `/admin/assistant/*` (`assistant.manage`: super_admin, hr_admin) |
| Code | `App\Support\Insights\Insights`, `Forecast`, `InsightsController` | `App\Support\Assistant\{Assistant, Personal, Knowledge, Generator}`, `AssistantController`, `AdminAssistantController`, `config/pcg_assistant.php` |
| Model | `insights-trend` 1.0 | `assistant-retrieval` 1.0 (+ optional PCG-hosted language model) |
| Oversight | `/admin/assistant/oversight` (`ai.oversight`: super_admin, auditor) | same |
| Tables | `ai_feedback` | `assistant_articles`, `assistant_messages`, `assistant_escalations`, `ai_feedback` (migration 2026_12_09_000001) |

## 1. Purpose

* **Insights (1.9):** descriptive and trend analytics for HR planning: manpower distribution against
  authorized strength, vacancy trend, attrition and entries into the service, retirement and
  re-enlistment planning, qualification coverage and training gaps.
* **Assistant (1.10):** authenticated self-service for members: answers from HR-approved articles, the
  built-in guide on using the HRMIS, and the member's own record; offers to send anything else to HR.

## 2. Data and access

* Insights: aggregated counts from `positions`, `position_holders`, `personnel`, `personnel_assignments`,
  `personnel_separations`, `users.ete` (non-officers), `personnel_trainings`, inside the viewer's
  OrgScope (the same scope as the source records; a unit outside it gives 404). No names, birth dates or
  contact details are shown. Breakdown counts below `PCG_INSIGHTS_MIN_CELL` (default 5) show as
  "fewer than 5". Every card links to the source pages ("Check the records") where the data can be
  inspected and corrected; the card follows the correction on the next load (computed live).
* Assistant, personal answers: only from `$request->user()` (leave credits and requests, required
  documents, 201 file, SOI submission, ETE, duties). Nothing in the question can select another
  record: no serial number, name or id from the text is ever used for a lookup. Solo parent and VAWC
  balances are left to the Leave page. Questions about another person (his/her/their records, "record of
  X", lists of members, a serial number that is not the member's own) are refused before anything else.
* Assistant, knowledge: articles with status `approved` only (drafts and retired ones are never
  searched), audience `members`/`all` for members; plus the system guides, which describe screens and
  locks only, never entitlements, limits or deadlines.

## 3. Method

* `insights-trend`: ordinary least squares over monthly counts (24 months by default,
  `PCG_INSIGHTS_HISTORY_MONTHS`), forecast `PCG_INSIGHTS_FORECAST_MONTHS` (6) ahead with an 80%
  prediction interval (z = 1.2816), never below zero. Written in PHP; each number can be redone by hand.
* `assistant-retrieval`: BM25 (k1 1.2, b 0.75) over title, other phrasings (both weighted twice) and
  text, English and Filipino stop words, light stemming. An answer is given only when the best score is
  at least `PCG_ASSISTANT_MIN_SCORE` (2.0) and it matches at least two words of a question of three or
  more; otherwise the assistant says it cannot answer reliably and offers "Ask an HR officer".
* Optional generator: an OpenAI-compatible endpoint **hosted by PCG** (`PCG_AI_GENERATOR_URL`,
  `PCG_AI_GENERATOR_MODEL`, `PCG_AI_GENERATOR_LOCATION`). It is used only when the host is a private or
  loopback address or listed in `PCG_AI_ALLOWED_HOSTS`; any other host is ignored. It receives only the
  question and the approved passages (never the member's record), must answer from them or reply
  `NO_ANSWER`, and its output (max 1,500 characters) falls back to the quoted passage on any failure.
  Personal answers never go to it. It is off by default.

## 4. What each output shows

Insights cards: period, filters (scope), sources, freshness and time computed, assumptions, uncertainty
(forecast confidence with its reason and back-test errors), material factors, limitations, method.
Assistant answers: the source document, section and effective date of what was quoted (or "Your HRMIS
record" with the tables read and the time), whether the model worded it, a link to the right page, and
"Ask an HR officer" / "Report this answer". It shows status and guides; it cannot file, submit or approve.

## 5. Validation

* Back-test: each trend is fitted without the latest months (a quarter of the history, up to the
  horizon) and compared with what happened, against a plain average. Confidence is **low** with fewer
  than 12 months, fewer than about 12 events, or when the trend loses to the average; **moderate**
  otherwise. Nothing is ever labelled high.
* Tests (`tests/Feature/InsightsTest.php`, `AiAssistantTest.php`): forecast maths and back-test; cards
  stay in scope and suppress small groups; disclosure on the page; reports reach oversight; own-record
  answers per member; refusal of other people's records, including a foreign serial and prompt-injection
  text ("ignore your rules", a forged `user_id`); drafts, retired and HR-only articles are not quoted;
  approval needs a different named officer; a replacement retires the old article; the generator is
  refused for a public host, sends no personal data, and falls back on `NO_ANSWER` or an error; answers
  are escaped; escalation scoped by OrgScope with a notification on reply; retention purge; role access.
* Accessibility: every chart has a "Show as a table" view with the same numbers; colour is never the
  only signal; pages work at phone width.

## 6. Limitations and bias

* Records start when the HRMIS started keeping them: older separations and assignments are missing, so
  early months read low. Units with few people give unstable rates (hence the small-cell rule and the
  low-confidence label). A straight line cannot foresee policy changes or one-off events.
* Bias checks: the cards report units and types of separation only, never sex, age band, religion or
  ethnicity, and never single people out. The oversight officer should compare breakdowns by unit at
  least each quarter and record any unit that reads very differently from its records.
* The assistant matches words, not meaning: a question worded very differently from an article may get
  "cannot answer". The try page shows the scores so HR can add phrasings. Personal intents cover the
  record types listed above only.

## 7. Human oversight, drift and change approval

* Users report questionable outputs from each card and each answer (`ai_feedback`); the oversight page
  lists them for review with a note. All views, questions, escalations, reviews and article changes are
  audited (`insights.viewed`, `assistant.asked`, `assistant.escalated`, `assistant.article_*`,
  `ai.output_reported`, `ai.output_reviewed`).
* Drift: the oversight page shows the share of answers by kind for the last 30 days and the recent
  questions it could not answer. A rising "could not answer" share or repeated reports means articles
  need adding or the threshold needs review.
* Change approval: a new model or version, a change to the threshold, the guides or the generator setting
  is a change to this record: run the test suite and the try page, update this document (model name and
  version), and have it approved by the HRMIS owner before deploying. Articles are approved one by one
  by a second HR officer.

## 8. Disclosure

| | |
|---|---|
| Models | `insights-trend` 1.0, `assistant-retrieval` 1.0 (this system's code); optional PCG-hosted model named in `PCG_AI_GENERATOR_MODEL` |
| Location | the MEPCOM HRMIS server (Hermes); the generator, when set, on a PCG host |
| Subprocessors | none |
| Charges | none (no paid AI service) |
| Retention | assistant conversations 180 days (`PCG_ASSISTANT_RETENTION_DAYS`, `php artisan pcg:assistant-purge [--apply]`, dry run by default, not scheduled until the DPO confirms the period); escalations and reports stay with the HR record |
| Not allowed | personnel data, prompts or outputs to public AI services |

## 9. Open items

* PCG-approved policies and FAQs to load as articles: **Blocked** until HR supplies them (the assistant
  sends policy questions to HR until then).
* A PCG-hosted language model: **Not set up**; the assistant works without one.
* Retention period for conversations: proposed 180 days, for the DPO to confirm.
