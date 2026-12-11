// Semua komunikasi ke backend ada di file ini (klien REST API murni).
const API = '/api';   // satu origin dengan Laravel; ubah ke 'http://IP:8000/api' jika dipisah

const Api = {
  async _req(method, path, {token, body, query} = {}) {
    const qs = query ? '?' + new URLSearchParams(query) : '';
    const headers = {'Accept': 'application/json'};
    if (token) headers['Authorization'] = 'Bearer ' + token;
    if (body) headers['Content-Type'] = 'application/json';
    const r = await fetch(API + path + qs, {method, headers, body: body ? JSON.stringify(body) : undefined});
    let j = {};
    try { j = await r.json(); } catch (e) {}
    if (!r.ok) {
      const firstErr = j.errors ? Object.values(j.errors)[0][0] : null;
      const err = new Error(firstErr || j.message || ('Error ' + r.status));
      err.status = r.status;
      throw err;
    }
    return j;
  },

  destinations: ()        => Api._req('GET',  '/destinations'),
  ticketTypes:  id        => Api._req('GET',  `/destinations/${id}/ticket-types`),
  createBooking: data     => Api._req('POST', '/bookings', {body: data}),
  booking: (code, email)  => Api._req('GET',  '/bookings/' + encodeURIComponent(code), {query: {email}}),
  payment: (ref, code, email) =>
    Api._req('GET', '/payments/' + encodeURIComponent(ref), {query: {booking_code: code, email}}),

  login:  (email, password) => Api._req('POST', '/auth/login', {body: {email, password}}),
  logout: token             => Api._req('POST', '/auth/logout', {token}),
  searchTickets: (token, tenant, code) =>
    Api._req('GET', `/tenants/${encodeURIComponent(tenant)}/tickets`, {token, query: {code}}),
  verifyTicket: (token, tenant, id) =>
    Api._req('POST', `/tenants/${encodeURIComponent(tenant)}/tickets/${id}/verify`, {token}),
};