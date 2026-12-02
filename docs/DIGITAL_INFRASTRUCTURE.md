# School digital infrastructure

Zonal administrators use **Manage Schools → Digital Infrastructure** at `/dashboard/zonal/digital-infrastructure`. They can collect or update any school's report. School administrators use **School Management → Digital Infrastructure** at `/dashboard/school/digital-infrastructure` and can update only their assigned school.

## Collection

Each school has one current report. The form starts with devices and equipment; it omits the division/type/grade strip, reporting-status strip, and report-details section. Each save automatically records today's date and the signed-in user's name, alongside its before/after values and actor in the audit log. Previously collected student counts remain stored, but are no longer collected by this form. Concurrent edits are rejected rather than silently overwriting a newer report.

The form captures:

- One flat item list: desktop system units, laptops, all-in-ones, tablets, smartboards without OPS (Android or another OS), smartboards with an OPS computer, projectors, desktop monitors, keyboards, mice, UPS units, printers, scanners, headsets, and other equipment. Every item has working, faulty, repair/replacement, and additional required counts. Other equipment excludes anything counted in another row; describe it in remarks.
- Device sufficiency, computer lab availability/usability, whether a lab is required, room readiness, and estimated repair cost in LKR.
- Working/faulty smart classrooms, teaching classrooms, learning classrooms, Idea Hub availability, maintenance workshops during and before the survey year, and last maintenance date.
- Idea Hub equipment by classroom role: delivery classrooms record smartboards, cameras, access points, network switches and Idea Share keys; receiving classrooms record smartboards, cameras and access points. Each item collects Working, Not working, To repair / replace, and Additional needed (32 answers across eight classroom/item pairs). Selecting Yes requires every condition count, using 0 for absent items, and at least one owned board. Repair counts cannot exceed not-working stock. Additional needs require an insufficient-equipment answer. Each Idea Hub board condition must also be included in the matching main smartboard inventory count; these role counts do not add extra devices to that total.
- Internet status, up to ten connections with type/provider/allowance/monthly fee/speed, and wired LAN/Wi-Fi availability and working status.
- Priority needs and remarks.

Zero means a verified absence. Equipment counts start at zero and must be reviewed before submission. On the zonal overview, a school without a saved report is **Not yet reported**; it is never included in zero-device, missing-smartboard, lab-need, or connectivity-need counts.

Repair/replacement counts are a subset of faulty stock. Additional required counts describe new equipment beyond the existing stock, and require an insufficient-device assessment. Each unit must be counted once: desktop system units and monitors have separate rows. An Idea Hub board goes in the appropriate smartboard row. A board with both Android and OPS is counted only in the OPS row; its integrated OPS computer is not an additional desktop system unit.

Older combined printer/scanner and unclassified smartboard counts remain stored under their original inventory keys. If nonzero, the form displays those answers with instructions to move them into the separate rows and set the previous count to zero. Empty legacy rows are hidden. No historical totals are guessed or discarded. Both new smartboard types and any remaining unclassified boards count in smartboard filters, dashboard totals and exports.

## Filters and exports

The overview combines school/census search, division, school type, grade range, and optional inactive schools with these infrastructure filters:

- No smartboards; no digital devices; insufficient devices; computer lab required.
- No working smartboard, faulty smartboards, exactly one working board, or multiple working boards.
- No working digital devices; no computer lab; no active internet; fibre connection; not yet reported.

“No digital devices” includes working and faulty desktop system units, laptops, all-in-ones, tablets, both smartboard types, unclassified legacy smartboards and projectors. Component and accessory counts are excluded from this metric to avoid treating monitors as complete computers. The collection form presents all items in one list. “No working devices” is a separate filter. “No active internet” includes no connection and installed-but-inactive connections; intermittent and unassessed connections are distinct statuses.

The overview replaces the grade-range summary with **Equipment & investment priorities**. Twelve linked school-priority cards cover reporting, absent/insufficient devices, labs, repairs, new equipment requests, Idea Hub facilities/requests and connectivity problems. Card counts use the selected school, division, type, grade, active-school and equipment/request selection, before the chosen infrastructure need; clicking a card switches that need.

The planning section, school list and detailed CSV all apply every selected filter. Equipment focus selects schools owning or requesting that item. “Only schools requesting additional equipment” can intersect any infrastructure need; item-level View schools links preserve the current need and school context. Planning metrics cover all matching result pages, not just the displayed page.

Six planning cards show working complete digital devices, inventory repair units, additional inventory units requested, recorded lab-room repair estimates for schools requiring labs, recorded fees across installed internet connections and counted Idea Hub boards. Cost cards state how many schools/connections supplied amounts; missing costs remain unknown. Inventory quantity cards respect the equipment focus; complete-device and cost cards describe the matching schools as a whole.

Item-by-item inventory and delivery/receiving Idea Hub tables show working, faulty, repair and additional-needed totals plus assessment coverage. Idea Hub tables also retain historical owned totals. Uncollected conditions display a dash, never a guessed zero. Idea Hub boards already appear in the main smartboard inventory; these tables must not be added together.

The school directory, inventory priorities and Idea Hub needs use labeled record cards below 1600px and fixed-layout wrapping tables on wider screens. Every field remains visible without horizontal table scrolling. Table/row/header semantics are retained for assistive technology, and card values carry their column labels. Planning cost cards stack on phones so recorded amounts have room to wrap.

The detailed UTF-8 CSV includes all collected fields and connection details as JSON. Unreported schools have blank equipment values. The Export grade summary button is removed; only Export school data appears in the interface. Existing summary-format URLs remain supported for compatibility. User-entered formula-like strings are escaped in CSV output.

Reference workbook rows and screenshot sample values are not imported as school submissions. School staff must verify and enter their own current data.

### Ministry reference fields

The device inventory's **Working**, **Not working**, and **To repair / replace** columns cover the reference's work, damaged, and repair counts, including system units, monitors, keyboards, UPS, mice, laptops, all-in-ones and tablets. **Other equipment → Not working** records damaged other equipment.

Computer lab, LAN and Wi-Fi choices combine availability and condition: “Yes — available and working/usable”, “Yes — available but not working/unusable”, or “No”. LAN/Wi-Fi can also be unassessed. Internet status distinguishes absence, installed but inactive, intermittent and active service; connection count is the number of connection rows. Each row records its type, allowance and monthly fee.

Smart classroom and smartboard availability and totals are calculated from working plus faulty counts, shown in the form, and exported explicitly. This avoids contradictory Yes/No answers and inventory totals. The detailed CSV also exports separate availability/working answers for LAN and Wi-Fi, computer lab availability and internet facility availability.

The extension migration adds nullable historical-maintenance and classroom counts without changing existing submissions. They remain blank in older reports until reviewed and saved. Newly introduced other-equipment counts also export blank for older reports until collected.

Idea Hub equipment is a separate nullable JSON answer. Owned totals use Working + Not working, excluding repair subsets and additional requirements. Existing Yes/unknown reports show uncollected board counts as “Not counted”; No reports show 0. The zonal directory shows total, delivery and receiving owned boards. Detailed CSV exports each item's owned total and four condition counts. Previous total-only submissions still display/export their original totals, with blank condition counts and a prompt to enter the breakdown; no working/faulty split is inferred. Saving replaces those totals with the verified breakdown and preserves previous answers in the audit log. No schema migration is needed for this condition expansion. Changing Idea Hub availability to No or Not assessed clears its current equipment answers; the previous answers remain in the audit log.

## Installation and deployment

1. Back up the existing modified files and database before deployment.
2. Upload `database/migrations/2026_12_02_000000_create_school_digital_infrastructure_table.php` and run only this additive migration:

   ```sh
   php artisan migrate --force --path=database/migrations/2026_12_02_000000_create_school_digital_infrastructure_table.php
   ```

3. Deploy the model, request, controller, two view components, two digital views, School relationship, dashboard layout, routes, and sidebar together. Create new parent directories where needed.
4. Run `npm ci` and `npm run build`. Upload generated assets before `public/build/manifest.json`. Retain older asset files during the switch.
5. If route/view caches are enabled, refresh them using the application's normal deployment process (`php artisan route:clear` and `php artisan view:clear` before rebuilding caches).
6. Verify the zonal overview, one collection form, all four primary filters, and both CSV exports. Verify school users cannot access another school's report. Do not create synthetic submissions in production.

Rollback restores the backed-up routes, sidebar, School model, layout, and manifest. Retain the new table to preserve any collected reports; do not drop a populated table as part of a code rollback.

For installations with the original module already deployed, run the additive extension before uploading its updated model, request, controller and edit view:

```sh
php artisan migrate --force --path=database/migrations/2026_12_02_000001_extend_digital_infrastructure_details.php
```

Fresh installations run both migrations in order. Retain extension columns on rollback to preserve collected answers.

The Idea Hub equipment extension also requires this additive migration before uploading its model, request, controller and views:

```sh
php artisan migrate --force --path=database/migrations/2026_12_02_000002_add_idea_hub_equipment.php
```

Fresh installations run all three migrations in filename order. Retain the JSON column during code rollback.

## Verification

```sh
php vendor/phpunit/phpunit/phpunit
npm run build
```

`DigitalInfrastructureTest` covers report creation/update and audit, school ownership, guest/teacher restrictions, concurrency, validation and preserved inputs, all infrastructure filters, filtered CSVs, grade summaries, and blank-versus-zero reporting.
