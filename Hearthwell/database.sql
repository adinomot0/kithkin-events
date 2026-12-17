/* =====================================================================
   DATABASE SETUP  -  run once in SSMS (Execute / F5).
   WARNING: drops and recreates all app objects (clean start, test data is lost).
   ===================================================================== */
USE kithkin;
GO
DROP PROCEDURE IF EXISTS dbo.sp_events_public, dbo.sp_event_save, dbo.sp_register, dbo.sp_cancel_registration, dbo.sp_remove_guest, dbo.sp_guests, dbo.sp_user_get, dbo.sp_user_create, dbo.sp_event_get, dbo.sp_events_all, dbo.sp_seats_taken, dbo.sp_reg_by_code, dbo.sp_stats, dbo.sp_audit_log, dbo.sp_categories, dbo.sp_booking_find;
DROP VIEW IF EXISTS dbo.vw_event_seats, dbo.vw_guests, dbo.vw_stats;
DROP TABLE IF EXISTS dbo.audit_log, dbo.registrations, dbo.events, dbo.categories, dbo.users;
GO
/* ---------- TABLES: PK, FK, UNIQUE, DEFAULT, CHECK ---------- */
CREATE TABLE dbo.users(
 id    INT IDENTITY(1,1) CONSTRAINT pk_users PRIMARY KEY,
 name  NVARCHAR(100) NOT NULL,
 email NVARCHAR(255) NOT NULL CONSTRAINT uq_users_email UNIQUE CONSTRAINT ck_users_email CHECK(email LIKE '%_@_%._%'),
 hash  NVARCHAR(255) NOT NULL);
CREATE TABLE dbo.categories(
 id   INT IDENTITY(1,1) CONSTRAINT pk_categories PRIMARY KEY,
 name NVARCHAR(60) NOT NULL CONSTRAINT uq_categories_name UNIQUE);
CREATE TABLE dbo.events(
 id          INT IDENTITY(1,1) CONSTRAINT pk_events PRIMARY KEY,
 title       NVARCHAR(200) NOT NULL,
 category_id INT NOT NULL CONSTRAINT fk_events_category REFERENCES dbo.categories(id),
 description NVARCHAR(MAX) NOT NULL,
 [date]      DATE NOT NULL,
 [start]     TIME(0) NOT NULL,
 [end]       TIME(0) NOT NULL,
 location    NVARCHAR(200) NOT NULL,
 capacity    INT NOT NULL CONSTRAINT ck_events_capacity CHECK(capacity>0),
 host        NVARCHAR(100) NULL,
 status      NVARCHAR(20) NOT NULL CONSTRAINT df_events_status DEFAULT 'draft' CONSTRAINT ck_events_status CHECK(status IN('draft','published')),
 CONSTRAINT ck_events_time CHECK([end]>[start]));
CREATE TABLE dbo.registrations(
 id        INT IDENTITY(1,1) CONSTRAINT pk_registrations PRIMARY KEY,
 event_id  INT NOT NULL CONSTRAINT fk_reg_event REFERENCES dbo.events(id) ON DELETE CASCADE,
 name      NVARCHAR(100) NOT NULL,
 email     NVARCHAR(255) NOT NULL CONSTRAINT ck_reg_email CHECK(email LIKE '%_@_%._%'),
 phone     NVARCHAR(40) NULL,
 code      NVARCHAR(20) NOT NULL CONSTRAINT uq_reg_code UNIQUE,
 created   DATETIME2(0) NOT NULL CONSTRAINT df_reg_created DEFAULT SYSDATETIME(),
 cancelled BIT NOT NULL CONSTRAINT df_reg_cancelled DEFAULT 0,
 CONSTRAINT uq_reg_event_email UNIQUE(event_id,email));
GO
/* ---------- VIEWS ---------- */
-- Every event with its category name and live seat counts.
CREATE VIEW dbo.vw_event_seats AS
SELECT e.id,e.title,c.name AS category,e.description,e.[date],e.[start],e.[end],e.location,e.capacity,e.host,e.status,
       t.taken, e.capacity-t.taken AS seats_left
FROM dbo.events e
JOIN dbo.categories c ON c.id=e.category_id
CROSS APPLY(SELECT COUNT(*) AS taken FROM dbo.registrations r WHERE r.event_id=e.id AND r.cancelled=0) t;
GO
-- Active (not cancelled) guests joined to their event title.
CREATE VIEW dbo.vw_guests AS
SELECT r.id,r.event_id,e.title,r.name,r.email,r.phone,r.code,r.created
FROM dbo.registrations r JOIN dbo.events e ON e.id=r.event_id
WHERE r.cancelled=0;
GO
-- One-row dashboard numbers.
CREATE VIEW dbo.vw_stats AS
SELECT (SELECT COUNT(*) FROM dbo.events WHERE status='published' AND [date]>=CAST(GETDATE() AS DATE)) AS upcoming_events,
       (SELECT COUNT(*) FROM dbo.registrations WHERE cancelled=0) AS guests,
       (SELECT COUNT(*) FROM dbo.users) AS organizers;
GO
/* ---------- RELATIONSHIP UPGRADE: organizer link + audit log + triggers ---------- */
IF COL_LENGTH('dbo.events','organizer_id') IS NULL
 ALTER TABLE dbo.events ADD organizer_id INT NULL CONSTRAINT fk_events_organizer REFERENCES dbo.users(id) ON DELETE SET NULL;
GO
IF OBJECT_ID('dbo.audit_log','U') IS NULL
 CREATE TABLE dbo.audit_log(
  id INT IDENTITY(1,1) CONSTRAINT pk_audit PRIMARY KEY,
  table_name NVARCHAR(30) NOT NULL,
  record_id INT NOT NULL,
  action NVARCHAR(20) NOT NULL,
  details NVARCHAR(300) NULL,
  changed_at DATETIME2(0) NOT NULL CONSTRAINT df_audit_time DEFAULT SYSDATETIME());
GO
-- Same view as before, plus the organizer's name.
CREATE OR ALTER VIEW dbo.vw_event_seats AS
SELECT e.id,e.title,c.name AS category,e.description,e.[date],e.[start],e.[end],e.location,e.capacity,e.host,e.status,
       t.taken, e.capacity-t.taken AS seats_left, u.name AS organizer
FROM dbo.events e
JOIN dbo.categories c ON c.id=e.category_id
LEFT JOIN dbo.users u ON u.id=e.organizer_id
CROSS APPLY(SELECT COUNT(*) AS taken FROM dbo.registrations r WHERE r.event_id=e.id AND r.cancelled=0) t;
GO
-- TRIGGER: writes one audit row for every insert, update or delete on events.
CREATE OR ALTER TRIGGER dbo.trg_events_audit ON dbo.events AFTER INSERT,UPDATE,DELETE
AS BEGIN SET NOCOUNT ON;
 INSERT dbo.audit_log(table_name,record_id,action,details)
 SELECT 'events',COALESCE(i.id,d.id),
  CASE WHEN d.id IS NULL THEN 'INSERT' WHEN i.id IS NULL THEN 'DELETE' ELSE 'UPDATE' END,
  COALESCE(i.title,d.title)
 FROM inserted i FULL OUTER JOIN deleted d ON i.id=d.id;
END
GO
-- TRIGGER: logs registrations, cancellations and re-activations.
CREATE OR ALTER TRIGGER dbo.trg_registrations_audit ON dbo.registrations AFTER INSERT,UPDATE,DELETE
AS BEGIN SET NOCOUNT ON;
 INSERT dbo.audit_log(table_name,record_id,action,details)
 SELECT 'registrations',COALESCE(i.id,d.id),
  CASE WHEN d.id IS NULL THEN 'REGISTER' WHEN i.id IS NULL THEN 'DELETE'
       WHEN i.cancelled=1 AND d.cancelled=0 THEN 'CANCEL' WHEN i.cancelled=0 AND d.cancelled=1 THEN 'REACTIVATE' ELSE 'UPDATE' END,
  COALESCE(i.email,d.email)
 FROM inserted i FULL OUTER JOIN deleted d ON i.id=d.id;
END
GO
/* ---------- STORED PROCEDURES ---------- */
/* ===================== A. EVENTS ===================== */

-- 1. Public list: upcoming published events, with optional search and category.
CREATE OR ALTER PROCEDURE dbo.sp_events_public
    @search   NVARCHAR(100) = '',
    @category NVARCHAR(60)  = ''
AS
BEGIN
    SET NOCOUNT ON;   -- hides the "rows affected" messages

    SELECT *
    FROM dbo.vw_event_seats
    WHERE status = 'published'
      AND [date] >= CAST(GETDATE() AS DATE)
      AND (@search = ''
           OR title    LIKE '%' + @search + '%'
           OR location LIKE '%' + @search + '%'
           OR host     LIKE '%' + @search + '%')
      AND (@category = '' OR category = @category)
    ORDER BY [date], [start];
END
GO

-- 2. One event by id. @public = 1 hides drafts.
CREATE OR ALTER PROCEDURE dbo.sp_event_get
    @id     INT,
    @public BIT = 0
AS
BEGIN
    SET NOCOUNT ON;

    SELECT *
    FROM dbo.vw_event_seats
    WHERE id = @id
      AND (@public = 0 OR status = 'published');
END
GO

-- 3. All events for the organizer, latest event date first.
CREATE OR ALTER PROCEDURE dbo.sp_events_all
AS
BEGIN
    SET NOCOUNT ON;

    SELECT *
    FROM dbo.vw_event_seats
    ORDER BY [date] DESC;
END
GO

-- 4. Create (@id = 0) or update an event.
CREATE OR ALTER PROCEDURE dbo.sp_event_save
    @id           INT,
    @title        NVARCHAR(200),
    @category     NVARCHAR(60),
    @description  NVARCHAR(MAX),
    @date         DATE,
    @start        TIME(0),
    @end          TIME(0),
    @location     NVARCHAR(200),
    @capacity     INT,
    @host         NVARCHAR(100),
    @status       NVARCHAR(20),
    @organizer_id INT = NULL
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;   -- a run-time error rolls back an open transaction

    -- Step 1: find the category; create it if it is new.
    DECLARE @cat INT = (SELECT id FROM dbo.categories WHERE name = @category);

    IF @cat IS NULL
    BEGIN
        INSERT dbo.categories (name) VALUES (@category);
        SET @cat = SCOPE_IDENTITY();   -- id just generated
    END

    -- Step 2: insert or update.
    IF @id = 0
        INSERT dbo.events
            (title, category_id, description, [date], [start], [end],
             location, capacity, host, status, organizer_id)
        VALUES
            (@title, @cat, @description, @date, @start, @end,
             @location, @capacity, @host, @status, @organizer_id);
    ELSE
        UPDATE dbo.events
        SET title        = @title,
            category_id  = @cat,
            description  = @description,
            [date]       = @date,
            [start]      = @start,
            [end]        = @end,
            location     = @location,
            capacity     = @capacity,
            host         = @host,
            status       = @status,
            organizer_id = COALESCE(organizer_id, @organizer_id)  -- keep existing owner
        WHERE id = @id;
END
GO

-- 5. List of category names.
CREATE OR ALTER PROCEDURE dbo.sp_categories
AS
BEGIN
    SET NOCOUNT ON;

    SELECT name
    FROM dbo.categories
    ORDER BY id;
END
GO

/* ===================== B. REGISTRATIONS ===================== */

-- 6. Register a guest. Returns status (OK, DUPLICATE, FULL, NOT_FOUND) and code.
CREATE OR ALTER PROCEDURE dbo.sp_register
    @event_id INT,
    @name     NVARCHAR(100),
    @email    NVARCHAR(255),
    @phone    NVARCHAR(40),
    @code     NVARCHAR(20)
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;
    BEGIN TRAN;

    DECLARE @cap       INT,
            @taken     INT,
            @rid       INT,
            @cancelled BIT,
            @existing  NVARCHAR(20);

    -- Step 1: get capacity and LOCK the event,
    -- so two people cannot take the last seat.
    SELECT @cap = capacity
    FROM dbo.events WITH (UPDLOCK, HOLDLOCK)
    WHERE id = @event_id
      AND status = 'published';

    IF @cap IS NULL
    BEGIN
        ROLLBACK;
        SELECT 'NOT_FOUND' AS status, CAST(NULL AS NVARCHAR(20)) AS code;
        RETURN;
    END

    -- Step 2: has this email registered before?
    SELECT @rid = id, @cancelled = cancelled, @existing = code
    FROM dbo.registrations
    WHERE event_id = @event_id
      AND email = @email;

    IF @rid IS NOT NULL AND @cancelled = 0
    BEGIN
        COMMIT;
        SELECT 'DUPLICATE' AS status, @existing AS code;
        RETURN;
    END

    -- Step 3: is the event full?
    SELECT @taken = COUNT(*)
    FROM dbo.registrations
    WHERE event_id = @event_id
      AND cancelled = 0;

    IF @taken >= @cap
    BEGIN
        COMMIT;
        SELECT 'FULL' AS status, CAST(NULL AS NVARCHAR(20)) AS code;
        RETURN;
    END

    -- Step 4: new row, or reactivate a cancelled one.
    IF @rid IS NULL
        INSERT dbo.registrations (event_id, name, email, phone, code)
        VALUES (@event_id, @name, @email, @phone, @code);
    ELSE
        UPDATE dbo.registrations
        SET cancelled = 0,
            code      = @code,
            name      = @name,
            phone     = @phone,
            created   = SYSDATETIME()
        WHERE id = @rid;

    COMMIT;
    SELECT 'OK' AS status, @code AS code;
END
GO

-- 7. Guest cancels using ticket code (soft delete: row is kept).
CREATE OR ALTER PROCEDURE dbo.sp_cancel_registration
    @code     NVARCHAR(20),
    @event_id INT
AS
BEGIN
    SET NOCOUNT ON;

    UPDATE dbo.registrations
    SET cancelled = 1
    WHERE code = @code
      AND event_id = @event_id;
END
GO

-- 8. Organizer removes a guest (also a soft delete).
CREATE OR ALTER PROCEDURE dbo.sp_remove_guest
    @id INT
AS
BEGIN
    SET NOCOUNT ON;

    UPDATE dbo.registrations
    SET cancelled = 1
    WHERE id = @id;
END
GO

-- 9. Number of active registrations for one event.
CREATE OR ALTER PROCEDURE dbo.sp_seats_taken
    @id INT
AS
BEGIN
    SET NOCOUNT ON;

    SELECT taken
    FROM dbo.vw_event_seats
    WHERE id = @id;
END
GO

/* ===================== C. GUEST LOOKUPS ===================== */

-- 10. Find an active registration by ticket code and event.
CREATE OR ALTER PROCEDURE dbo.sp_reg_by_code
    @code     NVARCHAR(20),
    @event_id INT
AS
BEGIN
    SET NOCOUNT ON;

    SELECT *
    FROM dbo.vw_guests
    WHERE code = @code
      AND event_id = @event_id;
END
GO

-- 11. Find an active booking by ticket code AND email.
CREATE OR ALTER PROCEDURE dbo.sp_booking_find
    @code  NVARCHAR(20),
    @email NVARCHAR(255)
AS
BEGIN
    SET NOCOUNT ON;

    SELECT *
    FROM dbo.vw_guests
    WHERE code = @code
      AND email = @email;
END
GO

/* ===================== D. ORGANIZERS ===================== */

-- 12. Get an organizer account by email (used for login).
CREATE OR ALTER PROCEDURE dbo.sp_user_get
    @email NVARCHAR(255)
AS
BEGIN
    SET NOCOUNT ON;

    SELECT id, name, email, hash   -- hash = hashed password
    FROM dbo.users
    WHERE email = @email;
END
GO

-- 13. Create an organizer account.
CREATE OR ALTER PROCEDURE dbo.sp_user_create
    @name  NVARCHAR(100),
    @email NVARCHAR(255),
    @hash  NVARCHAR(255)
AS
BEGIN
    SET NOCOUNT ON;

    INSERT dbo.users (name, email, hash)
    VALUES (@name, @email, @hash);
END
GO

/* ===================== E. REPORTS: GUEST LIST, DASHBOARD, LOG ===================== */

-- 14. Guest list for organizers, newest first. @event_id = 0 means all events.
CREATE OR ALTER PROCEDURE dbo.sp_guests
    @event_id INT           = 0,
    @search   NVARCHAR(100) = ''
AS
BEGIN
    SET NOCOUNT ON;

    SELECT *
    FROM dbo.vw_guests
    WHERE (@event_id = 0 OR event_id = @event_id)
      AND (@search = ''
           OR name  LIKE '%' + @search + '%'
           OR email LIKE '%' + @search + '%'
           OR code  LIKE '%' + @search + '%')
    ORDER BY created DESC;
END
GO

-- 15. Dashboard numbers.
CREATE OR ALTER PROCEDURE dbo.sp_stats
AS
BEGIN
    SET NOCOUNT ON;

    SELECT *
    FROM dbo.vw_stats;
END
GO

-- 16. Latest audit log entries (rows are written by triggers).
CREATE OR ALTER PROCEDURE dbo.sp_audit_log
    @top INT = 50
AS
BEGIN
    SET NOCOUNT ON;

    SELECT TOP (@top) *
    FROM dbo.audit_log
    ORDER BY id DESC;
END
GO
/* ---------- SAMPLE DATA ---------- */
INSERT dbo.categories(name) VALUES('Ceramic Arts'),('Culinary'),('Outdoor'),('Printmaking & Paper'),('Mindful Living');
DECLARE @d1 DATE=DATEADD(DAY,7,CAST(GETDATE() AS DATE)),@d2 DATE=DATEADD(DAY,14,CAST(GETDATE() AS DATE)),@d3 DATE=DATEADD(DAY,21,CAST(GETDATE() AS DATE));
EXEC dbo.sp_event_save 0,'Ceramic Glazing & Form Masterclass','Ceramic Arts','Hands-on glazing and trimming. Materials and aprons provided.',@d1,'10:00','13:00','Studio A, Downtown Arts',24,'Elena Rostova','published';
EXEC dbo.sp_event_save 0,'Wild Foraging & Botanical Distillation','Outdoor','A guided walk and distilling demo. Wear sturdy shoes.',@d2,'08:30','12:00','Highwood Forest Ridge',20,'Soren Lindqvist','published';
EXEC dbo.sp_event_save 0,'Morning Tea & Silent Journaling','Mindful Living','Forty-five quiet minutes with oolong and a notebook.',@d3,'09:00','10:30','Zen Courtyard',15,'Kenji Takahashi','published';
GO
-- The organizer login (admin@example.com / admin123) is created by the app on first load.