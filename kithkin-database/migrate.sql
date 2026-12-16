/* =====================================================================
   Kith & Kin - database upgrade, step 1: schema (matches the DDR)

   Run this ONCE in SQL Server Management Studio (F5) BEFORE loading
   the upgraded website.

   What it does:
     1. Renames the old tables (users, events, registrations) to
        users_old, events_old, registrations_old. Nothing is deleted.
     2. Creates the five documented tables, indexes and constraints:
        organizers, categories, gatherings, registrations, notifications.
     3. Copies your existing data into the new tables and keeps all IDs
        (event links and ticket codes keep working).

   It is safe to run again: every step checks what already exists.
   On an empty database it just creates the empty tables.
   ===================================================================== */

USE kithkin;
GO


/* ---------------------------------------------------------------------
   1. Keep the old tables (renamed)
   --------------------------------------------------------------------- */

IF OBJECT_ID('dbo.registrations', 'U') IS NOT NULL
   AND COL_LENGTH('dbo.registrations', 'registration_status') IS NULL
    EXEC sp_rename 'dbo.registrations', 'registrations_old';

IF OBJECT_ID('dbo.events', 'U') IS NOT NULL
    EXEC sp_rename 'dbo.events', 'events_old';

IF OBJECT_ID('dbo.users', 'U') IS NOT NULL
    EXEC sp_rename 'dbo.users', 'users_old';
GO
-- (GO = new batch. SQL Server checks table and column names when a batch starts,
--  so each step below is its own batch.)


/* ---------------------------------------------------------------------
   2. Create the new tables
   --------------------------------------------------------------------- */

IF OBJECT_ID('dbo.organizers', 'U') IS NULL
    CREATE TABLE dbo.organizers (
        organizer_id       INT IDENTITY PRIMARY KEY,
        full_name          NVARCHAR(120) NOT NULL,
        email              NVARCHAR(150) NOT NULL UNIQUE,
        password_hash      VARCHAR(255)  NOT NULL,
        studio_name        NVARCHAR(150) NOT NULL,
        failed_login_count INT           NOT NULL DEFAULT 0,
        locked_until       DATETIME2(0)  NULL,
        created_at         DATETIME2(0)  NOT NULL DEFAULT SYSDATETIME()
    );
GO

IF OBJECT_ID('dbo.categories', 'U') IS NULL
    CREATE TABLE dbo.categories (
        category_id   INT IDENTITY PRIMARY KEY,
        category_name NVARCHAR(80)  NOT NULL UNIQUE,
        description   NVARCHAR(255) NULL
    );
GO

IF OBJECT_ID('dbo.gatherings', 'U') IS NULL
    CREATE TABLE dbo.gatherings (
        gathering_id       INT IDENTITY PRIMARY KEY,
        organizer_id       INT           NOT NULL REFERENCES dbo.organizers (organizer_id),
        category_id        INT           NOT NULL REFERENCES dbo.categories (category_id),
        title              NVARCHAR(180) NOT NULL,
        description        NVARCHAR(MAX) NOT NULL,
        banner_image_url   VARCHAR(255)  NULL,
        event_date         DATE          NOT NULL,
        start_time         TIME(0)       NOT NULL,
        end_time           TIME(0)       NOT NULL,
        location           NVARCHAR(500) NOT NULL,   -- venue plus access details
        host_name          NVARCHAR(120) NULL,
        inquiry_email      NVARCHAR(150) NULL,
        recurrence_pattern VARCHAR(20)   NULL
            CHECK (recurrence_pattern IN ('Weekly', 'Bi-Weekly', 'Monthly')),
        max_capacity       INT           NOT NULL CHECK (max_capacity > 0),
        is_featured        BIT           NOT NULL DEFAULT 0,
        status             VARCHAR(20)   NOT NULL DEFAULT 'Draft'
            CHECK (status IN ('Draft', 'Published', 'Completed', 'Cancelled')),
        created_at         DATETIME2(0)  NOT NULL DEFAULT SYSDATETIME(),
        CHECK (end_time > start_time)
    );
GO

IF OBJECT_ID('dbo.registrations', 'U') IS NULL
    CREATE TABLE dbo.registrations (
        registration_id     INT IDENTITY PRIMARY KEY,
        gathering_id        INT           NOT NULL REFERENCES dbo.gatherings (gathering_id),
        ticket_code         CHAR(9)       NOT NULL UNIQUE,   -- e.g. KZTN-7291
        cancel_token        CHAR(32)      NOT NULL UNIQUE,   -- random hex for the cancel link
        attendee_name       NVARCHAR(120) NOT NULL,
        attendee_email      NVARCHAR(150) NOT NULL,
        attendee_phone      VARCHAR(30)   NULL,
        notes               NVARCHAR(500) NULL,
        registration_status VARCHAR(20)   NOT NULL DEFAULT 'Confirmed'
            CHECK (registration_status IN ('Confirmed', 'Checked-In', 'Cancelled')),
        delivery_status     VARCHAR(20)   NOT NULL DEFAULT 'Pending'
            CHECK (delivery_status IN ('Pending', 'Dispatched', 'Failed')),
        registered_at       DATETIME2(0)  NOT NULL DEFAULT SYSDATETIME(),
        checked_in_at       DATETIME2(0)  NULL
    );
GO

IF OBJECT_ID('dbo.notifications', 'U') IS NULL
    CREATE TABLE dbo.notifications (
        notification_id INT IDENTITY PRIMARY KEY,
        organizer_id    INT           NOT NULL REFERENCES dbo.organizers (organizer_id),
        gathering_id    INT           NULL REFERENCES dbo.gatherings (gathering_id),  -- NULL = all active events
        subject         NVARCHAR(150) NOT NULL,
        message_body    NVARCHAR(MAX) NOT NULL,
        recipient_count INT           NOT NULL,
        sent_at         DATETIME2(0)  NOT NULL DEFAULT SYSDATETIME()
    );
GO

-- One active registration per email per gathering; cancelled rows are ignored.
IF NOT EXISTS (SELECT 1 FROM sys.indexes
                WHERE name = 'UX_active_attendee'
                  AND object_id = OBJECT_ID('dbo.registrations'))
    CREATE UNIQUE INDEX UX_active_attendee
        ON dbo.registrations (gathering_id, attendee_email)
        WHERE registration_status <> 'Cancelled';

IF NOT EXISTS (SELECT 1 FROM sys.indexes
                WHERE name = 'IX_reg_gathering_status'
                  AND object_id = OBJECT_ID('dbo.registrations'))
    CREATE INDEX IX_reg_gathering_status
        ON dbo.registrations (gathering_id, registration_status);

IF NOT EXISTS (SELECT 1 FROM sys.indexes
                WHERE name = 'IX_gatherings_public'
                  AND object_id = OBJECT_ID('dbo.gatherings'))
    CREATE INDEX IX_gatherings_public
        ON dbo.gatherings (status, event_date)
        INCLUDE (category_id, is_featured);
GO


/* ---------------------------------------------------------------------
   3. Categories (the five the site already uses)
   --------------------------------------------------------------------- */

IF NOT EXISTS (SELECT 1 FROM dbo.categories)
    INSERT INTO dbo.categories (category_name)
    VALUES (N'Ceramic Arts'), (N'Culinary'), (N'Outdoor'),
           (N'Printmaking & Paper'), (N'Mindful Living');
GO


/* ---------------------------------------------------------------------
   4. Copy organizers (old "users")
   --------------------------------------------------------------------- */

IF OBJECT_ID('dbo.users_old', 'U') IS NOT NULL
BEGIN
    SET IDENTITY_INSERT dbo.organizers ON;

    INSERT INTO dbo.organizers (organizer_id, full_name, email, password_hash, studio_name)
    SELECT u.id,
           LEFT(ISNULL(u.name, N'Organizer'), 120),
           LEFT(u.email, 150),
           u.hash,
           N'Kith & Kin Gatherings'
    FROM dbo.users_old u
    WHERE NOT EXISTS (SELECT 1 FROM dbo.organizers o WHERE o.organizer_id = u.id);

    SET IDENTITY_INSERT dbo.organizers OFF;
END
GO


/* ---------------------------------------------------------------------
   5. Copy events -> gatherings
      - every old event is given to the first organizer
      - an end time that is not after the start time is corrected
        (start + 1 hour), because the new table enforces it
      - events without a date cannot be copied (the new table requires one)
   --------------------------------------------------------------------- */

IF OBJECT_ID('dbo.events_old', 'U') IS NOT NULL
   AND EXISTS (SELECT 1 FROM dbo.organizers)
BEGIN
    -- Categories used by old events that are not in the list yet.
    INSERT INTO dbo.categories (category_name)
    SELECT DISTINCT LEFT(e.category, 80)
    FROM dbo.events_old e
    WHERE e.category IS NOT NULL
      AND e.category <> N''
      AND NOT EXISTS (SELECT 1 FROM dbo.categories c WHERE c.category_name = LEFT(e.category, 80));

    DECLARE @org INT = (SELECT MIN(organizer_id) FROM dbo.organizers);
    DECLARE @cat INT = (SELECT MIN(category_id) FROM dbo.categories);

    SET IDENTITY_INSERT dbo.gatherings ON;

    INSERT INTO dbo.gatherings
        (gathering_id, organizer_id, category_id, title, description, event_date,
         start_time, end_time, location, host_name, max_capacity, status)
    SELECT e.id,
           @org,
           ISNULL(c.category_id, @cat),
           LEFT(ISNULL(e.title, N'Untitled'), 180),
           ISNULL(e.description, N''),
           e.[date],
           s.st,
           CASE
               WHEN e.[end] > s.st THEN e.[end]
               WHEN s.st < CAST('23:00:00' AS TIME(0)) THEN DATEADD(HOUR, 1, s.st)
               ELSE CAST('23:59:00' AS TIME(0))
           END,
           LEFT(ISNULL(e.location, N''), 500),
           LEFT(e.host, 120),
           CASE WHEN e.capacity > 0 THEN e.capacity ELSE 1 END,
           CASE WHEN LOWER(e.status) = 'published' THEN 'Published' ELSE 'Draft' END
    FROM dbo.events_old e
    CROSS APPLY (SELECT ISNULL(e.[start], CAST('09:00:00' AS TIME(0))) AS st) s
    LEFT JOIN dbo.categories c ON c.category_name = e.category
    WHERE e.[date] IS NOT NULL
      AND NOT EXISTS (SELECT 1 FROM dbo.gatherings g WHERE g.gathering_id = e.id);

    SET IDENTITY_INSERT dbo.gatherings OFF;
END
GO


/* ---------------------------------------------------------------------
   6. Copy registrations
      - cancelled = 1 becomes status 'Cancelled', everything else 'Confirmed'
      - emails are lower-cased (the DDR requires it)
      - every registration gets a random cancel token
   --------------------------------------------------------------------- */

IF OBJECT_ID('dbo.registrations_old', 'U') IS NOT NULL
BEGIN
    SET IDENTITY_INSERT dbo.registrations ON;

    INSERT INTO dbo.registrations
        (registration_id, gathering_id, ticket_code, cancel_token, attendee_name,
         attendee_email, attendee_phone, notes, registration_status, delivery_status, registered_at)
    SELECT r.id,
           r.event_id,
           LEFT(r.code, 9),
           LOWER(REPLACE(CONVERT(VARCHAR(36), NEWID()), '-', '')),
           LEFT(ISNULL(r.name, N''), 120),
           LOWER(LEFT(r.email, 150)),
           LEFT(NULLIF(r.phone, N''), 30),
           NULL,
           CASE WHEN r.cancelled = 1 THEN 'Cancelled' ELSE 'Confirmed' END,
           'Pending',
           ISNULL(r.created, SYSDATETIME())
    FROM dbo.registrations_old r
    WHERE EXISTS (SELECT 1 FROM dbo.gatherings g WHERE g.gathering_id = r.event_id)
      AND NOT EXISTS (SELECT 1 FROM dbo.registrations n WHERE n.registration_id = r.id);

    SET IDENTITY_INSERT dbo.registrations OFF;
END
GO


/* ---------------------------------------------------------------------
   7. Check the result
   --------------------------------------------------------------------- */

SELECT 'organizers'    AS new_table, COUNT(*) AS row_count FROM dbo.organizers
UNION ALL SELECT 'categories',    COUNT(*) FROM dbo.categories
UNION ALL SELECT 'gatherings',    COUNT(*) FROM dbo.gatherings
UNION ALL SELECT 'registrations', COUNT(*) FROM dbo.registrations
UNION ALL SELECT 'notifications', COUNT(*) FROM dbo.notifications;

-- To compare with the old data, run these (they exist only if you had the old tables):
--   SELECT COUNT(*) FROM dbo.users_old;
--   SELECT COUNT(*) FROM dbo.events_old;
--   SELECT COUNT(*) FROM dbo.registrations_old;
--
-- When everything works and you no longer need the old data, you can remove it:
--   DROP TABLE dbo.registrations_old, dbo.events_old, dbo.users_old;
