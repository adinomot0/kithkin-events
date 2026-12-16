USE kithkin;
GO
-- List of category names for the event form and the public filter.
CREATE OR ALTER PROCEDURE dbo.sp_categories
AS BEGIN SET NOCOUNT ON; SELECT name FROM dbo.categories ORDER BY id; END
GO
