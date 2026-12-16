USE kithkin;
GO
/* Safe on existing data. Run once in SSMS. */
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
-- Create (@id=0) or update an event. New events record the organizer; edits never overwrite an existing organizer.
CREATE OR ALTER PROCEDURE dbo.sp_event_save @id INT,@title NVARCHAR(200),@category NVARCHAR(60),@description NVARCHAR(MAX),@date DATE,@start TIME(0),@end TIME(0),@location NVARCHAR(200),@capacity INT,@host NVARCHAR(100),@status NVARCHAR(20),@organizer_id INT=NULL
AS BEGIN SET NOCOUNT ON; SET XACT_ABORT ON;
 DECLARE @cat INT=(SELECT id FROM dbo.categories WHERE name=@category);
 IF @cat IS NULL BEGIN INSERT dbo.categories(name) VALUES(@category); SET @cat=SCOPE_IDENTITY(); END
 IF @id=0
  INSERT dbo.events(title,category_id,description,[date],[start],[end],location,capacity,host,status,organizer_id)
  VALUES(@title,@cat,@description,@date,@start,@end,@location,@capacity,@host,@status,@organizer_id);
 ELSE
  UPDATE dbo.events SET title=@title,category_id=@cat,description=@description,[date]=@date,[start]=@start,[end]=@end,
         location=@location,capacity=@capacity,host=@host,status=@status,organizer_id=COALESCE(organizer_id,@organizer_id) WHERE id=@id;
END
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
-- Latest audit entries (default 50).
CREATE OR ALTER PROCEDURE dbo.sp_audit_log @top INT=50
AS BEGIN SET NOCOUNT ON; SELECT TOP(@top) * FROM dbo.audit_log ORDER BY id DESC; END
GO
