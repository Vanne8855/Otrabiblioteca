// nav.js — Navbar + utilidades compartidas

async function loadNav(activePage) {
    if (!requireLogin()) return;
    const res  = await fetch('nav.html');
    const html = await res.text();
    document.getElementById('nav-placeholder').innerHTML = html;

    // Marcar página activa
    document.querySelectorAll('[data-page]').forEach(el => {
        if (el.dataset.page === activePage) {
            el.classList.remove('btn-outline-primary','btn-outline-secondary',
                'btn-outline-info','btn-outline-warning','btn-outline-success','btn-outline-danger');
            el.classList.add('btn-primary');
        }
    });

    const user = Api.getUser();
    if (user) {
        document.getElementById('nav-user-name').textContent = `👤 ${user.nombre.split(' ')[0]}`;
        if (user.rol === 'admin') {
            // Admin: ocultar links de cliente, mostrar links de admin
            document.querySelectorAll('.nav-cliente').forEach(el => el.classList.add('d-none'));
            document.querySelectorAll('.nav-admin').forEach(el => el.classList.remove('d-none'));
        }
    }
}

// Formato moneda
function formatCurrency(n) {
    return '$' + parseFloat(n || 0).toLocaleString('es-MX', {minimumFractionDigits:2, maximumFractionDigits:2});
}
function formatDate(d) {
    if (!d) return '—';
    return new Date(d).toLocaleDateString('es-MX', {day:'2-digit', month:'short', year:'numeric'});
}
function formatDateTime(d) {
    if (!d) return '—';
    return new Date(d).toLocaleString('es-MX', {day:'2-digit', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit'});
}

// Badges
function badgeVenta(e) {
    const m = {
        pendiente:  ['fff3cd','856404','⏳ Pendiente'],
        procesando: ['cfe2ff','084298','⚙️ Procesando'],
        enviado:    ['d1e7dd','0a3622','🚚 Enviado'],
        entregado:  ['d1e7dd','0f5132','✅ Entregado'],
        cancelado:  ['f8d7da','842029','❌ Cancelado'],
    };
    const [bg, cl, label] = m[e] || ['eee','666', e];
    return `<span class="status-badge" style="background:#${bg};color:#${cl}">${label}</span>`;
}
function badgePago(e) {
    const m = { aprobado:'success', pendiente:'warning', rechazado:'danger' };
    return `<span class="badge bg-${m[e]||'secondary'}">${e}</span>`;
}
function badgeStock(e) {
    if (e === 'En Stock')       return '<span class="stock-badge stock-available">✅ En Stock</span>';
    if (e === 'Pocas unidades') return '<span class="stock-badge stock-low">⚠️ Pocas unidades</span>';
    return '<span class="badge bg-danger text-white">Agotado</span>';
}

// Toast
function toast(msg, type='success', ms=3500) {
    let c = document.getElementById('toast-container');
    if (!c) {
        c = document.createElement('div');
        c.id = 'toast-container';
        document.body.appendChild(c);
    }
    const t = document.createElement('div');
    t.className = `toast-msg ${type}`;
    t.innerHTML = msg;
    c.appendChild(t);
    setTimeout(() => t.remove(), ms);
}

function confirmAction(msg) { return confirm(msg || '¿Confirmar esta acción?'); }
function debounce(fn, ms)    { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; }
