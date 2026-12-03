-- Modelli del sito delle aziende (MySQL 8).
-- Il deploy lancia gia' `artisan migrate`, che crea queste colonne da solo:
-- questo SQL serve solo se vuoi crearle prima, da phpMyAdmin.
-- Se lo esegui, la migrazione del deploy salta le colonne che esistono.
ALTER TABLE `company_categories` ADD COLUMN `site_template` VARCHAR(20) NULL;
ALTER TABLE `companies`
    ADD COLUMN `site_template` VARCHAR(20) NULL,
    ADD COLUMN `site_color` VARCHAR(7) NULL;

-- Esempio, quando i modelli sono in linea: la Vetrina per tutte le categorie sotto "Mangiare e Bere"
-- si assegna meglio dall'amministrazione (Categorie aziende, Modifica). Qui sotto solo la madre:
-- UPDATE `company_categories` SET `site_template` = 'vetrina' WHERE `slug` = 'mangiare-e-bere';
