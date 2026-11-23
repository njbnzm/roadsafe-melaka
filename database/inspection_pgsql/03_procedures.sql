-- RoadSafe Melaka: Road Inspection functions (PostgreSQL)
-- Run after 01_schema.sql while connected to roadsafe_inspection.
-- PostgreSQL uses functions where MySQL and SQL Server use stored procedures.
-- Called by the IT officer's System overview page:  SELECT * FROM fn_inspection_summary();

-- Inspections per status, and repairs that are past their deadline.
CREATE OR REPLACE FUNCTION fn_inspection_summary()
RETURNS TABLE (status VARCHAR, total BIGINT, overdue_repairs BIGINT)
LANGUAGE sql STABLE
AS $$
    SELECT s.status,
           COUNT(*) AS total,
           (SELECT COUNT(*) FROM corrective_action a
             WHERE a.action_status <> 'Completed' AND a.due_at < now()) AS overdue_repairs
    FROM inspection_schedule s
    GROUP BY s.status
    ORDER BY s.status;
$$;
