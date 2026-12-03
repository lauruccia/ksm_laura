-- Secondo fattore per l'amministrazione (MySQL 8).
-- Il deploy lancia gia' `artisan migrate`, che crea queste colonne da solo:
-- questo SQL serve solo se vuoi crearle prima, da phpMyAdmin.
-- Se lo esegui, la migrazione del deploy salta le colonne che esistono.
ALTER TABLE `users`
    ADD COLUMN `two_factor_secret` TEXT NULL,
    ADD COLUMN `two_factor_recovery_codes` TEXT NULL,
    ADD COLUMN `two_factor_confirmed_at` TIMESTAMP NULL;
