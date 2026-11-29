-- Run once on an existing database; fresh imports of schema.sql already have this column.
ALTER TABLE payments
    ADD COLUMN payment_reference VARCHAR(120) NULL AFTER payment_intent_id;
