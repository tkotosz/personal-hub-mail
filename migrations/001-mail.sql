-- The owner's mailbox as mail knows it (one row): how far its history was read, what Gmail
-- announced last, the watch, the last problem. No message is kept.
CREATE TABLE mailbox (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    history_id NUMERIC(20),
    notified_history_id NUMERIC(20),
    last_notification_at TIMESTAMPTZ,
    last_read_at TIMESTAMPTZ,
    read_wanted BOOLEAN NOT NULL DEFAULT FALSE,
    watched_at TIMESTAMPTZ,
    watch_expires_at TIMESTAMPTZ,
    watch_tried_at TIMESTAMPTZ,
    gaps INTEGER NOT NULL DEFAULT 0,
    last_gap_at TIMESTAMPTZ,
    problem TEXT,
    problem_at TIMESTAMPTZ
);
INSERT INTO mailbox (id) VALUES (1);

-- The messages announced (mail.message.received), by Gmail id only, kept 30 days: each is
-- announced once.
CREATE TABLE received_messages (
    id TEXT PRIMARY KEY,
    received_at TIMESTAMPTZ NOT NULL,
    announced_at TIMESTAMPTZ NOT NULL
);
CREATE INDEX received_messages_announced_at ON received_messages (announced_at);

-- The tables of the event outbox (tkotosz/cloudevents-outbox, Pdo\): events waiting to be sent,
-- and the events the consumer handled (for deduplication).
CREATE TABLE outbox (
    id VARCHAR(36) PRIMARY KEY,
    type VARCHAR(255) NOT NULL,
    event TEXT NOT NULL,
    recorded_at VARCHAR(32) NOT NULL
);

CREATE TABLE processed_events (
    consumer VARCHAR(255) NOT NULL,
    event_id VARCHAR(255) NOT NULL,
    processed_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (consumer, event_id)
);
