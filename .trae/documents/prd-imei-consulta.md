## 1. Resumen del Producto
Aplicación web simple para consultar el TAC de un IMEI, validar su formato con Luhn y mostrar marca/modelo desde una base MySQL.
- Resuelve una consulta técnica frecuente con una interfaz clara para usuarios técnicos y no técnicos.
- Apunta a un despliegue fácil en hosting compartido como Hostinger, sin frameworks pesados.

## 2. Funcionalidades Principales

### 2.1 Roles de Usuario
No se requieren roles para el MVP. El sistema es público y de una sola pantalla.

### 2.2 Módulos Funcionales
1. **Pantalla principal**: formulario para ingresar IMEI, validación básica y envío.
2. **Resultado de consulta**: estado del IMEI, TAC extraído, marca, modelo, variante y mensaje contextual.
3. **Persistencia de datos TAC**: tabla MySQL para relacionar TAC con marca y modelo.
4. **Historial opcional MVP+**: almacenamiento liviano de búsquedas recientes.

### 2.3 Detalle por Pantalla
| Nombre de pantalla | Módulo | Descripción funcional |
|---|---|---|
| Inicio | Formulario IMEI | Permite ingresar un IMEI de 15 dígitos, limpiar espacios, validar que contenga solo números y enviar la consulta. |
| Inicio | Resultado | Muestra si el IMEI es válido o inválido, TAC, marca, modelo, variante y mensajes amigables según el caso. |
| Inicio | Estados UX | Informa errores de entrada, ausencia de coincidencias y fallos de conexión con mensajes claros. |

## 3. Flujo Principal
El usuario abre la página, ingresa un IMEI y envía el formulario. El sistema sanitiza la entrada, valida longitud y caracteres, ejecuta el algoritmo de Luhn y, si el IMEI es válido, extrae el TAC para buscar el equipo en MySQL. Luego presenta el resultado en la misma pantalla.

```mermaid
flowchart TD
    A["Usuario abre la app"] --> B["Ingresa IMEI"]
    B --> C["Sanitizar entrada"]
    C --> D["Validar longitud y números"]
    D --> E{"¿IMEI con formato válido?"}
    E -- "No" --> F["Mostrar error de formato"]
    E -- "Sí" --> G["Validar con Luhn"]
    G --> H{"¿IMEI válido?"}
    H -- "No" --> I["Mostrar IMEI inválido"]
    H -- "Sí" --> J["Extraer TAC"]
    J --> K["Buscar TAC en MySQL"]
    K --> L{"¿Existe coincidencia?"}
    L -- "Sí" --> M["Mostrar marca, modelo y variante"]
    L -- "No" --> N["Mostrar mensaje sin coincidencia"]
```

## 4. Diseño de Interfaz
### 4.1 Estilo Visual
- Color principal: azul petróleo o azul oscuro para transmitir confianza.
- Color secundario: verde suave para estados válidos y rojo sobrio para errores.
- Botones: bordes redondeados, contraste alto y estados hover sutiles.
- Tipografía: sistema nativa o sans-serif legible, priorizando carga rápida en hosting compartido.
- Maquetación: una sola columna central con tarjeta de formulario y tarjeta de resultado.
- Íconos: opcionales, mínimos, priorizando legibilidad por encima de decoración.

### 4.2 Vista por Pantalla
| Pantalla | Módulo | Elementos UI |
|---|---|---|
| Inicio | Encabezado | Título corto, descripción de uso y aclaración de privacidad básica. |
| Inicio | Formulario IMEI | Campo de texto, ayuda contextual, validación en cliente opcional y botón de consulta. |
| Inicio | Resultado | Badge de estado, bloques de datos clave y mensaje amigable cuando no hay coincidencia. |
| Inicio | Feedback | Alertas limpias para error de formato, error de servidor o resultado vacío. |

### 4.3 Responsive
- Enfoque desktop-first con adaptación a móvil.
- Ancho máximo contenido: legible en escritorio, fluido en pantallas chicas.
- Campo y botón apilados en móvil para facilitar uso táctil.

## 5. Alcance MVP
- Validación local y del servidor del IMEI.
- Búsqueda por TAC en una sola tabla MySQL.
- Interfaz en una sola página.
- Mensajes de error y éxito claros.
- Código listo para subir a Hostinger.

## 6. Fuera de Alcance Inicial
- Integración con APIs externas de IMEI o GSMA.
- Autenticación de usuarios.
- Panel de administración.
- Historial persistente detallado con auditoría.

## 7. Propuesta de Escalabilidad
- Mantener la lógica separada en utilidades PHP para facilitar nuevos endpoints o panel admin.
- Agregar tabla de historial de búsquedas solo si aparece una necesidad real de trazabilidad.
- Incorporar importación masiva de TAC desde CSV en una siguiente versión.
