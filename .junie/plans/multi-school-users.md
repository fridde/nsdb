---
sessionId: session-261124-104136-hkud
---

# Requirements

### Overview & Goals
A user keeps one **primary school** (`User::$School`) and can additionally belong to **extra schools**. Extra schools give the same access as the primary one. The user can switch between schools in the UI. The old settings-based workaround `users_with_access_to_multiple_schools` is removed.

### Scope
**In scope**
- New ManyToMany `ExtraSchools` on `User`, plus a migration.
- One-off move of existing settings entries into the new relation.
- Access checks (voter, approval, same-school checks) that respect all of a user's schools.
- Listing a user on every school page they belong to.
- School switcher in the header.
- Editing extra schools in the admin (EasyAdmin `UserCrudController`).
- Removing all legacy multi-access code.

**Out of scope**
- Replacing `User::$School` with a pure ManyToMany. This was rejected because it would touch every `->School` usage.
- Changing registration. Users still pick one school.
- Mails keep using the primary school.

### Functional Requirements
- A user with extra schools can open `/skola/{school}` for the primary school and for each extra school, and gets no access to other schools.
- Users who are not super admins cannot view or edit other schools' data.
- A user appears in the user list of every school they belong to.
- A school admin can approve or reject pending users of any school they share with that user.
- Users with several schools see a school dropdown in the header. Users with one school see no change.
- Login and the index redirect still go to the primary school.

# Technical Design

### Current Implementation
- `src/Entity/User.php` has `#[ORM\ManyToOne(inversedBy: "Users")] public School $School`, plus `hasSameSchoolAs()` and `__toString()`.
- `src/Entity/School.php` has the inverse `OneToMany $Users` and `addUser()`.
- `src/Security/Voter/SameSchoolVoter.php::hasRightSchool()` compares everything against `$user->School`.
- `DataApiController` (`updateSingleEntity`, around line 74) uses `hasSameSchoolAs`.
- `AdminApiController::approveUser` compares `$user->School->id` with the submitter's school id.
- `UserRepository::hasSchool()` filters with `addAndFilter('School', $school)`. It is used by `SchoolPageController` to list school users.
- `SchoolPageController::schoolOverview` supplies `requested_school`. `templates/header.html.twig` uses `requested_school ?? app.user.School`.
- `IndexController` redirects to `$user->School`.
- Legacy multi-access, stored in the settings key `users_with_access_to_multiple_schools` and never used for access checks:
  - `AdminApiController::saveMultiAccessUser` (`/api/save-multi-access-user/{user}`)
  - `ToolController` (line ~322)
  - the section in `templates/admin/tools/extra_settings.html.twig`
  - `Edit.addMultiAccessUser`, `Update.saveMultiAccessUserSchools` and their handlers in `assets/admin.js`
  - the entry in `config/editable_settings.yaml`

### Key Decisions
- **Primary plus extra schools.** `School` stays as it is, so the many existing `->School` reads (mails, redirect, registration, `__toString`) keep working.
- **Unidirectional ManyToMany.** There is no inverse on `School`, to avoid keeping two sides in sync.
- **Central helpers on `User`.** All access logic goes through them, so the voter and controllers don't re-implement it.
- **Active school comes from the URL.** It defaults to the primary school, which `requested_school` and `IndexController` already do. The switcher is a list of links to `school_overview`.

### Data Models / Contracts
```php
// User
#[ORM\ManyToMany(targetEntity: School::class)]
#[ORM\JoinTable(name: 'user_extra_schools')]
protected Collection $ExtraSchools;   // init in __construct as ExtendedCollection

public array $Schools { get => [$this->School, ...$this->ExtraSchools->toArray()]; } // virtual, primary first
public function hasAccessToSchool(School $s): bool;   // any of Schools equals $s
public function hasSameSchoolAs(self $other): bool;   // any school in common (replaces primary-only compare)
public function addExtraSchool(School $s): void;      // ignores the primary school and duplicates
public function removeExtraSchool(School $s): void;
```
```php
// SameSchoolVoter::hasRightSchool
School => $user->hasAccessToSchool($subject)
User   => $subject->hasSameSchoolAs($user)
Visit  => $subject->Group && $user->hasAccessToSchool($subject->Group->School)
Group  => $user->hasAccessToSchool($subject->School)
```

### Proposed Changes
1. **Entity and migration**
   - Add `ExtraSchools` and the helpers to `User`.
   - Generate a Doctrine migration in `migrations/` that creates the join table `user_extra_schools` with two foreign keys.
   - Run `doctrine:schema:validate`.
2. **Data migration**
   - Add a one-off migration or throwaway console command that reads the legacy settings value (`Settings::get('users_with_access_to_multiple_schools')`, a map of userId to school ids) and fills `ExtraSchools`.
   - Skip entries equal to the primary school.
   - Delete the command afterwards.
   - Check where `Settings` persists, so the old key can also be cleaned from stored data.
3. **Access logic**
   - Update `SameSchoolVoter::hasRightSchool` as shown in the contracts section.
   - In `AdminApiController::approveUser`, replace the `$user->School->id !== $schoolId` check with `!$submittingUser->hasSameSchoolAs($user)`.
   - `DataApiController` needs no change, because it goes through `hasSameSchoolAs`.
4. **User lists**
   - Extend `UserRepository::hasSchool()` so it matches the primary school OR extra-school membership (`:school MEMBER OF u.ExtraSchools`).
   - Check how `addAndFilter` and `getMatching` are built. If they are `Criteria`-based, `MEMBER OF` is not supported, so `hasSchool` has to use a QueryBuilder or a join.
   - `SchoolPageController::schoolOverview` and `UserRepository` line ~40 use it.
5. **Switcher and admin UI**
   - In `templates/header.html.twig`, when `app.user.Schools|length > 1`, render a dropdown of links to `path('school_overview', {school: s.id})`, with the current `school` highlighted.
   - In `UserCrudController::configureFields`, add `AssociationField::new('ExtraSchools')` so super admins can edit it. Optionally add a filter.
   - Show `ExtraSchools` in user detail views if needed.
6. **Remove legacy code**
   - `AdminApiController::saveMultiAccessUser`.
   - The `users_with_access_to_multiple_schools` assignment in `ToolController` (~line 322).
   - The multi-access section in `extra_settings.html.twig`.
   - `Edit.addMultiAccessUser`, `Update.saveMultiAccessUserSchools` and their two handlers in `assets/admin.js`.
   - The entry in `config/editable_settings.yaml`.
   - Check whether the `users` and `schools` data passed to the extra-settings page is still needed.
   - Rebuild assets with `npm run build` if that is how this repo does it.

### Architecture Diagram
```mermaid
graph LR
  U[User] -->|ManyToOne| P[School primary]
  U -->|ManyToMany| E[School extra]
  V[SameSchoolVoter] --> H[User::hasAccessToSchool]
  A[approveUser] --> S[User::hasSameSchoolAs]
  R[UserRepository::hasSchool] --> U
  H --> U
  S --> U
  HD[header switcher] --> U
```

### Risks
- **Missed `->School` reads that affect authorization.** The grep found only the voter, `DataApiController` and `approveUser`. Everything else is display or redirect and is fine with the primary school.
- **`hasSchool` with Criteria.** See change 4.
- **Primary also in extra.** `addExtraSchool` ignores it, so a user is never listed twice. `hasSchool` should return distinct users.
- **Deleting a school.** Check the join table's `onDelete: CASCADE`.
- **Data loss.** Run the settings-to-relation migration before deleting the legacy settings code.

# Testing

### Validation Approach
- Run `php -l` on changed PHP files.
- Run `php bin/console doctrine:schema:validate` and `doctrine:migrations:migrate --dry-run`.
- Run `php bin/console debug:router` to confirm that `/api/save-multi-access-user` is gone and `school_overview` remains.
- Run the existing PHPUnit tests under `tests/`, if present.

### Key Scenarios
- Voter: a user with primary school A and extra school B gets view/edit on groups, visits and users of A and B, and is denied for C. A super admin is always allowed.
- `hasSameSchoolAs`: true when any school is shared, false otherwise.
- `UserRepository::hasSchool(B)` returns users whose primary school is B and users who have B as an extra school, with no duplicates.
- `approveUser`: a school admin can approve a user who shares one of their extra schools.
- Migration: the legacy settings map ends up as join-table rows.

### Edge Cases
- Extra school equal to the primary school is ignored.
- A user with no extra schools behaves exactly as before.
- The header shows no switcher for single-school users.

### Test Changes
Add unit tests for the `User` helpers and `SameSchoolVoter`. Add a repository test for `hasSchool` if an integration test setup exists.

# Delivery Steps

### ✓ Step 1: Add ExtraSchools relation to User with migration and data move
A user can hold extra schools in the database, and existing legacy settings are copied into it.

- Add the ManyToMany `ExtraSchools` (join table `user_extra_schools`) to `src/Entity/User.php`, initialised in `__construct`.
- Add `Schools`, `hasAccessToSchool`, `addExtraSchool` and `removeExtraSchool`.
- Change `hasSameSchoolAs` to check for any shared school.
- Generate a Doctrine migration in `migrations/` and run `doctrine:schema:validate`.
- Move the entries of `users_with_access_to_multiple_schools` into the relation with a one-off migration or command, then delete that command.
- Add unit tests for the `User` helpers.

### ✓ Step 2: Make access checks and user lists respect all schools
Authorization and school pages treat primary and extra schools equally.

- Update `SameSchoolVoter::hasRightSchool` to use `hasAccessToSchool` / `hasSameSchoolAs` for the School, Visit, Group and User subjects.
- Update `AdminApiController::approveUser` to use `hasSameSchoolAs` instead of comparing primary school ids.
- Extend `UserRepository::hasSchool` to include extra-school members, without duplicates.
- Check `SchoolPageController` and `UserRepository` line ~40 against the new behaviour.
- Add voter and repository tests.

### ✓ Step 3: Add school switcher and admin editing of extra schools
Multi-school users can switch schools, and super admins can assign extra schools.

- Add a school dropdown to `templates/header.html.twig`. It is shown only when the user has more than one school, links to `school_overview`, and highlights the current school.
- Add `AssociationField::new('ExtraSchools')` to `src/Controller/Admin/UserCrudController.php`.
- Leave `IndexController` redirecting to the primary school.

### ✓ Step 4: Remove legacy multi-access settings code
No code or config for `users_with_access_to_multiple_schools` remains.

- Delete `AdminApiController::saveMultiAccessUser`.
- Remove the `users_with_access_to_multiple_schools` assignment in `ToolController` (~line 322).
- Remove the multi-access section from `templates/admin/tools/extra_settings.html.twig`.
- Remove `Edit.addMultiAccessUser` and `Update.saveMultiAccessUserSchools`, plus their handlers in `assets/admin.js`.
- Remove the entry from `config/editable_settings.yaml` and clean the stored setting.
- Verify with `php -l`, `debug:router`, a search for leftover references, and an asset rebuild.