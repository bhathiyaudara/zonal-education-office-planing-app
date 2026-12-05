# Student overview enrollment totals

The zonal student overview and grade-enrollment CSV default to the current calendar year, matching school-admin student-count saves. The academic-year selector can display any recorded year or the historical 2025 census.

Both screens use `StudentCensusService::enrollmentSnapshot` for each active school. Saved rows for the selected year are authoritative, including zeroes and partially completed submissions. They are never mixed with another year's rows or filled from a historical census. Without a saved submission, the 2025 JSON census is available only when 2025 is explicitly selected. Other missing years show Not yet reported.

Grade labels such as `1` and `Grade 1` are normalized. If both exist, the most recently updated row wins instead of being counted twice. Grades outside the school's configured range are excluded. Special Education is counted separately and included in overall totals. Primary, secondary and collegiate cards and class counts are computed from the same grade rows used in the school table and CSV.

Each school row displays its source, and the page shows data coverage for the selected year. Existing O/L, A/L, stream and Pirivena census panels retain their original dataset behavior and are identified as separate from current enrollment data. No student submissions or database schema are changed by this correction.

Regression tests save counts through the school-admin endpoint, then verify the zonal overview and CSV, historical-year selection, partial submissions, true zeroes, normalized grade duplicates, configured grade ranges and Special Education.

The main dashboard for zonal and super administrators uses the same active-school enrollment snapshots. Its student card identifies the academic year and reporting coverage and links to the matching overview. The enrollment table footer totals each grade, section, gender, class count and overall enrollment for the schools matching the current search, division and grade-range filters. Footer columns follow Summary, Detailed and All views.
