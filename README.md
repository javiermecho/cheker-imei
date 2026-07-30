# Consulta IMEI

Aplicación web simple en PHP puro para validar IMEI con Luhn y consultar marca/modelo por TAC desde MySQL.

## Estructura

```text
cheker/
├── assets/
│   ├── css/styles.css
│   └── js/app.js
├── config/
│   └── config.php
├── database/
│   └── schema.sql
├── src/
│   ├── helpers/
│   │   ├── imei.php
│   │   └── session_history.php
│   └── repositories/
│       └── tac_repository.php
├── .trae/documents/
│   ├── arquitectura-tecnica-imei-consulta.md
│   └── prd-imei-consulta.md
└── index.php
```

## Requisitos

- PHP 8.0 o superior
- MySQL 8 o MariaDB compatible
- Extensión PDO MySQL habilitada

## Configuración rápida

1. Importa `database/schema.sql` en tu base de datos.
2. Edita `config/config.php` con tus credenciales reales.
3. Sube el contenido del proyecto a `public_html` en Hostinger.
4. Abre tu dominio y prueba con un IMEI válido.

## Nota de MVP

El historial de búsquedas se guarda en sesión para mantener la primera versión simple y fácil de desplegar. Si más adelante necesitas auditoría o panel administrativo, conviene migrarlo a MySQL.
