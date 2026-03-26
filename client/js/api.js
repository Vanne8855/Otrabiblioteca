// ============================================================
// js/api.js — Wrapper central para todas las llamadas a la API
// ============================================================

// ► URL del servidor PHP — ajusta si es necesario
const API_BASE = '../server/api';
// const API_BASE = 'http://localhost/biblioteca-digital/server/api';

const Api = {

    // --- Token ---
    getToken:    () => localStorage.getItem('jwt_token'),
    setToken:    (t) => localStorage.setItem('jwt_token', t),
    removeToken: () => localStorage.removeItem('jwt_token'),

    getUser:    () => {
        const u = localStorage.getItem('current_user');
        return u ? JSON.parse(u) : null;
    },
    setUser:    (u) => localStorage.setItem('current_user', JSON.stringify(u)),
    removeUser: () => localStorage.removeItem('current_user'),

    isLoggedIn: () => !!Api.getToken(),

    // Verifica rol desde el objeto guardado Y también desde el payload del JWT
    isAdmin: () => {
        const user = Api.getUser();
        if (user?.rol === 'admin') return true;

        // Fallback: decodificar el JWT localmente para leer el rol
        const token = Api.getToken();
        if (!token) return false;
        try {
            const parts = token.split('.');
            if (parts.length !== 3) return false;
            const payload = JSON.parse(atob(parts[1].replace(/-/g, '+').replace(/_/g, '/')));
            return payload?.rol === 'admin';
        } catch {
            return false;
        }
    },

    // --- Petición base ---
    async request(endpoint, options = {}) {
        const token = Api.getToken();
        const headers = { 'Content-Type': 'application/json' };
        if (token) headers['Authorization'] = `Bearer ${token}`;
        if (options.headers) Object.assign(headers, options.headers);

        const config = { ...options, headers };
        if (config.body && typeof config.body === 'object') {
            config.body = JSON.stringify(config.body);
        }

        const url = `${API_BASE}/${endpoint}`;
        console.log(`[API] ${config.method || 'GET'} ${url}`);

        try {
            const res  = await fetch(url, config);
            const text = await res.text();

            let data;
            try {
                data = JSON.parse(text);
            } catch {
                console.error('[API] Respuesta no-JSON:', text.substring(0, 500));
                return { ok: false, success: false, message: `Error del servidor (HTTP ${res.status}). Revisa la consola.` };
            }

            // Solo redirigir a login si el token es inválido/expirado (401)
            // y si NO estamos ya en login.html
            if (res.status === 401 && !window.location.pathname.includes('login')) {
                Api.removeToken();
                Api.removeUser();
                window.location.href = 'login.html?expired=1';
                return;
            }

            return { ok: res.ok, status: res.status, ...data };
        } catch (err) {
            console.error('[API] Error de red:', err);
            return { ok: false, success: false, message: 'Error de red: ' + err.message };
        }
    },

    get:    (ep)       => Api.request(ep, { method: 'GET' }),
    post:   (ep, body) => Api.request(ep, { method: 'POST', body }),
    put:    (ep, body) => Api.request(ep, { method: 'PUT',  body }),
    delete: (ep)       => Api.request(ep, { method: 'DELETE' }),

    // --- Auth ---
    auth: {
        login: async (correo, password) => {
            // Limpiar storage anterior antes de nuevo login
            Api.removeToken();
            Api.removeUser();

            const res = await Api.post('auth/index.php?action=login', { correo, password });
            if (res?.success) {
                Api.setToken(res.token);
                Api.setUser(res.user); // user ya incluye rol desde el servidor
            }
            return res;
        },
        register: (data) => Api.post('auth/index.php?action=register', data),
        me:       ()     => Api.get('auth/index.php?action=me'),
        refresh:  async () => {
            const res = await Api.post('auth/index.php?action=refresh');
            if (res?.success) Api.setToken(res.token);
            return res;
        },
    },

    logout() {
        Api.removeToken();
        Api.removeUser();
        window.location.href = 'login.html';
    },

    // --- Libros ---
    libros: {
        listar:     (q='',cat='') => Api.get(`libros/index.php?q=${encodeURIComponent(q)}&categoria=${encodeURIComponent(cat)}`),
        uno:        (id)          => Api.get(`libros/index.php?id=${id}`),
        stats:      ()            => Api.get('libros/index.php?action=stats'),
        categorias: ()            => Api.get('libros/index.php?action=categorias'),
        crear:      (data)        => Api.post('libros/index.php', data),
        editar:     (id, data)    => Api.put(`libros/index.php?id=${id}`, data),
        borrar:     (id)          => Api.delete(`libros/index.php?id=${id}`),
    },

    // --- Clientes ---
    clientes: {
        listar: ()         => Api.get('clientes/index.php'),
        uno:    (id)       => Api.get(`clientes/index.php?id=${id}`),
        crear:  (data)     => Api.post('clientes/index.php', data),
        editar: (id, data) => Api.put(`clientes/index.php?id=${id}`, data),
        borrar: (id)       => Api.delete(`clientes/index.php?id=${id}`),
    },

    // --- Ventas ---
    ventas: {
        listar:  ()      => Api.get('ventas/index.php'),
        una:     (id)    => Api.get(`ventas/index.php?id=${id}`),
        resumen: ()      => Api.get('ventas/index.php?action=resumen'),
        crear:   (data)  => Api.post('ventas/index.php', data),
        estado:  (id, e) => Api.put(`ventas/index.php?id=${id}`, { estado_venta: e }),
        cancelar:(id)    => Api.delete(`ventas/index.php?id=${id}`),
    },

    // --- Pagos ---
    pagos: {
        listar:  ()        => Api.get('pagos/index.php'),
        uno:     (id)      => Api.get(`pagos/index.php?id=${id}`),
        porVenta:(idV)     => Api.get(`pagos/index.php?venta=${idV}`),
        crear:   (data)    => Api.post('pagos/index.php', data),
        estado:  (id, e)   => Api.put(`pagos/index.php?id=${id}`, { estado_pago: e }),
        borrar:  (id)      => Api.delete(`pagos/index.php?id=${id}`),
    },
};

// --- Protección de páginas ---
function requireLogin() {
    if (!Api.isLoggedIn()) {
        window.location.href = 'login.html';
        return false;
    }
    return true;
}

function requireAdminPage() {
    if (!Api.isLoggedIn()) {
        window.location.href = 'login.html';
        return false;
    }
    if (!Api.isAdmin()) {
        // No tiene rol admin — redirigir al inicio sin mensaje de expiración
        window.location.href = 'index.html';
        return false;
    }
    return true;
}
