# Database Documentation: Event Registration System (SQL Server)

## 1. LMR: Logical Model and Relationships
```mermaid
erDiagram
  CATEGORIES ||--o{ EVENTS : "classifies (category_id)"
  EVENTS ||--o{ REGISTRATIONS : "receives (event_id)"
  USERS ||--o{ EVENTS : "organizes (organizer_id)"
  USERS { int id PK }
  AUDIT_LOG { int id PK }
  CATEGORIES { int id PK }
  EVENTS { int id PK }
  REGISTRATIONS { int id PK }
```
| Relationship | Type | Rule |
|---|---|---|
| categories → events | one-to-many | An event has exactly one category. A category cannot be deleted while events use it. |
| events → registrations | one-to-many | A registration belongs to one event. Deleting an event deletes its registrations (CASCADE). |
| users → events | one-to-many (optional) | An event records the organizer who created it. If the user is deleted the link becomes NULL (ON DELETE SET NULL). |
| audit_log | standalone log | Filled automatically by triggers. It has no foreign key, so history survives deletions. |

Normalization: 3NF. Category names live once in `categories`. Seat counts are calculated by a view, never stored.

## 2. DDR: Data Dictionary
| Table | Column | Type | Constraints | Purpose |
|---|---|---|---|---|
| users | id | INT IDENTITY | PK | Organizer id |
| | name | NVARCHAR(100) | NOT NULL | Display name |
| | email | NVARCHAR(255) | UNIQUE, CHECK (email pattern) | Login name |
| | hash | NVARCHAR(255) | NOT NULL | bcrypt password hash |
| categories | id | INT IDENTITY | PK | Category id |
| | name | NVARCHAR(60) | UNIQUE, NOT NULL | Category label |
| events | id | INT IDENTITY | PK | Event id |
| | title | NVARCHAR(200) | NOT NULL | Event title |
| | category_id | INT | FK → categories(id), NOT NULL | Event category |
| | description | NVARCHAR(MAX) | NOT NULL | Details |
| | date | DATE | NOT NULL | Event day |
| | start / end | TIME(0) | NOT NULL, CHECK (end > start) | Time window |
| | location | NVARCHAR(200) | NOT NULL | Venue |
| | capacity | INT | NOT NULL, CHECK (> 0) | Maximum guests |
| | host | NVARCHAR(100) | NULL | Host name |
| | organizer_id | INT | FK → users(id) ON DELETE SET NULL, NULL allowed | Organizer who created the event |
| | status | NVARCHAR(20) | DEFAULT 'draft', CHECK IN ('draft','published') | Visibility |
| registrations | id | INT IDENTITY | PK | Registration id |
| | event_id | INT | FK → events(id) ON DELETE CASCADE | Which event |
| | name | NVARCHAR(100) | NOT NULL | Guest name |
| | email | NVARCHAR(255) | CHECK (email pattern), UNIQUE with event_id | Guest email |
| | phone | NVARCHAR(40) | NULL | Optional phone |
| | code | NVARCHAR(20) | UNIQUE, NOT NULL | Ticket code |
| | created | DATETIME2(0) | DEFAULT SYSDATETIME() | Registered at |
| | cancelled | BIT | DEFAULT 0 | Soft-delete flag |
| audit_log | id | INT IDENTITY | PK | Log entry id |
| | table_name | NVARCHAR(30) | NOT NULL | Table that changed |
| | record_id | INT | NOT NULL | Row that changed |
| | action | NVARCHAR(20) | NOT NULL | INSERT, UPDATE, DELETE, REGISTER, CANCEL, REACTIVATE |
| | details | NVARCHAR(300) | NULL | Event title or guest email |
| | changed_at | DATETIME2(0) | DEFAULT SYSDATETIME() | When it happened |

Constraint summary: **PK** (5), **FK** (3), **UNIQUE** (users.email, categories.name, registrations.code, registrations(event_id,email)), **DEFAULT** (status, created, cancelled), **CHECK** (capacity, status, time order, two email patterns).

## 3. Views
| View | Explanation |
|---|---|
| `vw_event_seats` | Joins events to categories and counts active registrations, giving `taken` and `seats_left`. Used by the public list, event page and admin list. |
| `vw_guests` | Active (not cancelled) registrations joined to the event title. Used by the roster, CSV export and ticket lookup. |
| `vw_stats` | One row of totals for the dashboard: upcoming events, guests, organizers. |

## 4. Stored Procedures: Explanation
| Procedure | What it does and why |
|---|---|
| `sp_events_public(@search,@category)` | Returns upcoming published events from `vw_event_seats`. Empty parameters mean "no filter", so one procedure serves the list, search and category filter. |
| `sp_event_save(@id,...)` | Upsert. `@id=0` inserts, otherwise updates. Looks up the category id by name and creates the category if missing. Constraints reject bad data (capacity ≤ 0, end ≤ start). |
| `sp_register(...)` | The core business rule, run in a transaction. It locks the event row (`UPDLOCK, HOLDLOCK`) so two people cannot take the last seat at the same time. It returns `OK`, `DUPLICATE` (already registered, returns the existing code), `FULL` or `NOT_FOUND`. It also re-activates a previously cancelled registration. |
| `sp_cancel_registration(@code,@event_id)` | Guest cancels with their ticket code. Sets `cancelled=1` so history is kept. |
| `sp_remove_guest(@id)` | Organizer removes a guest (same soft delete). |
| `sp_guests(@event_id,@search)` | Roster from `vw_guests`, filtered by event (0 = all) and a search on name, email or code. |
| `sp_user_get` / `sp_user_create` | Fetch a user for login and create the first organizer. |
| `sp_event_get` / `sp_events_all` / `sp_seats_taken` / `sp_reg_by_code` / `sp_stats` | Read-only procedures over the views. They let the PHP app run no SQL of its own: event by id (`@public=1` hides drafts), all events, seat count, ticket lookup by code, and dashboard totals. |
| `sp_audit_log(@top)` | Returns the latest rows of `audit_log`. |
| `sp_categories` | Returns the category names, so the event form and the public filter always match the `categories` table. |

## 5. System functionality
Public: browse and search events, register, view/copy/print a ticket, cancel. Organizer: login, dashboard, create/edit/publish events, guest roster with search and CSV export, email guests.

## 6. Triggers
| Trigger | Explanation |
|---|---|
| `trg_events_audit` | Fires after any INSERT, UPDATE or DELETE on `events`. Uses the `inserted` and `deleted` pseudo-tables to decide which action happened and writes one row per changed event to `audit_log`. It works for multi-row changes. |
| `trg_registrations_audit` | Same idea for `registrations`. It tells REGISTER, CANCEL (cancelled 0→1) and REACTIVATE (1→0) apart. |

## 7. Walkthrough: `sp_register`
Purpose: take one seat for one guest safely, even if many people register at once.

1. `BEGIN TRAN`: everything below succeeds or fails as one unit.
2. `SELECT ... WITH (UPDLOCK, HOLDLOCK)` on the event row: locks the event until the transaction ends, so a second guest must wait. This stops two guests taking the last seat. If the event does not exist or is a draft, it returns `NOT_FOUND`.
3. Look for an existing registration with the same event and email. If it is active, return `DUPLICATE` with the existing code and no change.
4. Count active registrations. If the count is at capacity, return `FULL`.
5. Otherwise insert a new row, or if the guest cancelled earlier, update that row (`cancelled=0`, new code). `COMMIT` and return `OK` with the code.
6. The audit trigger records the action automatically.

Demo (run in SSMS, event id 1):
```sql
EXEC dbo.sp_register 1,'Test Guest','test@example.com','','DEMO-0001';  -- OK
EXEC dbo.sp_register 1,'Test Guest','test@example.com','','DEMO-0002';  -- DUPLICATE (returns DEMO-0001)
EXEC dbo.sp_cancel_registration 'DEMO-0001',1;
EXEC dbo.sp_register 1,'Test Guest','test@example.com','','DEMO-0003';  -- OK again (reactivated)
EXEC dbo.sp_audit_log 10;                                              -- shows REGISTER, CANCEL, REACTIVATE
```
