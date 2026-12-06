-- Historical schema marker. The installer preflight now adds missing round
-- notes and season image columns after inspecting actual table metadata.
-- Never replay unconditional ADD COLUMN statements on an existing database.
SELECT 1;
