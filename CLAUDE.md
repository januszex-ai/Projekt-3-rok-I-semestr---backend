# CLAUDE.md — MENEL backend

REST API for **MENEL**, a platform where residents of Legnica report urban infrastructure faults and city staff handle them.
Team university project (PPSI2 + PIG + WDZPD). Org: `januszex-ai`. This repo: `Projekt-3-rok-I-semestr---backend`.
Sibling repos: `Projekt-3-rok-I-semestr---frontend` (React SPA), `Projekt-3-rok-I-semestr--docs` (epics, user stories, ADRs, reports).

Read this file fully before every task. If anything here conflicts with an issue, **stop and ask** — do not pick silently.

---

## 1. Sources of truth (in this order)

1. The issue you are working on (`B### | ...`) — scope, acceptance criteria, comments.
2. This file.
3. Current code on `develop` (integration branch; `main` = reviewed releases).
4. ADRs and the ERD in the docs repo (`zaliczenie/`).
5. Miro board / `board.md` — **outdated plan, not a spec**. It still says PostgreSQL/PostGIS, MinIO, Laravel 11, Bearer tokens, contractors. All of that was dropped. Never implement anything from Miro that is not in an issue.

Fixed stack (ADR): **Laravel 13, PHP 8.4 (Docker), MySQL 8.4, Sanctum SPA cookie auth, Scramble (OpenAPI), PHPUnit 12, Pint, Mailpit, database queue, local `public` disk for photos.**
Not in this project: PostGIS, MinIO/S3, Redis, Pest, Bearer/personal access tokens for the SPA, a contractor role, report editing/withdrawal, moderation, street ranking.

---

## 2. Environment — Docker only

Never install PHP/Composer on the host. Never run the Laravel Boost `curl … php.new` bootstrap. Everything runs in the `app` container:

```bash
docker compose up -d                                   # start (app, nginx, mysql [+ mailpit, queue once B013 is merged])
docker compose exec -T app php artisan test            # all tests
docker compose exec -T app php artisan test --filter=ReportSubmissionTest
docker compose exec -T app ./vendor/bin/pint --dirty   # format changed files
docker compose exec -T app ./vendor/bin/pint --test    # must pass before PR
docker compose exec -T app php artisan migrate:fresh --seed
docker compose exec -T app php artisan route:list --path=api/v1
docker compose exec -T app composer require <pkg>      # only when the issue names the package
```

API: `http://localhost:8000/api/v1/...` · OpenAPI UI (after B081): `http://localhost:8000/docs/api`.

Forbidden: `docker compose down -v` (deletes the DB volume), reading or committing `.env`.

---

## 3. Workflow for one issue

If the `/menel-workflow` skill is available, follow it; this file adds the backend rules. Short version:

1. **Preflight:** `git status --porcelain` is empty, `gh auth status` OK, `docker compose ps` shows running containers. Otherwise stop and ask.
2. **Read:** `gh issue view <N> --comments`. Also read the parent user story in the docs repo
   (`gh issue view <M> --repo januszex-ai/Projekt-3-rok-I-semestr--docs`) for context.
   Write down the "Scope of work" + "Acceptance criteria" checklist — that is the whole scope, nothing more.
3. **Check dependencies:** every `B###` listed under "Dependencies" must already be merged into `develop` (`gh pr list --base develop --state merged --search "B0xx in:title"`) or `main`. If not → skip and report.
4. **Assign:** `gh issue edit <N> --add-assignee @me`. Never take an issue assigned to someone else.
5. **Branch from fresh `develop`** (integration branch): `git switch develop && git pull --ff-only && git switch -c B017/feature/health-check-v1`
   Format `<ID>/<type>/<2-5-words-kebab>`; ID from the title (`B017`), not the GitHub `#`. Types: `feature`, `fix`, `chore`, `docs`.
6. **Implement** only the scope (conventions in sections 4–8). Out-of-scope findings go to the final report, not into the code.
7. **Test** (section 9). New logic = new tests. Red after 3 fix attempts → push, open a **draft** PR describing the problem, stop.
8. **Commit** small logical commits, Conventional Commits in English: `feat: add report submission endpoint`. `git add <paths>` explicitly, never `git add -A`.
9. **PR into `develop`:** title `B017 - feat: move health check to /api/v1` (validated by CI), body = org template with `Closes #<GitHub number>`, "How to test" with exact commands, and every technical decision explained so any team member can defend it.
   `git push -u origin HEAD && gh pr create --base develop --title "..." --body-file /tmp/pr.md`, then `gh pr checks --watch`.
10. **Merge into `develop` yourself when CI is green:** `gh pr merge --squash --delete-branch`. Team review happens later on the release PR `develop` → `main` (`/menel-workflow release`), which only a human merges after approval. Never merge into `main`, never approve, never close issues manually. Go back to `develop`.

Everything written to GitHub (commits, PRs, issue comments) and code comments: **English**. User-facing strings (mail texts, status labels): **Polish**. Reports to the user: Polish.

---

## 4. Code structure

```
app/
  Enums/            ReportStatus, UserRole, PhotoType               (backed string enums)
  Http/
    Controllers/Api/V1/          public + resident endpoints
    Controllers/Api/V1/Staff/    officer + admin endpoints  (/api/v1/staff/...)
    Controllers/Api/V1/Admin/    admin-only endpoints        (/api/v1/admin/...)
    Requests/                    one FormRequest per write endpoint (Store…Request, Update…Request)
    Resources/                   API Resources (ReportResource, ReportMarkerResource, StaffReportResource, …)
    Middleware/EnsureUserHasRole.php   alias `role` → `role:officer,admin`
  Actions/          single-purpose domain operations, e.g. ChangeReportStatus, ResolveReport
  Services/         AuditLogger, ImageProcessor
  Policies/         ReportPolicy, CommentPolicy, UserPolicy, CategoryPolicy
  Events/ Listeners/ Notifications/ Mail/
  Models/ Casts/
config/menel.php    project constants (Legnica bbox, limits)
routes/api.php      everything under prefix `v1`
tests/Feature/Api/V1/...   tests/Unit/...
```

Rules:
- Controllers stay thin: validate (FormRequest) → authorize (Policy/`role` middleware) → call model/Action → return Resource.
- Logic used by more than one endpoint lives in an Action/Service, never copied between controllers.
- No raw SQL except spatial expressions (section 7). Use Eloquent relations and eager loading (`with`, `withCount`) — no N+1 in list endpoints.
- Write operations touching several tables run in `DB::transaction()`. Events that trigger mail/notifications are dispatched **after commit** (`ShouldDispatchAfterCommit` or `DB::afterCommit`).
- Typed properties and return types everywhere; `declare(strict_types=1)` not required. Follow Pint (Laravel preset).

---

## 5. API conventions

- Prefix `/api/v1`. Resource names plural, kebab-case (`/audit-logs`). Route model binding for `{report}`.
- **Responses:** always via API Resources → `{"data": ...}`. Lists use `->paginate()` (default 15, staff list 25) → `data`, `links`, `meta`. Unbounded map endpoints (`/reports?bbox`, heatmap) are not paginated but capped (500 / 5000).
- **Errors:** Laravel default JSON (already enabled in `bootstrap/app.php`): 422 `{message, errors:{field:[...]}}`, 401 unauthenticated, 403 forbidden, 404 not found. Business-rule violations (invalid status transition, upvote on resolved report) → **422** via `ValidationException::withMessages(['status' => '...'])`. Never return 200 with an error flag.
- **Status codes:** 201 + resource on create, 200 on update/read, 204 on delete/unfollow/logout.
- **Fields:** snake_case. Coordinates exposed as `lat` / `lng` (float, 7 decimals). Dates ISO 8601 (`toIso8601String()`, app timezone UTC). Enums as their string value (`"in_progress"`); add a Polish `status_label` only where the issue asks.
- Public resources never expose the author's e-mail. Staff resources may (B078).
- Validation messages may stay in English (frontend maps them); mail and notification texts in Polish.

---

## 6. Domain model

### Roles (`App\Enums\UserRole`, column `users.role`)
| Value | Who | Can |
|---|---|---|
| `resident` (default) | Użytkownik | report, upvote, follow, browse map and stats |
| `officer` | Pracownik urzędu | + staff list, change status, assign, comment, resolve with photo |
| `admin` | Administrator | + users, categories, audit log, heatmap |

`User::isStaff()` = officer or admin. Inactive users (`is_active = false`) cannot log in and get 403.

### Report statuses (`App\Enums\ReportStatus`) — the only allowed transitions
```
submitted ──► accepted ──► assigned ──► in_progress ──► resolved
    │             │
    └──► rejected ◄┘          (rejected requires `reason`)
```
| From | To | Endpoint / who |
|---|---|---|
| `submitted` | `accepted`, `rejected` | B027 — staff |
| `accepted` | `rejected` | B027 — staff |
| `accepted` | `assigned` | B044 assign — staff (sets `assigned_to_id`) |
| `assigned` | `in_progress` | B027 — assignee or any staff |
| `in_progress` | `resolved` | **only** B047 resolve with after-fix photo |

- Re-assigning a report already in `assigned`/`in_progress` changes only `assigned_to_id` (audit log entry, no status change, no history row).
- `rejected` and `resolved` are final.
- Encode the transition table **once** in `ReportStatus::canTransitionTo()` and execute every change through **`App\Actions\ChangeReportStatus`** (validates the transition, updates the report, writes a `report_status_changes` row and an audit log entry in one transaction, dispatches `ReportStatusChanged` after commit). B026, B027, B044 and B047 must all use it.
- Polish labels: Zgłoszone, Przyjęte, Przekazane do realizacji, W realizacji, Rozwiązane, Odrzucone.

### Tables and which issue creates them
Create a table only in the issue listed here. If your issue needs a table that does not exist yet, its dependency is not merged → stop.

| Table | Issue | Notes |
|---|---|---|
| `users` (+ `role`, `is_active`, `google_id`, nullable `password`) | B023 | |
| `categories` | B015 | name, slug, icon, is_active |
| `reports` | B015 | author_id, category_id, description, `location POINT SRID 4326` + SPATIAL INDEX, status, assigned_to_id, rejection_reason, resolved_at |
| `report_status_changes` | B015 | report_id, old_status (nullable), new_status, actor_id, reason (nullable), created_at |
| `report_photos` | B033 | type `report` / `after_fix` |
| `report_upvotes` | B037 | unique (report_id, user_id) |
| `report_followers` | B042 | unique (report_id, user_id) |
| `report_comments` | B045 | staff only; shown publicly as "Urząd" |
| `audit_logs` | B062 | append-only, no `updated_at`, never updated or deleted |
| `notifications` | B050 | `make:notifications-table` |

Never edit a migration that is already on `develop` or `main` — add a new one.

### Endpoint map (owner issue)
| Endpoint | Auth | Issue |
|---|---|---|
| `GET /health` | public | B017 |
| `GET /categories` | public | B068 |
| `GET /reports?bbox=&category[]=&status[]=&from=&to=` | public | B039 |
| `GET /reports/{report}` | public | B069 (+B037, B041, B042, B047 extend the resource) |
| `GET /reports/nearby?lat=&lng=&category_id=&radius=` | public | B035 |
| `POST /reports` (multipart, `photos[]`) | resident+ | B026, photos B033 |
| `POST\|DELETE /reports/{report}/upvote` | resident+ | B037 |
| `POST\|DELETE /reports/{report}/follow` | resident+ | B042 |
| `GET /reports/{report}/comments` · `POST` | public · staff | B045 |
| `POST /auth/register\|login\|logout`, `GET /auth/me` | — | B024 |
| `GET /auth/google/redirect\|callback` | — | B030 |
| `POST /auth/forgot-password\|reset-password` | — | B031 |
| `GET /me/reports` | resident+ | B063 |
| `GET /me/notifications`, `POST /me/notifications/read` | resident+ | B052 |
| `GET /staff/reports` | staff | B078 |
| `PATCH /staff/reports/{report}/status` | staff | B027 |
| `POST /staff/reports/{report}/assign`, `GET /staff/users` | staff | B044 |
| `POST /staff/reports/{report}/resolve` | staff | B047 |
| `GET\|PATCH /admin/users[/{user}]` | admin | B058 |
| `GET\|POST\|PATCH /admin/categories[/{category}]` | admin | B059 |
| `GET /admin/audit-logs` | admin | B061 |
| `GET /stats?from=&to=` | public | B055 |
| `GET /admin/stats/heatmap` | admin | B057 |

(All paths above are under `/api/v1`. B033 says `POST /reports` — that means `/api/v1/reports`.)

---

## 7. Spatial data (MySQL 8.4 — not PostGIS)

SRID 4326 in MySQL uses **latitude-longitude** axis order. Always be explicit to avoid swapped coordinates:

```php
// write
DB::raw("ST_GeomFromText('POINT($lng $lat)', 4326, 'axis-order=long-lat')")   // use bindings, never interpolate user input
// read
->selectRaw('ST_Latitude(location) AS lat, ST_Longitude(location) AS lng')
// distance in metres
->whereRaw('ST_Distance_Sphere(location, ST_GeomFromText(?, 4326, \'axis-order=long-lat\')) <= ?', ["POINT($lng $lat)", $radius])
// bbox (uses SPATIAL INDEX) — polygon built with axis-order=long-lat
->whereRaw('MBRContains(ST_GeomFromText(?, 4326, \'axis-order=long-lat\'), location)', [$polygonWkt])
```

- Wrap this in one place: a `Point` value object + `App\Casts\PointCast` on `Report::location` (B015). Other code uses `$report->lat` / `$report->lng` or query scopes (`scopeWithinBbox`, `scopeNearby`), never hand-written SQL.
- `location` is `NOT NULL` (required for the SPATIAL INDEX).
- Legnica bounding box lives in `config/menel.php` (`'bbox' => ['min_lat' => 51.15, 'max_lat' => 51.26, 'min_lng' => 16.05, 'max_lng' => 16.28]`). Use it for validation (B026) and in factories/seeders (B022, B070).

---

## 8. Cross-cutting features

- **Auth (B024):** Sanctum **SPA cookie** auth (stateful domains, `supports_credentials = true` in CORS, `FRONTEND_URL` origin). Frontend calls `/sanctum/csrf-cookie` first. Do not issue personal access tokens. Login rate limit 5/min.
- **Authorization:** role gates via `role` middleware on route groups (`staff`, `admin`); per-record rules in Policies. Every write endpoint test covers 401 and 403.
- **Photos (B033):** `public` disk, path `reports/{report_id}/{uuid}.jpg`, max 3 per report, jpg/png/webp ≤ 5 MB, re-encoded to strip EXIF/GPS. Return absolute URLs (`Storage::disk('public')->url()`). `storage:link` is required.
- **Mail & queue:** `QUEUE_CONNECTION=database`, Mailpit locally (B013). Notifications/mails implement `ShouldQueue`. Texts in Polish.
- **Audit log (B062):** every status change, assignment, role/activation change and category change goes through `AuditLogger::log($action, $subject, $old, $new)`. Never update or delete audit rows.
- **OpenAPI (B081):** Scramble generates docs from code — keep FormRequests, Resources and return types precise so the docs are correct. Each endpoint PR checks it appears at `/docs/api`. No hand-written `openapi.yaml`.
- **Config/env:** a new env variable → `.env.example` + the variables table in `README.md`. Project constants → `config/menel.php`, not magic numbers.

---

## 9. Testing

- **PHPUnit 12** (no Pest). Class-based tests, `use RefreshDatabase`, factories for all models, method names `test_resident_can_submit_report()`.
- **Tests run on MySQL, not SQLite** — spatial functions do not exist in SQLite. `phpunit.xml` must use `DB_CONNECTION=mysql`, `DB_HOST=mysql`, `DB_DATABASE=backend_testing` (set up in B015). If you see `sqlite` in `phpunit.xml` and B015 is merged, report it.
- Every endpoint: happy path, 422 for each validated field group, 401 guest, 403 wrong role, plus every business rule from the acceptance criteria (each listed criterion = at least one assertion).
- Use fakes: `Event::fake()`, `Notification::fake()`, `Mail::fake()`, `Queue::fake()`, `Storage::fake('public')`, `Http::fake()` (Socialite). No real network calls.
- Assert JSON shape with `assertJsonStructure` / `assertJsonPath`, and DB state with `assertDatabaseHas` — not only status codes.
- Never delete, skip or weaken a test to make CI pass.

---

## 10. Definition of Done (check before opening the PR)

- [ ] Every "Scope of work" and "Acceptance criteria" item is done, or explicitly listed as not done in the PR.
- [ ] `php artisan test` green and `pint --test` clean in the container.
- [ ] `php artisan migrate:fresh --seed` works; new migrations roll back (`migrate:rollback`).
- [ ] New/changed endpoints visible and correct in `/docs/api`.
- [ ] README / `.env.example` updated if setup or env changed.
- [ ] No secrets, `.env`, personal data or debug code (`dd`, `dump`, `ray`) in `git diff develop...HEAD`.
- [ ] One issue = one PR, small readable diff.

## 11. Stop and ask when

- the working tree is dirty at start, or a dependency issue is not merged;
- the issue contradicts this file, an ADR or another issue (e.g. a status transition not in section 6);
- the task needs a new package not named in the issue, a schema change outside the table map, or changes to `.github/workflows` / Docker config not covered by the issue;
- tests are still red after 3 attempts;
- a `git pull`/rebase conflict is not obvious.

Never: commit/push directly to `main` or `develop`, force push, `--no-verify`, `--admin`, merge into `main`, approve PRs, close issues manually, take someone else's issue.