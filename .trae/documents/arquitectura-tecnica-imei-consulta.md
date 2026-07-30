## 1. Diseño de Arquitectura
Arquitectura monolítica liviana orientada a hosting compartido: PHP puro renderiza HTML, valida el IMEI y consulta MySQL mediante PDO.

```mermaid
flowchart TD
    A["Navegador"] --> B["index.php"]
    B --> C["helpers/imei.php"]
    B --> D["config/config.php"]
    D --> E["PDO"]
    E --> F["MySQL"]
    B --> G["views parciales / estilos"]
```

## 2. Descripción Tecnológica
- Frontend: HTML5 + CSS3 + JavaScript opcional para validación no bloqueante.
- Backend: PHP 8.x puro.
- Base de datos: MySQL 8 o compatible con MariaDB.
- Acceso a datos: PDO con consultas preparadas.
- Entorno objetivo: Hostinger compartido con `public_html`.

## 3. Estructura de Carpetas
| Ruta | Propósito |
|---|---|
| `/public/index.php` o `/index.php` | Punto de entrada principal según modalidad de despliegue. |
| `/config/config.php` | Configuración de entorno y conexión PDO. |
| `/src/helpers/imei.php` | Sanitización, validación numérica y algoritmo de Luhn. |
| `/src/repositories/tac_repository.php` | Consulta de TAC en base de datos. |
| `/src/views/partials/` | Fragmentos reutilizables de interfaz si el proyecto crece. |
| `/assets/css/styles.css` | Estilos globales responsive. |
| `/database/schema.sql` | DDL e inserts de ejemplo. |
| `/.env.example` | Referencia de variables si luego se migra a entorno con archivos de entorno. |

## 4. Definición de Rutas
| Ruta | Propósito |
|---|---|
| `/` | Formulario principal y resultado de consulta. |
| `/index.php` | Alias del punto de entrada en despliegue tradicional. |

## 5. Flujo de Backend
1. Recibir `POST` con el IMEI.
2. Sanitizar el valor y eliminar espacios accidentales.
3. Verificar que tenga exactamente 15 dígitos numéricos.
4. Ejecutar Luhn para determinar validez.
5. Si es válido, tomar los primeros 8 dígitos como TAC.
6. Buscar el TAC en la tabla `device_tac_catalog`.
7. Renderizar una respuesta HTML amigable con estado, datos del dispositivo o mensaje sin coincidencia.

## 6. Modelo de Datos
### 6.1 Diagrama ER
```mermaid
erDiagram
    DEVICE_TAC_CATALOG {
        BIGINT id PK
        CHAR tac
        VARCHAR brand
        VARCHAR model
        VARCHAR variant
        TIMESTAMP created_at
    }
```

### 6.2 Definición DDL
```sql
CREATE TABLE device_tac_catalog (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tac CHAR(8) NOT NULL,
    brand VARCHAR(100) NOT NULL,
    model VARCHAR(150) NOT NULL,
    variant VARCHAR(150) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_device_tac_catalog_tac (tac),
    KEY idx_device_tac_catalog_brand_model (brand, model)
);
```

## 7. API Interna y Contratos
No se requiere API pública en el MVP. El flujo es server-rendered.

### 7.1 Contrato de Entrada
| Campo | Tipo | Regla |
|---|---|---|
| `imei` | string | Obligatorio, 15 caracteres numéricos luego de sanitizar. |

### 7.2 Contrato de Salida Lógica
| Campo | Tipo | Descripción |
|---|---|---|
| `is_submitted` | bool | Indica si hubo envío del formulario. |
| `is_valid_imei` | bool | Resultado de validación Luhn. |
| `tac` | string|null | TAC extraído si aplica. |
| `brand` | string|null | Marca encontrada. |
| `model` | string|null | Modelo encontrado. |
| `variant` | string|null | Variante encontrada si existe. |
| `message` | string | Mensaje contextual para usuario. |
| `error` | string|null | Error técnico amigable si falla la consulta. |

## 8. Manejo de Errores
- Validación de entrada antes de tocar la base de datos.
- Consultas preparadas para evitar inyección SQL.
- Captura de `PDOException` con mensaje genérico para usuario y detalle técnico opcional en logs.
- Escape de salida HTML con `htmlspecialchars`.

## 9. Seguridad y Buenas Prácticas
- No hardcodear credenciales en vistas.
- Separar configuración en `config.php`.
- Usar `declare(strict_types=1);` donde sea razonable.
- Limitar longitud de entrada antes de procesarla.
- Evitar exponer errores internos en producción.

## 10. Estrategia de Escalabilidad
- MVP recomendado: una tabla de catálogo y una sola pantalla.
- Mejora posterior: agregar tabla `search_history` con IP parcial, IMEI enmascarado, resultado y timestamp.
- Mejora posterior: panel simple de carga de TAC por CSV.
- Mejora posterior: separar capa de servicios si la lógica crece o si se agrega API REST.
