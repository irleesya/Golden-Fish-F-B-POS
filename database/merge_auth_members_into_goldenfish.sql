-- One-time, non-destructive merge of Au's authentication and member tables.
-- Back up both source databases before running this migration.
-- This intentionally fails if users or members already exist in goldenfish_db.

CREATE TABLE goldenfish_db.users LIKE golden_fish_pos_db.users;
CREATE TABLE goldenfish_db.members LIKE golden_fish_pos_db.members;

ALTER TABLE goldenfish_db.members
    ADD CONSTRAINT fk_members_registered_by
    FOREIGN KEY (registered_by)
    REFERENCES goldenfish_db.users (id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT;

INSERT INTO goldenfish_db.users
    (id, username, password_hash, full_name, role, status, created_at, updated_at)
SELECT
    id, username, password_hash, full_name, role, status, created_at, updated_at
FROM golden_fish_pos_db.users
ORDER BY id;

INSERT INTO goldenfish_db.members
    (id, full_name, phone_number, email, status, registered_at, registered_by, updated_at)
SELECT
    id, full_name, phone_number, email, status, registered_at, registered_by, updated_at
FROM golden_fish_pos_db.members
ORDER BY id;
