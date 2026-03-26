# 📚 Biblioteca Digital — Sistema de Ventas

Aplicación web orientada a servicios con arquitectura **cliente/servidor separada** y autenticación mediante **JWT**.

---

## 🏗️ Arquitectura del Proyecto

```
biblioteca-digital/
├── server/                          ← Backend PHP (API REST)
│   ├── config/
│   │   ├── config.php               ← Configuración BD + JWT
│   │   └── database.php             ← Conexión PDO Singleton
│   ├── middleware/
│   │   ├── JWT.php                  ← Generación y validación JWT (sin dependencias)
│   │   └── auth.php                 ← requireAuth() / requireAdmin()
│   ├── api/
│   │   ├── auth/index.php           ← Módulo Autenticación
│   │   ├── libros/index.php         ← Módulo Libros (CRUD)
│   │   ├── clientes/index.php       ← Módulo Clientes (CRUD)
│   │   ├── ventas/index.php         ← Módulo Ventas (CRUD + transacciones)
│   │   └── pagos/index.php          ← Módulo Pagos (CRUD)
│   └── .htaccess
├── client/                          ← Frontend HTML/CSS/JS puro
│   ├── login.html                   ← Login y registro
│   ├── index.html                   ← Dashboard principal
│   ├── catalogo.html                ← Catálogo de libros + compra
│   ├── mis-pedidos.html             ← Historial de pedidos (cliente)
│   ├── admin.html                   ← Panel de administración
│   ├── nav.html                     ← Navbar compartida
│   ├── css/styles.css               ← Estilos globales
│   └── js/
│       ├── api.js                   ← Wrapper API con inyección JWT automática
│       └── nav.js                   ← Navbar + utilidades compartidas
└── database.sql                     ← Estructura completa de BD
```

---

## 🔐 Implementación JWT

### Flujo completo:

```
1. POST /api/auth?action=login  →  { correo, password }
2. Servidor verifica credenciales  →  genera JWT firmado HMAC-SHA256
3. Responde con  →  { token: "eyJ...", expiry: 3600, user: {...} }
4. Cliente guarda token en localStorage
5. Cada request incluye:  Authorization: Bearer <token>
6. Servidor valida firma + expiración → extrae payload
```

### Endpoints protegidos:

| Endpoint | Protección |
|----------|-----------|
| `GET /api/libros` | Público (lectura) |
| `POST/PUT/DELETE /api/libros` | 🔐 Admin |
| `GET/POST/PUT/DELETE /api/clientes` | 🔐 Auth + Admin |
| `GET/POST/DELETE /api/ventas` | 🔐 Auth (propio) |
| `PUT /api/ventas` (cambiar estado) | 🔐 Admin |
| `GET/POST/PUT/DELETE /api/pagos` | 🔐 Admin |
| `GET /api/auth?action=me` | 🔐 Auth |
| `POST /api/auth?action=refresh` | 🔐 Auth |

---

## 🗃️ Módulos con CRUD completo

### 1. 🔑 Autenticación (`api/auth`)
| Operación | Método | Acción |
|-----------|--------|--------|
| Login | POST | `?action=login` |
| Registro | POST | `?action=register` |
| Ver perfil | GET | `?action=me` |
| Refrescar token | POST | `?action=refresh` |

### 2. 📚 Libros (`api/libros`)
| Operación | Método | URL |
|-----------|--------|-----|
| Listar / Buscar | GET | `/api/libros?q=...&categoria=...` |
| Ver uno | GET | `/api/libros?id=N` |
| Estadísticas | GET | `/api/libros?action=stats` |
| Crear | POST | `/api/libros` |
| Actualizar | PUT | `/api/libros?id=N` |
| Eliminar | DELETE | `/api/libros?id=N` |

### 3. 👥 Clientes (`api/clientes`)
| Operación | Método | URL |
|-----------|--------|-----|
| Listar | GET | `/api/clientes` |
| Ver uno | GET | `/api/clientes?id=N` |
| Crear | POST | `/api/clientes` |
| Actualizar | PUT | `/api/clientes?id=N` |
| Desactivar | DELETE | `/api/clientes?id=N` |

### 4. 🛒 Ventas (`api/ventas`)
| Operación | Método | URL |
|-----------|--------|-----|
| Listar | GET | `/api/ventas` |
| Ver una | GET | `/api/ventas?id=N` |
| Resumen admin | GET | `/api/ventas?action=resumen` |
| Crear (con transacción) | POST | `/api/ventas` |
| Cambiar estado | PUT | `/api/ventas?id=N` |
| Cancelar | DELETE | `/api/ventas?id=N` |

### 5. 💳 Pagos (`api/pagos`)
| Operación | Método | URL |
|-----------|--------|-----|
| Listar | GET | `/api/pagos` |
| Ver uno | GET | `/api/pagos?id=N` |
| Por venta | GET | `/api/pagos?venta=N` |
| Registrar | POST | `/api/pagos` |
| Cambiar estado | PUT | `/api/pagos?id=N` |
| Eliminar | DELETE | `/api/pagos?id=N` |

---

## ⚙️ Instalación y Configuración

### 1. Base de Datos
```sql
-- Importar en MySQL/MariaDB:
mysql -u usuario -p < database.sql
```

### 2. Configurar conexión
Edita `server/config/config.php`:
```php
define('DB_HOST', 'tu_host');
define('DB_NAME', 'biblioteca_digital');
define('DB_USER', 'tu_usuario');
define('DB_PASS', 'tu_contraseña');
define('JWT_SECRET', 'cambia_este_secreto_en_produccion');
```

### 3. Servidor Web
El `server/.htaccess` requiere `mod_rewrite` habilitado.

Para desarrollo local con PHP built-in:
```bash
# Iniciar servidor backend
cd server
php -S localhost:8080

# Abrir cliente
cd client
# Abrir login.html en el navegador (o usar Live Server)
```

### 4. Ajustar API_BASE en el cliente
En `client/js/api.js`, línea 1:
```javascript
// Si backend y frontend están en el mismo servidor:
const API_BASE = '../server/api';

// Si están en hosts diferentes:
const API_BASE = 'https://tu-servidor.com/api';
```

---

## 🔐 Credenciales de Prueba

| Usuario | Correo | Contraseña | Rol |
|---------|--------|-----------|-----|
| Admin Sistema | admin@biblioteca.com | password | admin |
| Juan Pérez | juan@ejemplo.com | password | cliente |
| María García | maria@ejemplo.com | password | cliente |
| Carlos López | carlos@ejemplo.com | password | cliente |

---

## 🛡️ Seguridad Implementada

- ✅ **JWT** firmado con HMAC-SHA256 (implementación propia, sin librerías)
- ✅ **Prepared statements** PDO (prevención SQL injection)
- ✅ **Password hashing** bcrypt con `password_hash()`
- ✅ **Roles** (admin/cliente) verificados en cada endpoint
- ✅ **CORS** configurado para separación cliente/servidor
- ✅ **XSS prevention** con `htmlspecialchars()`
- ✅ **Transacciones ACID** en proceso de compra
- ✅ **Soft delete** para clientes (campo `activo`)

---

## 📦 Tecnologías

| Capa | Tecnología |
|------|-----------|
| Backend | PHP 8.x con PDO |
| Base de datos | MySQL/MariaDB |
| Autenticación | JWT manual (HMAC-SHA256) |
| Frontend | HTML5 + CSS3 + JavaScript vanilla |
| Tipografía | Playfair Display + DM Sans (Google Fonts) |

---

## 📝 Notas del Proyecto

- Aplicación desarrollada como proyecto integrador de **Aplicaciones Web Orientadas a Servicios**
- Implementa separación **cliente ↔ servidor** con comunicación REST/JSON
- JWT protege **todas** las rutas que requieren autenticación
- CRUD completo en 5 módulos: Auth, Libros, Clientes, Ventas, Pagos
