---
sessionId: session-261206-232233-104p
---

# Requirements

### Overview & Goals
On the admin page `tools_convert_visual_calendar` (`/admin/convert-visual-calendar`) the user pastes a JSON object such as `{"03-03.jpg": "blue-blue", "02-28.jpg": "green-yellow", "02-21.jpg": "red-pink"}`. Step 1: ignore the keys, take the unique values, and show one row per unique value where the user classifies each value as a **Topic** or **Other**.

### Scope
**In scope**
- Parse the pasted JSON client-side (JavaScript only).
- Build a table on the same page with one row per unique value.
- Cell 1: the value (text). Cell 2: selector with `Topic` / `Other`. Cell 3: depends on cell 2.
  - `Topic` -> `<select>` populated with all available Topics (`App\Entity\Topic`).
  - `Other` -> plain text `<input>`.
- Cell 3 switches dynamically in JS when cell 2 changes.

**Out of scope**
- Using the keys (file names/dates), saving anything to the database, creating visits, or any server-side processing of the JSON. These are later steps.

### Functional Requirements
- The existing textarea is kept; a button (the existing 'Send' button is reused/relabelled, e.g. 'Läs in') triggers parsing.
- Invalid JSON or a non-object -> show an inline error message (Bootstrap `alert-danger`), no rows built.
- Duplicate values yield only one row; order of first appearance is preserved.
- Re-parsing replaces previously generated rows.
- Default for cell 2: `Topic`, so cell 3 initially shows the Topic selector. Changing it swaps cell 3's control; switching back to `Topic` restores the select.
- Topic selector options: label = Topic's `ShortName` (with Symbol if present), value = Topic `id`. Include all active topics.

# Technical Design

### Current Implementation (Steps 1–2 are already done)
- Controller `ToolController::message()` (`#[Route('/admin/convert-visual-calendar', name: 'tools_convert_visual_calendar')]`, `#[Template('admin/tools/convert_visual_calendar.html.twig')]`) now returns `topics` (id + label) and `mapping` (the stored `data/visual_calendar_mapping.json`, or `stdClass` when absent). Topics are sorted in PHP by `Segment->getOrder()` then `VisitOrder` via `sortByFunction()`.
- Template `templates/admin/tools/convert_visual_calendar.html.twig` now has `#visual-calendar`, `<template id="visual-calendar-topics" data-topics=...>`, `<template id="visual-calendar-mapping" data-mapping=...>`, `#message-textarea`, `#message-send-button` (labelled 'Läs in'), `#visual-calendar-error`, hidden `#visual-calendar-table` and hidden `#visual-calendar-save-button`.
- JS class `assets/VisualCalendar.js` implements `parse`, `render`, `prefill`, `collect`, `save`, `onTypeChange`, `buildTopicSelect`, `buildOtherInput`, `clearTable`, `showError`/`hideError`. It is imported in `assets/admin.js` and wired there behind an `#visual-calendar` guard: click on parse, delegated `change` on `.type-select`, click on save.
- `save()` currently posts only `mapping` to `/admin/convert-visual-calendar/save`, keeps the response mapping in `this.mapping` and shows a success toast. It has no failure handler and does not post `source` yet.
- Server `saveVisualCalendarMapping()` validates `mapping` (`topic` with `topic_id`, `other` with `text`), rejects other shapes with a 400 and `{"error": ...}`, and then writes the file. It does not read `source` yet.
- `data/visual_calendar_mapping.json` is git-ignored (entry added to `.gitignore`). The stored file currently also contains an `_empty` key.
- `User` gained `AcronymLetter`/`AcronymNumber` accessors and `src/Utils/Calendar.php` uses `AcronymLetter`; this is unrelated to this feature but is in the working tree.
- Pattern for handing server data to JS: `<template data-...>` plus `$('#...').data('...')` (jQuery parses JSON-ish attribute values).
- `Topic` entity: `id`, `ShortName`, `Symbol`, `Segment`, `VisitOrder`, `ColleaguesPerGroup`, `Active`. `TopicRepository::getActiveTopics()` returns an `ExtendedCollection` of active topics.
- `Topic` carries `Segment`; `User` carries `Acronym` plus the derived `AcronymLetter`/`AcronymNumber` accessors used by the existing admin pages. `ExtendedCollection` extends Doctrine's `ArrayCollection` (so `map`, `toArray`, `sortByFunction` are available).

### Key Decisions
- **Client-side only for step 1**: parsing and DOM generation happen in JS; no new endpoint.
- **Topics passed via `<template data-topics>` JSON** (same pattern as plan_year), so no AJAX is needed.
- **New helper class `assets/VisualCalendar.js`** imported by `assets/admin.js` (same structure as `BatchEdit.js`), with handlers registered under an element-exists guard on `#visual-calendar`.
- **Active topics only**, sorted by Segment order then VisitOrder (via `getActiveTopics()`; sort in PHP) for a sensible dropdown. 'All available Topics' is interpreted as the active ones.
- **Prefill from the stored mapping** (implemented, not in the original step 2 scope): after each row is created, `prefill()` applies `mapping[value]`. An unknown/inactive `topic_id` leaves the default selection and marks the row `table-warning` with an explanatory `title`. `_empty` is a normal mapping entry and is only used when that value is pasted.
- **Saving is a separate button** from parsing, so unclassified rows are never written.

### Proposed Changes
1. `ToolController::message()` returns `['topics' => [...]]`, built as a list of `['id' => $t->id, 'label' => $t->ShortName (+ ' ('.$t->Symbol.')' if Symbol)]` from `$this->rc->getTopicRepo()->getActiveTopics()`.
2. Template: keep the textarea (give it a clearer label, e.g. 'Pluppkalender (JSON)'), add a root `<div id="visual-calendar">`, the `<template id="visual-calendar-topics" data-topics="{{ topics|json_encode }}">`, an error container `#visual-calendar-error`, and an empty `<table id="visual-calendar-table" class="table d-none">` with a header (Värde / Typ / Val) and `<tbody>`.
3. `assets/VisualCalendar.js`: class with
   - `parse()`: read textarea, `JSON.parse` in try/catch, check it is a plain object, `[...new Set(Object.values(obj))]` (coerce to string, skip empty), call `render(values)`.
   - `render(values)`: clear tbody; per value append `<tr data-value=...>` with a text cell (use `.text()` to avoid HTML injection), a `<select class="type-select form-select">` (Topic/Other), and a `<td class="detail-cell">` initially filled by `buildTopicSelect()`.
   - `onTypeChange(e)`: replace the closest row's `.detail-cell` content with `buildTopicSelect()` or `buildOtherInput()`.
   - `buildTopicSelect()`: `<select class="form-select topic-select">` with options from the topics JSON; `buildOtherInput()`: `<input type="text" class="form-control other-input">`.
4. `assets/admin.js`: import `VisualCalendar`, and inside the ready-block `if ($('#visual-calendar').length) { const VC = new VisualCalendar(); $('#message-send-button').on('click', VC.parse); $('#visual-calendar-table').on('change', '.type-select', VC.onTypeChange); }` (arrow-function class properties like `BatchEdit`, so `this` is bound). Use delegated change handler since rows are dynamic.
5. Rebuild assets with `npm run dev`/`build` (Encore) to verify; the Swedish UI labels follow the existing admin style.

### Risks
- Values with quotes/HTML: use jQuery `.text()`/`.val()` and `|json_encode` in the attribute (Twig auto-escapes attributes) to avoid injection/escaping bugs.
- The existing button id `message-send-button` may be used elsewhere in `admin.js`; verify via search and avoid double-binding.
- Topics with a null `Symbol` need a fallback label (handled in the controller).

# Key Parsing on Save

### Overview & Goals
When `#visual-calendar-save-button` is pressed, besides saving the mapping to `data/visual_calendar_mapping.json` (existing behaviour, unchanged), the JSON in the textarea is parsed too. Each key's stem is turned into a calendar date and a person.

### Parsing Rules
- Stem: `"03-28.jpg"` -> strip extension -> `[3, 28]` (`[week, code]`).
- `week` = ISO week number.
- `code`: `weekday = code % 5` (0 = Monday, 1 = Tuesday, ... 4 = Friday) and `personIndex = intdiv(code, 5)`.
  - Example: `[3, 28]` -> weekday 3 (Thursday), person index 5.
- Year: the year of `Carbon::today()->addMonths(6)`.
- Date: `Carbon::now()->setISODate($year, $week, $weekday + 1)` (ISO day 1 = Monday), i.e. the day of the year follows from it.
- Person: `personIndex` is the position (0-based) in `UserRepository::getColleagues()` (active users whose `School` is `School::NATURSKOLAN`, ordered by `Acronym`). The first result is 0, the second is 1, and so on.
  - Checked in the current data (2026-12-08): six active Naturskolan users with acronyms `F`, `Ja`, `Jo`, `L`, `M`, `P` in that order, so indices 0–5 are valid and index 5 is `P`. `getColleagues()` does not filter on a non-empty `Acronym`; every active Naturskolan user currently has one.
  - Ordering is plain string order on `Acronym`, which matches the intended alphabetical order for these plain-letter acronyms. It would **not** be natural order for `NN:L`-style acronyms (`10:A` sorts before `2:A`). If that format is introduced, sort by `AcronymNumber` then `AcronymLetter` before positional mapping. Because mapping is positional, every added/removed/renamed colleague shifts all higher indices.
- Each entry also keeps the original value (e.g. `"blue-blue"`), so it can be joined with the mapping in the next part.

### Grouping by Date and Day Loop
- After parsing, all entries are grouped by their ISO date (`Y-m-d`), e.g. `{"2027-01-19": {"223": "blue-blue", "219": "green-yellow"}}`.
  - Outer key = date. Dates are sorted ascending.
  - Each day is a dictionary (user id -> original value), in input order. By design each user exists at most once per day (corrected from the earlier list shape).
  - The inner key is the real `User` id (e.g. `223`), not the positional index.
  - If two keys resolve to the same date and the same user (e.g. `"03-28.jpg"` and `"3-28.png"`), the save aborts with a 400 naming both keys (nothing is written), instead of silently overwriting one.
- The server then runs a `foreach` over each day (date plus its assignments). The body of the loop is defined in the section "Group Count Check per Day" below.
- A key whose person index has no colleague cannot be keyed by user id. It aborts the save with a 400 and the key in the message (nothing is written), instead of being silently dropped.

### Group Count Check per Day
Inside the day loop, for each day:
1. **Group the users by value**: `{1:"A", 2:"A", 3:"B"}` becomes `{"A": [1,2], "B": [3]}` (value -> list of user ids, in input order).
2. **Look up each value in the table** `#visual-calendar-table`. The table state is the `mapping` that the save request already posts (`{value: {type:'topic', topic_id}|{type:'other', text}}`), so the server uses that posted, validated mapping. No extra request is needed.
3. **`other`**: do nothing.
4. **`topic`**: load the `Topic` by `topic_id`, then `ratio = count(userIds) / Topic->ColleaguesPerGroup` and `nearest = round(ratio)`.
   - If `abs(ratio - nearest) > 0.1`, add `day -> {topic -> nearest}` to a separate array (called `adjustments`). Otherwise nothing is added.
   - Example: 5 users, 2.5 per group -> ratio 2.0, no entry. 4 users, 2.5 per group -> ratio 1.6, nearest 2, difference 0.4 -> entry with suggestion 2.
   - `round()` is PHP's default (half away from zero). A comparison tolerance of `1e-9` is used so that a difference of exactly 0.1 is not reported because of float noise.
5. **After the loop**, `adjustments` is returned in the save response and shown as a table (see Result Table).

Cases that cannot be calculated are reported as `warnings` (strings) in the response and do not abort the save:
- `ColleaguesPerGroup` is `null` or `<= 0` on the Topic.
- `topic_id` no longer exists.
- A value of the day has no entry in the posted mapping.

### Result Table
Shown on the page below the mapping table (new `<table id="visual-calendar-result-table">`, hidden until there are results). One row per entry in `adjustments`:
- **Column 1 (Vecka/dag)**: ISO week plus weekday, e.g. `v3 torsdag` (the full date is available as the cell's `title`).
- **Column 2 (Ämne)**: string representation of the Topic, i.e. the same label as in the topic dropdown (`ShortName`, plus ` (Symbol)` when present).
- **Column 3 (Antal grupper)**: editable `<input type="text" class="form-control">` prefilled with the nearest integer.
- Pressing "Spara" again replaces the table. If `adjustments` is empty, a short note "Inga avvikelser" is shown instead. `warnings` are shown in an `alert-warning` box.

### Out of Scope (for now)
- What happens with `Other` values when visits are persisted. The next requirement will define it; for now they are skipped.

### Technical Design

#### Current Implementation
- `ToolController::saveVisualCalendarMapping()` (`POST /admin/convert-visual-calendar/save`) reads the payload field `mapping`, validates it and writes the file via `Filesystem::dumpFile`.
- `assets/VisualCalendar.js::save()` posts only `mapping` through `Ajax.createNew()...addToData('mapping', ...)`.
- `UserRepository::getColleagues()` returns an `ExtendedCollection` of active users of `School::NATURSKOLAN`, ordered by `Acronym`.
- `nesbot/carbon` ^3 is available. Helper classes live in `src/Utils`.

#### Key Decisions
- **Computation on the server (PHP/Carbon)**: it needs the DB for the colleagues, and Carbon handles ISO weeks reliably. The save request additionally posts the raw textarea text as `source`.
- **New class `src/Utils/VisualCalendarKeyParser.php`**: pure, testable logic, kept out of the controller. The controller only wires it up.
- **Fail before writing**: if `source` is present but invalid, the endpoint returns 400 and writes nothing, so the file and the entries stay consistent.
- **Person mapping is positional**: if the colleague list changes, indices shift. The index is kept in the result next to the resolved user id/acronym to make this visible. A `code` that points past the end of the list aborts the save with a 400 (grouping needs a user id).
- **Result is returned, not stored**: the response of the save call contains `entries` and `days`. Storage is decided in the next part.
- **Grouping is a pure method of the same parser class** (`groupByDate`), so it is unit-testable without DB. The day loop sits in the controller and calls a private method `processDay()`.
- **Day analysis is a pure class `src/Utils/VisualCalendarDayAnalyzer.php`**, with no DB access. The controller loads the Topics (one query, indexed by id) and passes them in, so the rounding rule can be unit-tested.
- **The mapping is taken from the save request**, which already carries the table state, so no new endpoint and no re-reading of the file is needed.
- **Presentation in JS**: the server returns `adjustments` as data. `VisualCalendar.js` renders the result table, in the same style as `render()`.
- **Topic label** is built by a small private helper in `ToolController`, shared with `message()` so the dropdown and the result table show the same string.

- **One dictionary per day**: `groupByDate` returns `[date => [userId => value]]`, not a list. A user can appear only once per date, so a second entry for the same date/user is an error (400, both keys named) instead of an overwrite.

#### Proposed Changes
1. `src/Utils/VisualCalendarKeyParser.php`:
   - `parseKey(string $key): array{week:int, code:int}`: strips the extension via `pathinfo($key, PATHINFO_FILENAME)`, expects `^(\d{1,2})-(\d{1,3})$`, otherwise throws `InvalidArgumentException`. Week must be 1..53, and the weekday of the date must exist.
   - `resolve(string $key, string $value, Carbon $reference, array $colleagues): array`: computes year (`reference + 6 months`), date, weekday, person index and the user.
   - `parseSource(array $source, ExtendedCollection $colleagues, ?Carbon $today = null): array`: maps over all key/value pairs and returns the list of entries (optional `$today` makes it testable). Throws `InvalidArgumentException` for an unknown person index.
   - `groupByDate(array $entries): array`: builds `[date => [userId => value, ...]]`, throws `InvalidArgumentException` (mentioning both keys) if `$result[$date][$userId]` is already set, then `ksort` on the date (ISO dates sort correctly as strings).
2. `ToolController::saveVisualCalendarMapping()`:
   - Read the optional payload field `source` (raw JSON text), `json_decode` it and check it is an object (400 on failure or on a key that cannot be parsed, with the key in the error message).
   - Fetch `$this->rc->getUserRepo()->getColleagues()`, call `parseSource` and then `groupByDate`, and return `['saved' => n, 'entries' => [...], 'days' => [...]]`.
   - The mapping file is written as before (only after the source validated).
   - Load the Topics referenced by the mapping once (`getTopicRepo()->findBy(['id' => $ids])`, indexed by id).
   - Then loop: `foreach ($days as $date => $assignments) { array_push($adjustments, ...$this->processDay(Carbon::parse($date), $assignments, $mapping, $topics, $warnings)); }`. `processDay()` is a private method that calls `VisualCalendarDayAnalyzer::analyze()` and returns the adjustment rows for that day (see Data Models / Contracts).
   - Return `adjustments` and `warnings` in the JSON response next to `saved`, `entries` and `days`.
   - Extract `topicLabel(Topic $t): string` (`ShortName` + optional ` (Symbol)`) and use it in `message()` and for the adjustments.
3. `assets/VisualCalendar.js::save()`: also `addToData('source', $('#message-textarea').val())`. The success handler stores `this.entries = response.entries` and `this.days = response.days` for the next part, and the toast text stays the same. A 400 response shows the error message via the existing `#visual-calendar-error` container.
   - **Do not rely on the shared `Ajax` failure handler here**: `Response.showError` reads `responseJSON.message`, while this endpoint answers `{"error": ...}`. Install an explicit handler, e.g. `.setFailureHandler(xhr => this.showError(xhr.responseJSON?.error ?? 'Sparandet misslyckades'))`, and hide it on the next successful parse/save.

#### Data Models / Contracts
Entry returned by the save endpoint:
```json
{
  "key": "03-28.jpg",
  "value": "blue-blue",
  "week": 3,
  "weekday": 3,
  "date": "2027-01-21",
  "day_of_year": 21,
  "person_index": 5,
  "user_id": 42,
  "user": "ABC"
}
```
An index beyond the colleague list is an error (400), so `user_id`/`user` are always set.

Grouped result (`days`), sorted by date; each day is a dictionary (user id -> value):
```json
{
  "2027-01-19": {"223": "blue-blue", "219": "green-yellow"},
  "2027-01-21": {"42": "red-pink"}
}
```
In PHP this is `[date => [223 => 'blue-blue', 219 => 'green-yellow']]`; `json_encode` produces exactly this shape because user ids start at 1 and therefore never form the sequence `0..n-1` (see the `(object)` safety note under Risks).

Adjustment rows returned in `adjustments` (sorted by date, then by first appearance of the value):
```json
{
  "date": "2027-01-21",
  "week": 3,
  "weekday": 3,
  "label": "v3 torsdag",
  "topic_id": 12,
  "topic": "Fjäril (F)",
  "user_count": 4,
  "colleagues_per_group": 2.5,
  "suggested": 2
}
```
`VisualCalendarDayAnalyzer`:
```php
// {1:'A', 2:'A', 3:'B'} -> ['A' => [1, 2], 'B' => [3]]
public static function groupByValue(array $assignments): array;

// Returns adjustment rows for one day; appends strings to $warnings.
public static function analyze(Carbon $date, array $assignments, array $mapping, array $topicsById, array &$warnings): array;
```
The weekday names (`måndag` .. `fredag`) are produced server-side in `label`, so the JS only renders.

#### Risks
- **Year rule**: "6 months from now" is evaluated at save time, so saving at a different time of year could change the year. This is as specified.
- **ISO week 53** does not exist in every year. `setISODate` would roll over into the next year, so the parser validates **both** `$date->isoWeek() === $week` and `$date->isoWeekYear() === $year` and reports the key otherwise. Checking only the week is not enough, because week 53 can roll over into week 1 of the following year.
- **Positional person mapping** is fragile if colleagues are added, removed or renamed (Acronym ordering); see the factual list in the Parsing Rules. Mitigated by returning the resolved user next to the index. If `Acronym` ever switches to `NN:L`, sort by `AcronymNumber`/`AcronymLetter` first.
- **`days` JSON shape**: user ids start at 1, so a day's PHP array is normally encoded as an object. If a day could ever contain keys `0..n-1`, cast to `(object)` explicitly to guarantee an object.
- Keys not matching `NN-NN.ext` are reported as an error and abort the save, rather than being silently skipped.
- **Same date and same user twice**: cannot be represented in a dictionary; it is treated as an input error (400) rather than overwriting.
- **Date sorting** relies on the `Y-m-d` format being used for the group keys.
- **Missing `ColleaguesPerGroup`**: it is a nullable float on `Topic`. A division by zero/null is avoided by skipping with a warning.
- **Nearest integer 0**: e.g. 1 user with 4 per group gives ratio 0.25, nearest 0, difference 0.25. It is reported with suggestion 0, as specified. The user can edit it in the field.
- **Float noise** at the 0.1 limit (e.g. 2.1) is handled by the `1e-9` tolerance.
- **Mapping from the request**: it reflects the table at the time of pressing "Spara", including topics changed since the last save, which is intended.

#### Testing
- PHPUnit test `tests/Utils/VisualCalendarKeyParserTest.php` (run in the container `apache-with-php`, e.g. `docker exec -it apache-with-php ./vendor/bin/phpunit tests/Utils`).
  - `"03-28.jpg"` with reference 2026-12-06 -> year 2027, week 3, Thursday, person index 5, date 2027-01-21.
  - `code` 0 -> Monday, index 0. `code` 4 -> Friday, index 0. `code` 5 -> Monday, index 1.
  - Invalid keys (`"abc.jpg"`, `"03.jpg"`), week 0/54 and an out-of-range person index (throws).
  - `groupByDate`: two entries on 2027-01-19 (users 223 and 219) end up in one day as `[223 => 'blue-blue', 219 => 'green-yellow']`; dates are sorted ascending; the same date and user twice throws `InvalidArgumentException`; empty input gives `[]`.
- PHPUnit test `tests/Utils/VisualCalendarDayAnalyzerTest.php` (no DB; Topics are created in memory with `ColleaguesPerGroup` set):
  - `groupByValue([1=>'A', 2=>'A', 3=>'B'])` gives `['A' => [1,2], 'B' => [3]]`.
  - Topic with 2.5 per group: 5 users -> no entry; 4 users -> suggested 2; 3 users (ratio 1.2, difference 0.2) -> suggested 1; 1 user (ratio 0.4) -> suggested 0.
  - Difference of exactly 0.1 (e.g. 21 users with 10 per group, ratio 2.1) is not reported.
  - A value mapped to `other` never produces an entry.
  - `ColleaguesPerGroup` null or 0, unknown `topic_id` and a missing mapping entry give a warning and no entry.
  - The label is e.g. `v3 torsdag` for 2027-01-21.
- Lint: `docker exec -it apache-with-php php -l src/Controller/Admin/Tool/ToolController.php`. Rebuild assets with `npm run dev`.

# Testing

### Validation Approach
Build assets with Encore and check the page; run a PHP lint on the controller. Optionally add a small Jest-free manual check via node/jsdom is not required.

### Key Scenarios
- Paste the sample JSON and click the button: 3 unique-value rows ('blue-blue', 'green-yellow', 'red-pink'), each with `Topic` selected and a topic dropdown listing active topics.
- Change a row to `Other`: the dropdown is replaced by a text input; change back: the dropdown returns.

### Edge Cases
- Duplicate values collapse into one row.
- Invalid JSON / array / empty input shows an error and no table.
- Re-click replaces rows rather than appending.
- Values containing `<`/quotes render literally.

# Delivery Steps

### ✓ Step 1: Pass active Topics to the visual calendar template
The page receives a JSON-encoded list of active Topics and has the markup needed for the new table.

- Update `ToolController::message()` to return `topics` (id + label from `ShortName`/`Symbol`) using `getTopicRepo()->getActiveTopics()`.
- Update `templates/admin/tools/convert_visual_calendar.html.twig`: wrapper `#visual-calendar`, `<template id="visual-calendar-topics" data-topics=...>`, error container, and a hidden `#visual-calendar-table` with header and empty tbody.
- Relabel the button for parsing; keep id `message-send-button` after checking for other usages.

### ✓ Step 2: Implement JS parsing and dynamic row generation
Pasting the JSON and clicking the button builds one row per unique value, with a working Topic/Other switch.

- Create `assets/VisualCalendar.js` with `parse`, `render`, `onTypeChange`, `buildTopicSelect`, `buildOtherInput` (keys ignored, values de-duplicated, errors shown inline).
- Import and wire it in `assets/admin.js` behind an `#visual-calendar` existence guard, using a delegated `change` handler for `.type-select`.
- Build with Encore and verify the sample JSON and the edge cases (duplicates, invalid JSON, re-parse, HTML characters).

### Step 2a (done, not originally in the plan)
The implementation also loads and prefills the stored mapping (`visual-calendar-mapping` template, `prefill()`, `table-warning` for stale topics) and added a separate save button wired to `VisualCalendar.save()`. Keep this when extending the page.

### Step 3: Add the key parser (date and person) as a tested utility
`VisualCalendarKeyParser` turns keys like `"03-28.jpg"` into date, weekday and colleague, and groups them by date, covered by PHPUnit.

- Create `src/Utils/VisualCalendarKeyParser.php` with `parseKey`, `resolve` and `parseSource` following the Parsing Rules (ISO week, `% 5` weekday, `intdiv(.., 5)` person index, year = today + 6 months).
- Map the person index to `UserRepository::getColleagues()` by position; an index beyond the list throws `InvalidArgumentException`.
- Add `groupByDate()` producing `[date => [userId => value, ...]]` (dictionary per day), sorted by date; a repeated date/user pair throws `InvalidArgumentException`.
- Add `tests/Utils/VisualCalendarKeyParserTest.php` with the example and edge cases (invalid keys, week 53, out-of-range index, grouping, same date and user twice throws).
- Run the tests inside the `apache-with-php` container.

### Step 4: Parse the textarea source in the save endpoint and post it from the JS
Pressing "Spara" still saves the mapping and now also parses and groups the textarea keys; entries and days are returned to the page.

- Extend `ToolController::saveVisualCalendarMapping()` to read the optional `source` field, validate it (400 before any write) and return `entries` and `days` next to `saved`.
- Update `assets/VisualCalendar.js::save()` to send `source` from `#message-textarea`, keep `this.entries` and `this.days` from the response and show server errors in `#visual-calendar-error`.
- Add the explicit failure handler, because the endpoint returns `{"error": ...}` while the shared `Response.showError` reads `responseJSON.message` (otherwise the real message is lost).
- Run `php -l` in the container and `npm run dev`; verify with the sample JSON and an invalid key that nothing is written on error.

### Step 5: Add the per-day loop that finds days needing a group count
The save endpoint iterates over every day, groups the users by value and returns `adjustments` and `warnings`.

- Create `src/Utils/VisualCalendarDayAnalyzer.php` with `groupByValue()` and `analyze()` (Topic: `count / ColleaguesPerGroup`, nearest integer, report when the difference is more than 0.1; `other`: nothing; unusable data: warning).
- Add `tests/Utils/VisualCalendarDayAnalyzerTest.php` with the cases listed under Testing and run it in the `apache-with-php` container.
- `tests/Utils/` does not exist yet; create it with the tests (the repository already has PHPUnit configured via `phpunit.dist.xml`).
- In `ToolController::saveVisualCalendarMapping()`: load the referenced Topics indexed by id, add the `foreach ($days ...)` loop calling the private `processDay()`, and return `adjustments` and `warnings`. This happens after validation and after the mapping file is written.
- Extract the shared `topicLabel()` helper and use it in `message()` too.
- Run `php -l` in the container and check with sample data that the response contains the expected rows.

### Step 6: Show the adjustments in a result table
After "Spara" the page shows a table with week+weekday, Topic and an editable, prefilled number of groups.

- Add `#visual-calendar-result-table` (header Vecka/dag, Ämne, Antal grupper, hidden until used) and a warnings container to `templates/admin/tools/convert_visual_calendar.html.twig`.
- In `assets/VisualCalendar.js::save()` success handler call a new `renderResult(response.adjustments, response.warnings)`: replace the rows, put `label` in column 1 (with `title` = date), `topic` in column 2 and a text `<input>` prefilled with `suggested` in column 3 (via `.text()`/`.val()`); show "Inga avvikelser" for an empty list and the warnings in an `alert-warning`.
- Clear the result table when "Läs in" is pressed again.
- Run `npm run dev` and verify with a jsdom check or manual run using a response with escape-prone topic names.

### Step 7: Persist the visits to the database
A separate button at the bottom of the page creates the visits from the parsed days, the mapping and the (possibly edited) numbers in the result table.

- New `src/Utils/VisualCalendarVisitPlanner.php` with `planDay(Carbon $date, array $assignments, array $mapping, array $topicsById, array $overrides, array &$warnings): array`. It groups the day's users by value (reusing `VisualCalendarDayAnalyzer::groupByValue()`), skips `other`, and returns one row per topic: `date`, `topic_id`, `nr_of_visits`, `user_ids`.
  - Overrides are keyed `"Y-m-d|topicId"`; when an override exists it is used instead of `round(count / ColleaguesPerGroup)` and is clamped to `>= 0`. An override also works when `ColleaguesPerGroup` is missing.
  - Missing mapping, unknown topic and missing `ColleaguesPerGroup` produce warnings (same messages as the analyzer) and no row.
- New endpoint `POST /admin/convert-visual-calendar/persist` (`ToolController::persistVisualCalendarVisits()`), field `mapping`, `source` and `overrides` (JSON object keyed `"date|topicId"`). It re-parses the source server-side, plans each day, then creates `nr_of_visits` `Visit`s per row with `Date = day`, `Topic = topic` and all users of that category added via `Visit::addColleague()`, persists them and flushes. Returns `created` and `warnings`.
- Mapping and source parsing were extracted into `parseMappingPayload()` / `parseSourcePayload()` so the save and the persist endpoints share the same validation (400 before anything is written).
- Template: `#visual-calendar-persist-button` ("Spara besök") at the bottom of the page, always visible.
- `assets/VisualCalendar.js`: result rows carry `data-date` and `data-topic-id`, the number input has class `nr-of-visits-input`; new `collectOverrides()`, `renderWarnings()` and `persist()` methods. `persist()` posts the current mapping, the source and the overrides (taken from the result table, if any), shows the created count, disables the button while running and re-enables it on error. Wired in `assets/admin.js`. Because the endpoint re-parses the source, "Spara" is not required first; editing the table before persisting just adds overrides.
- `tests/Utils/VisualCalendarVisitPlannerTest.php` covers rounding, override precedence (also with a missing `ColleaguesPerGroup`), clamping of a negative override, skipped `other` values and the warnings.
- Important: `range(1, 0)` in PHP yields `[1, 0]`, so the visit loop must be a `for` loop guarded by `nr_of_visits > 0`.
- The table values are only client state: overrides are read from the result table if it was rendered, otherwise the server calculates the numbers. Pressing "Spara besök" twice creates duplicate visits; there is no de-duplication yet.
- The integration test boots the kernel and calls the controller directly (no routing/security), drops and recreates the test schema and checks the persisted `Visit` rows and their colleagues. Running it exposed the pre-existing `Criteria::orderBy()` deprecation in `Filterable::addMultipleOrders()`, which now passes `Order` enums.
### Step 8: Export the "Other" categories as a calendar CSV
A separate button at the bottom of the page downloads a CSV file with one all-day event per "other" category and day.

- New `src/Utils/VisualCalendarOtherEventCollector.php`:
  - `collect(Carbon $date, array $assignments, array $mapping, array $usersById, array &$warnings): array` groups the day's users by value (reusing `VisualCalendarDayAnalyzer::groupByValue()`) and returns one row per value mapped to `other`. The subject is `[` + the users' `$AcronymLetter` joined with `+` + `]` + a space + the editable text from the mapping, e.g. `[F+P+MK] Utflykt`. The acronym order follows the order of the day's assignments.
  - The remaining columns are the date (`Y-m-d`) as both start and end date, `08:00`, `16:30`, `FALSE`, and two empty strings.
  - Missing mapping entries and missing users produce warnings and no row; values mapped to a `topic` are skipped without a warning. Categories whose editable text in the first table is empty or consists only of whitespace (after `trim()`) are skipped silently as well.
  - `toCsv(array $rows): string` writes the header `Subject,Start Date,Start Time,End Date,End Time,All Day Event,Description,Location` followed by one line per row, with `\n` line endings. Fields are quoted only when they contain a comma, a double quote or a line break (so `fputcsv` is not used: it also quotes fields containing spaces and would change the header).
- New endpoint `POST /admin/convert-visual-calendar/other-csv` (`ToolController::downloadVisualCalendarOtherCsv()`), field `mapping` and `source`. It re-parses and validates both payloads (400 with `error` on failure), loads the referenced users once and returns `filename` (`other-categories.csv`), `csv` and `warnings` as JSON. The JS turns the string into a Blob and downloads it, so the `{error: ...}` failure handler from Step 4 keeps working instead of the browser navigating to a raw error page.
- Template: `#visual-calendar-other-csv-button` ("Ladda ner kalender (Other)") below the persist button.
- `assets/VisualCalendar.js`: new `downloadOtherCsv()` (refuses when the table has not been parsed yet, posts the current mapping and source, shows warnings and errors inline) and `download(filename, csv)` (Blob + temporary `<a download>` + `URL.createObjectURL`/`revokeObjectURL`). Wired in `assets/admin.js`.
- Tests: `tests/Utils/VisualCalendarOtherEventCollectorTest.php` covers the row shape, the acronym order, skipped topics, warnings, skipped empty/whitespace-only texts and the exact CSV header/quoting; `tests/Controller/VisualCalendarOtherCsvTest.php` covers the endpoint output, the header-only CSV for topic-only data and the 400 on an invalid source.

### Step 9: Save the pluppkalender status as a JSON file
A separate button at the bottom of the page writes the parsed calendar into `data/pluppkalender/<current day and time>.json`.

- New `src/Utils/VisualCalendarStatusExporter.php`:
  - `buildRows(array $days, array $mapping, array &$warnings): array` turns every day assignment into a row `[date (Y-m-d), user id, {topic: id} | {other: text}]`. The mapping decides which of the two objects is written; values without a mapping (or with an invalid type) produce a warning and no row.
  - `toJson(array $rows): string` writes a compact JSON array (one line + `\n`), e.g. `[["2026-05-03",255,{"topic":14}],["2026-04-01",232,{"other":"Teambuilding"}]]`.
- New endpoint `POST /admin/convert-visual-calendar/save-status` (`ToolController::saveVisualCalendarStatus()`), fields `mapping` and `source`. It validates both payloads (400 with `error` on failure or when there are no days), builds the rows, writes the file to `$settings->getProjectDir() . '/data/pluppkalender/' . Carbon::now()->format('Y-m-d_H-i-s') . '.json'` (the directory is created automatically) and returns `filename`, `rows` and `warnings`.
- The filename contains the current day plus hours, minutes and seconds (`2026-12-10_21-54-12.json`), so saving several times a day creates one file per save. `/data/pluppkalender/` is git-ignored.
- Template: `#visual-calendar-status-button` ("Spara pluppkalenderns status") in the button group.
- `assets/VisualCalendar.js`: new `saveStatus()` posts the current mapping and source, shows the warnings and a success toast with the filename; errors are shown inline. Wired in `assets/admin.js`.
- Tests: `tests/Utils/VisualCalendarStatusExporterTest.php` covers the row/JSON shape and the missing-mapping warning; `tests/Controller/VisualCalendarStatusSaveTest.php` checks the endpoint response, the written file content and the 400 on an empty source (and removes the file afterwards).

### Step 10: Diff the pasted calendar against the latest saved status
A separate button at the bottom of the page compares the pasted calendar to the newest file in `data/pluppkalender` and shows what changed per date and person.

- New `src/Utils/VisualCalendarStatusDiffer.php`: `diff(array $currentRows, array $previousRows): array` indexes both row lists as `[date][user id] => state` (same row shape as the status file) and reports one change per date/user: `type` is `added` (only in the current data), `removed` (only in the previous data) or `changed` (same user, different state). Unchanged pairs and malformed rows are skipped.
  - Only dates present in the current rows are compared; dates that exist only in the previous file are ignored, because the textarea is allowed to hold a subset of the calendar. The current data is the newer one.
  - Changes are sorted by date and user id.
- New endpoint `POST /admin/convert-visual-calendar/diff` (`ToolController::diffVisualCalendarStatus()`), fields `mapping` and `source`. It re-parses both payloads (400 with `error` on failure or when there are no days), picks the newest `*.json` in `data/pluppkalender` (filename order, i.e. `Y-m-d_H-i-s.json`), 400 when no file exists or it cannot be read, builds the current rows with `VisualCalendarStatusExporter::buildRows()` and runs the differ.
  - Each change is enriched for display: `label` (`v<week> <weekday>`, via the new `VisualCalendarDayAnalyzer::dateLabel()`), `user` (`FullName`, or `#<id>` plus a warning), and `from`/`to` resolved to the topic's `ShortName` or the `other` text (`null` when the user is absent). Topics from both the current mapping and the previous file are loaded, so a topic removed from the mapping still resolves.
  - Returns `filename`, `changes`, `count` and `warnings`.
- Template: `#visual-calendar-diff-button` ("Jämför med senaste status") in the button group, plus `#visual-calendar-diff-title` (shows "Skillnader mot <filename>"), `#visual-calendar-diff-table` (Datum, Person, Ändring, Från, Till) and `#visual-calendar-diff-note` ("Inga skillnader").
- `assets/VisualCalendar.js`: new `diffStatus()` (refuses when the calendar has not been parsed yet, posts the current mapping and source, shows warnings/errors inline) and `renderDiff(filename, changes)` (type labels `Tillagd`/`Borttagen`/`Ändrad`, `–` for a missing side, date cell `title` = `Y-m-d`); `clearDiff()` hides the block and is also called by `parse()`. Wired in `assets/admin.js`.
- Tests: `tests/Utils/VisualCalendarStatusDifferTest.php` covers added/removed/changed, unchanged rows, ignored previous-only dates, an empty current data set and malformed previous rows; `tests/Controller/VisualCalendarStatusDiffTest.php` writes a status file, checks the endpoint's added/removed/changed output (including topic labels and user names) and the 400 for an invalid or empty source.
