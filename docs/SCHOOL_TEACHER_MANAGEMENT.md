# School teacher management

School administrators at `/dashboard/school/teachers` use the same directory, full profile, edit form, PDF preview and PDF download screens as zonal administrators. They can add, view, update and remove teachers assigned to their own school. Removal uses the existing confirmation dialog.

The directory offers search by name, NIC, mobile, personal/pay-sheet file number and school name, plus quick filters for gender, principals, retirement, primary education and eight years at the current school. Advanced filters include position, service, grade/class, retirement timeline, appointment subject, first teaching subject, years at school, gender, appointment medium and attachment/release status. Division and school selection are hidden for school administrators because their school is fixed.

The directory loads all teachers in the assigned school so instant filters cover every record. Filtered exports send the visible teacher IDs and apply the authenticated school scope again on the server. An empty selection exports no teachers; the UI prevents starting an export with zero visible rows.

Profile, edit, update and remove routes resolve teachers through the authenticated school. Posted school IDs and census numbers cannot move a teacher: create/update force the assigned school on the server. School selection is disabled in the shared form; attachment destinations remain available. Creation and updates run in transactions and maintain linked account details and audit records. Removal protects the signed-in administrator's own profile and privileged or differently assigned linked accounts.

School updates reuse the existing teacher field mapping so qualifications, service history, subjects, periods, contact details and attachment information behave consistently with zonal editing. Zonal and super-administrator routes retain their existing scope.

No database migration is required. Deploy the shared teacher views/form, routes, zonal controller and school controller together. Tests cover full profile creation/update/removal, route/link rendering, complete-school filtering, export scoping, forged assignments, unassigned users, teacher-role restrictions and protected linked accounts. Verify production screens through read-only requests; never create synthetic teacher records on the live site.
