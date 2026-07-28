-- Base separada para los tests.
--
-- phpunit.xml tiene comentadas las lineas de sqlite, asi que la suite corre
-- contra MySQL y RefreshDatabase vacia la base en cada corrida. Con una base
-- aparte (y .env.testing apuntando a ella) los tests dejan de borrar los datos
-- de desarrollo.
CREATE DATABASE IF NOT EXISTS `metrikbound_testing`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

GRANT ALL PRIVILEGES ON `metrikbound`.* TO 'metrikbound'@'%';
GRANT ALL PRIVILEGES ON `metrikbound_testing`.* TO 'metrikbound'@'%';

FLUSH PRIVILEGES;
