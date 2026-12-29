#!/bin/bash
# Corre una sola vez, cuando el volumen de PostgreSQL está vacío.
#   nubecarga_dueno: crea y migra las tablas. No es superusuario.
#   nubecarga_app:   con el que entra la aplicación. No es dueño, así que el bloqueo por empresa le aplica.
set -e
psql -v ON_ERROR_STOP=1 -v clave_dueno="$CLAVE_DUENO" -v clave_app="$CLAVE_APP" --username "$POSTGRES_USER" --dbname postgres <<-'EOSQL'
  CREATE ROLE nubecarga_dueno LOGIN PASSWORD :'clave_dueno' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
  CREATE ROLE nubecarga_app LOGIN PASSWORD :'clave_app' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
  CREATE DATABASE nubecarga OWNER nubecarga_dueno;
  CREATE DATABASE nubecarga_prueba OWNER nubecarga_dueno;
  REVOKE ALL ON DATABASE nubecarga, nubecarga_prueba FROM PUBLIC;
  GRANT CONNECT ON DATABASE nubecarga, nubecarga_prueba TO nubecarga_app;
  ALTER DATABASE nubecarga SET timezone TO 'UTC';
  ALTER DATABASE nubecarga_prueba SET timezone TO 'UTC';
EOSQL
