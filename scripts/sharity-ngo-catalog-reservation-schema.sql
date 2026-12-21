-- Explicit operator-approved schema only. Verify the target and prefix before use.
-- The legacy JYSK reservation table is deliberately independent.
CREATE TABLE wp_sharity_ngo_operator_reservations (
    reservation_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payload LONGTEXT NOT NULL,
    PRIMARY KEY (reservation_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
