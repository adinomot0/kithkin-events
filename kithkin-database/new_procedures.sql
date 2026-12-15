USE kithkin;
GO
/* Extra stored procedures. Safe to run on top of your existing data. */
-- Single event by id. @public=1 hides drafts (used by the public site).
CREATE OR ALTER PROCEDURE dbo.sp_event_get @id INT,@public BIT=0
AS BEGIN SET NOCOUNT ON; SELECT * FROM dbo.vw_event_seats WHERE id=@id AND (@public=0 OR status='published'); END
GO
-- All events (organizer list), newest first.
CREATE OR ALTER PROCEDURE dbo.sp_events_all
AS BEGIN SET NOCOUNT ON; SELECT * FROM dbo.vw_event_seats ORDER BY [date] DESC; END
GO
-- Number of active registrations for one event.
CREATE OR ALTER PROCEDURE dbo.sp_seats_taken @id INT
AS BEGIN SET NOCOUNT ON; SELECT taken FROM dbo.vw_event_seats WHERE id=@id; END
GO
-- Find an active registration by ticket code (ticket page).
CREATE OR ALTER PROCEDURE dbo.sp_reg_by_code @code NVARCHAR(20),@event_id INT
AS BEGIN SET NOCOUNT ON; SELECT * FROM dbo.vw_guests WHERE code=@code AND event_id=@event_id; END
GO
-- Dashboard numbers (also used by the app to check the database is set up).
CREATE OR ALTER PROCEDURE dbo.sp_stats
AS BEGIN SET NOCOUNT ON; SELECT * FROM dbo.vw_stats; END
GO
