-- Allow coaches to explicitly share selected notes with their assigned clients.
ALTER TABLE coach_client_notes
  ADD COLUMN visibility ENUM('private','shared') NOT NULL DEFAULT 'private' AFTER body;
CREATE INDEX idx_coach_notes_shared_client ON coach_client_notes (client_id, visibility, note_date);
