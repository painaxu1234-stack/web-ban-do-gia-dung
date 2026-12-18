-- Additive: historical listings remain single items; historical vouchers keep their scope.
ALTER TABLE resale_listings
    ADD COLUMN IF NOT EXISTS quantity_total INT UNSIGNED NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS fulfillment_mode VARCHAR(20) NOT NULL DEFAULT 'both';
ALTER TABLE resale_sales ADD COLUMN IF NOT EXISTS quantity INT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE vouchers ADD COLUMN IF NOT EXISTS applies_to VARCHAR(10) NOT NULL DEFAULT 'shop';
ALTER TABLE order_items
    ADD COLUMN IF NOT EXISTS fulfillment_method VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS fulfillment_area VARCHAR(150) NULL;
